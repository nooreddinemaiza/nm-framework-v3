/**
 * ws-kit.js : client WebSocket réutilisable, extensible, sans dépendance.
 * Fonctionne dans le navigateur et dans Node 22+ (WebSocket natif).
 * Pour Node < 22 : npm i ws  puis  new WSClient({ WebSocketImpl: WebSocket })
 *
 * Ce que ça gère pour vous :
 *  - reconnexion automatique (délai croissant + aléa)
 *  - heartbeat (détecte les connexions "mortes")
 *  - file d'attente des messages envoyés hors-ligne
 *  - envoi / réception en JSON (remplaçable)
 *  - requêtes avec réponse (request) et délai maximum
 *  - plugins (hooks avant envoi, après réception, ouverture, fermeture...)
 *
 * Résultats traitables : send(), request(), connect(), close() ne lèvent
 * JAMAIS d'exception. Ils renvoient toujours un objet :
 *   { ok: true,  ... }   ou   { ok: false, error: WSError }
 * Chaque message reçu est normalisé en :
 *   { type, data, id, replyTo, raw, receivedAt }
 */

// ───────────────────────── Utilitaires ─────────────────────────

class Emitter {
  #handlers = new Map();
  on(evt, fn) {
    if (!this.#handlers.has(evt)) this.#handlers.set(evt, new Set());
    this.#handlers.get(evt).add(fn);
    return () => this.off(evt, fn); // renvoie une fonction pour se désabonner
  }
  off(evt, fn) { this.#handlers.get(evt)?.delete(fn); }
  once(evt, fn) {
    const off = this.on(evt, (...a) => { off(); fn(...a); });
    return off;
  }
  emit(evt, ...args) {
    for (const fn of [...(this.#handlers.get(evt) ?? [])]) {
      try { fn(...args); }
      catch (e) { if (evt !== 'error') this.emit('error', e); }
    }
  }
}

export const State = Object.freeze({
  IDLE: 'idle', CONNECTING: 'connecting', OPEN: 'open',
  CLOSING: 'closing', RECONNECTING: 'reconnecting', CLOSED: 'closed',
});

/** Toutes les erreurs ont un `code` stable pour pouvoir les traiter. */
export class WSError extends Error {
  constructor(code, message, cause) {
    super(message, { cause });
    this.name = 'WSError';
    this.code = code;
  }
}

let counter = 0;
const uid = () => globalThis.crypto?.randomUUID?.() ?? `${Date.now().toString(36)}-${(++counter).toString(36)}`;
const mix = (def, val) => val === false ? { ...def, enabled: false } : { ...def, ...(val ?? {}) };

function defaultDecode(raw) {
  if (typeof raw !== 'string') return raw;
  try { return JSON.parse(raw); } catch { return raw; } // texte non-JSON : gardé tel quel
}

function defaultNormalize(payload, raw) {
  const isObj = payload && typeof payload === 'object' && !Array.isArray(payload);
  return {
    type: isObj && typeof payload.type === 'string' ? payload.type : 'message',
    data: isObj && 'data' in payload ? payload.data : payload,
    id: isObj ? payload.id : undefined,
    replyTo: isObj ? payload.replyTo : undefined,
    raw,
    receivedAt: Date.now(),
  };
}

const DEFAULTS = {
  url: null,                    // chaîne, ou fonction (async) qui renvoie l'URL (utile pour un jeton frais)
  protocols: undefined,
  WebSocketImpl: undefined,
  autoConnect: false,
  reconnect: { enabled: true, minDelay: 500, maxDelay: 30000, factor: 2, jitter: 0.3, maxRetries: Infinity },
  heartbeat: { enabled: true, interval: 25000, timeout: 10000, pingType: 'ping' },
  queue: { enabled: true, max: 100 },
  requestTimeout: 10000,
  codec: { encode: (msg) => JSON.stringify(msg), decode: defaultDecode },
  normalize: defaultNormalize,
  plugins: [],
};

// ───────────────────────── Client ─────────────────────────

export class WSClient extends Emitter {
  #ws = null;
  #state = State.IDLE;
  #attempt = 0;
  #manual = false;
  #timers = { reconnect: null, heartbeat: null };
  #queue = [];
  #pending = new Map();
  #plugins = [];
  #lastActivity = 0;
  #inbox = Promise.resolve();
  #ready = null;
  #stats = { sent: 0, received: 0, reconnects: 0, errors: 0, openedAt: null };

  constructor(options = {}) {
    super();
    this.options = {
      ...DEFAULTS, ...options,
      reconnect: mix(DEFAULTS.reconnect, options.reconnect),
      heartbeat: mix(DEFAULTS.heartbeat, options.heartbeat),
      queue: mix(DEFAULTS.queue, options.queue),
      codec: { ...DEFAULTS.codec, ...(options.codec ?? {}) },
    };
    this.on('error', () => { this.#stats.errors++; });
    for (const p of this.options.plugins) this.use(p);
    if (this.options.autoConnect) this.connect();
  }

  // ── Infos ──
  get state() { return this.#state; }
  get isOpen() { return this.#state === State.OPEN && this.#ws?.readyState === 1; }
  get stats() { return { ...this.#stats, queued: this.#queue.length, pending: this.#pending.size, state: this.#state }; }

  // ── Plugins ──
  /**
   * Un plugin est un objet (ou une fonction (client) => objet) avec, au choix :
   *   name, setup(client)              : à l'installation, peut ajouter des méthodes au client
   *   beforeSend(msg, client)          : modifier le message sortant ; `false` = l'annuler
   *   afterReceive(msg, client)        : modifier le message entrant ; `false` = l'ignorer
   *   onOpen(_, client) / onClose(info, client) / onError(err, client)
   * Un hook qui ne renvoie rien laisse le message inchangé.
   */
  use(plugin) {
    const p = typeof plugin === 'function' ? plugin(this) : plugin;
    if (!p) return this;
    this.#plugins.push(p);
    p.setup?.(this);
    return this;
  }

  async #pipe(name, msg) {
    for (const p of this.#plugins) {
      if (typeof p[name] !== 'function') continue;
      try {
        const out = await p[name](msg, this);
        if (out === false) return null;
        if (out !== undefined) msg = out;
      } catch (cause) {
        this.emit('error', new WSError('PLUGIN', `Plugin "${p.name ?? '?'}" (${name}) : ${cause.message}`, cause));
      }
    }
    return msg;
  }

  async #notify(name, info) {
    for (const p of this.#plugins) {
      if (typeof p[name] !== 'function') continue;
      try { await p[name](info, this); }
      catch (cause) { this.emit('error', new WSError('PLUGIN', `Plugin "${p.name ?? '?'}" (${name}) : ${cause.message}`, cause)); }
    }
  }

  // ── Connexion ──
  /** Résout avec { ok:true } à la première ouverture, ou { ok:false, error } si abandon. */
  connect() {
    if (this.isOpen) return Promise.resolve({ ok: true });
    if (this.#ready) return this.#ready.promise;
    this.#manual = false;
    clearTimeout(this.#timers.reconnect);
    let resolve;
    const promise = new Promise((r) => { resolve = r; });
    this.#ready = { promise, resolve };
    this.#open();
    return promise;
  }

  async #open() {
    const o = this.options;
    const WS = o.WebSocketImpl ?? globalThis.WebSocket;
    if (!WS) return this.#finalize(new WSError('NO_WEBSOCKET', 'WebSocket indisponible. Node < 22 : npm i ws puis { WebSocketImpl: WebSocket }'));
    this.#setState(State.CONNECTING);

    let url;
    try { url = typeof o.url === 'function' ? await o.url() : o.url; }
    catch (cause) {
      this.emit('error', new WSError('URL', 'Impossible d\'obtenir l\'URL', cause));
      return this.#afterClose({ code: 0, reason: 'url' });
    }
    if (!url) return this.#finalize(new WSError('NO_URL', 'Option "url" manquante'));
    if (this.#manual) return this.#finalize();

    let ws;
    try { ws = new WS(url, o.protocols); }
    catch (cause) {
      this.emit('error', new WSError('CONNECT', `Connexion impossible : ${cause.message}`, cause));
      return this.#afterClose({ code: 0, reason: 'connect' });
    }
    this.#ws = ws;

    ws.onopen = async () => {
      if (this.#ws !== ws) return;
      this.#attempt = 0;
      this.#stats.openedAt = Date.now();
      this.#setState(State.OPEN);
      this.#startHeartbeat();
      await this.#notify('onOpen');       // ex : le plugin d'authentification s'exécute ici, avant la file d'attente
      this.#flush();
      this.#ready?.resolve({ ok: true });
      this.#ready = null;
      this.emit('open');
    };
    ws.onmessage = (ev) => this.#onMessage(ev.data);
    ws.onerror = () => {
      if (this.#ws === ws) this.emit('error', new WSError('SOCKET', 'Erreur de socket WebSocket'));
    };
    ws.onclose = (ev) => {
      if (this.#ws !== ws) return;
      this.#ws = null;
      this.#afterClose({ code: ev.code, reason: ev.reason, wasClean: ev.wasClean });
    };
  }

  #afterClose(info) {
    this.#stopHeartbeat();
    this.#failPending(new WSError('CONNECTION_LOST', 'Connexion perdue avant la réponse'));
    this.#notify('onClose', info);
    this.emit('close', info);

    const r = this.options.reconnect;
    if (!this.#manual && r.enabled && this.#attempt < r.maxRetries) {
      const base = Math.min(r.maxDelay, r.minDelay * r.factor ** this.#attempt);
      const delay = Math.round(base * (1 + (Math.random() * 2 - 1) * r.jitter));
      this.#attempt++;
      this.#stats.reconnects++;
      this.#setState(State.RECONNECTING);
      this.emit('reconnecting', { attempt: this.#attempt, delay });
      this.#timers.reconnect = setTimeout(() => this.#open(), delay);
    } else {
      this.#finalize();
    }
  }

  #finalize(error) {
    this.#setState(State.CLOSED);
    if (error) this.emit('error', error);
    this.#ready?.resolve({ ok: false, error: error ?? new WSError('CLOSED', 'Connexion fermée') });
    this.#ready = null;
    this.emit('closed');
  }

  /** Fermeture volontaire : pas de reconnexion. */
  close(code = 1000, reason = 'client closed') {
    if (this.#state === State.CLOSED) return Promise.resolve({ ok: true });
    this.#manual = true;
    this.#queue = [];
    clearTimeout(this.#timers.reconnect);
    const done = new Promise((res) => this.once('closed', () => res({ ok: true })));
    if (this.#ws) {
      this.#setState(State.CLOSING);
      try { this.#ws.close(code, reason); } catch { /* déjà fermé */ }
    } else {
      this.#afterClose({ code, reason, wasClean: true });
    }
    return done;
  }

  #setState(s) {
    if (s === this.#state) return;
    const prev = this.#state;
    this.#state = s;
    this.emit('state', s, prev);
  }

  // ── Heartbeat ──
  #startHeartbeat() {
    const hb = this.options.heartbeat;
    this.#stopHeartbeat();
    if (!hb.enabled) return;
    this.#lastActivity = Date.now();
    this.#timers.heartbeat = setInterval(() => {
      if (Date.now() - this.#lastActivity > hb.interval + hb.timeout) {
        this.emit('error', new WSError('HEARTBEAT_TIMEOUT', 'Le serveur ne répond plus'));
        try { this.#ws?.close(4000, 'heartbeat timeout'); } catch { /* ignoré */ }
        return;
      }
      try { this.#ws?.send(this.options.codec.encode({ type: hb.pingType })); } catch { /* ignoré */ }
    }, hb.interval);
  }
  #stopHeartbeat() { clearInterval(this.#timers.heartbeat); this.#timers.heartbeat = null; }

  // ── Envoi ──
  /** Envoie { type, data }. Renvoie { ok, queued, message } ou { ok:false, error }. */
  send(type, data, { id, queue } = {}) {
    const msg = { type, data };
    if (id) msg.id = id;
    return this.#dispatch(msg, queue);
  }

  async #dispatch(msg, queue) {
    msg = await this.#pipe('beforeSend', msg);
    if (!msg) return { ok: false, error: new WSError('DROPPED', 'Message annulé par un plugin') };

    let payload;
    try { payload = this.options.codec.encode(msg); }
    catch (cause) { return { ok: false, error: new WSError('ENCODE', `Encodage impossible : ${cause.message}`, cause) }; }

    if (this.isOpen) {
      try { this.#ws.send(payload); this.#stats.sent++; return { ok: true, queued: false, message: msg }; }
      catch (cause) { return { ok: false, error: new WSError('SEND', `Envoi impossible : ${cause.message}`, cause) }; }
    }

    const q = this.options.queue;
    if (!(queue ?? q.enabled) || this.#state === State.CLOSED || this.#manual) {
      return { ok: false, error: new WSError('NOT_CONNECTED', 'Pas de connexion ouverte') };
    }
    if (this.#queue.length >= q.max) this.emit('dropped', this.#queue.shift().msg);
    this.#queue.push({ payload, msg });
    return { ok: true, queued: true, message: msg };
  }

  #flush() {
    while (this.#queue.length && this.isOpen) {
      const { payload } = this.#queue.shift();
      try { this.#ws.send(payload); this.#stats.sent++; } catch { break; }
    }
  }

  /** Envoie un message et attend la réponse (message dont replyTo === id). */
  async request(type, data, { timeout = this.options.requestTimeout } = {}) {
    const id = uid();
    const promise = new Promise((resolve) => {
      const timer = setTimeout(() => this.#settle(id, { ok: false, error: new WSError('TIMEOUT', `Pas de réponse en ${timeout} ms`) }), timeout);
      this.#pending.set(id, { resolve, timer });
    });
    const sent = await this.send(type, data, { id });
    if (!sent.ok) { this.#settle(id, sent); }
    return promise;
  }

  #settle(id, result) {
    const p = this.#pending.get(id);
    if (!p) return;
    clearTimeout(p.timer);
    this.#pending.delete(id);
    p.resolve(result);
  }
  #failPending(error) { for (const id of [...this.#pending.keys()]) this.#settle(id, { ok: false, error }); }

  // ── Réception ──
  #onMessage(raw) {
    this.#lastActivity = Date.now();
    this.#stats.received++;
    // la chaîne de promesses garantit que les messages sont traités dans l'ordre
    this.#inbox = this.#inbox.then(() => this.#process(raw)).catch((e) => this.emit('error', e));
  }

  async #process(raw) {
    let msg;
    try { msg = this.options.normalize(this.options.codec.decode(raw), raw); }
    catch (cause) { return this.emit('error', new WSError('DECODE', `Message illisible : ${cause.message}`, cause)); }

    msg = await this.#pipe('afterReceive', msg);
    if (!msg) return;

    if (msg.replyTo != null && this.#pending.has(msg.replyTo)) {
      this.#settle(msg.replyTo, msg.type === 'error'
        ? { ok: false, error: new WSError('REMOTE', String(msg.data?.message ?? msg.data ?? 'Erreur du serveur')), message: msg }
        : { ok: true, data: msg.data, message: msg });
    }
    this.emit('message', msg);
    this.emit(`message:${msg.type}`, msg);
  }

  /** Attend un message d'un type donné. Renvoie { ok, message } ou { ok:false, error }. */
  waitFor(type, { timeout = 10000, filter } = {}) {
    return new Promise((resolve) => {
      const timer = setTimeout(() => { off(); resolve({ ok: false, error: new WSError('TIMEOUT', `"${type}" non reçu en ${timeout} ms`) }); }, timeout);
      const off = this.on(`message:${type}`, (msg) => {
        if (filter && !filter(msg)) return;
        clearTimeout(timer); off(); resolve({ ok: true, message: msg, data: msg.data });
      });
    });
  }

  /** Flux de messages :  for await (const msg of client.messages('chat')) { ... } */
  async *messages(type) {
    const buffer = []; let wake; let done = false;
    const offMsg = this.on(type ? `message:${type}` : 'message', (m) => { buffer.push(m); wake?.(); });
    const offEnd = this.on('closed', () => { done = true; wake?.(); });
    try {
      while (true) {
        if (buffer.length) { yield buffer.shift(); continue; }
        if (done) return;
        await new Promise((r) => { wake = r; });
      }
    } finally { offMsg(); offEnd(); }
  }
}

// ───────────────────────── Plugins fournis ─────────────────────────

/** Affiche tout ce qui passe. Pratique pour comprendre et déboguer. */
export function loggerPlugin({ log = console.log, prefix = '[ws]' } = {}) {
  return {
    name: 'logger',
    beforeSend(msg) { log(prefix, '→', msg); },
    afterReceive(msg) { log(prefix, '←', msg); },
    onOpen() { log(prefix, 'connecté'); },
    onClose(info) { log(prefix, 'fermé', info); },
    onError(err) { log(prefix, 'erreur', err); },
  };
}

/** Envoie un jeton à chaque (re)connexion, avant les messages en attente. */
export function authPlugin({ getToken, type = 'auth' }) {
  return {
    name: 'auth',
    async onOpen(_, client) { await client.send(type, { token: await getToken() }); },
  };
}

/**
 * Ajoute client.subscribe(canal, handler) / client.unsubscribe(canal).
 * Les abonnements sont refaits automatiquement après une reconnexion.
 * Convention attendue du serveur : les messages portent data.channel.
 */
export function channelsPlugin() {
  const subs = new Map();
  return {
    name: 'channels',
    setup(client) {
      client.subscribe = async (channel, handler) => {
        if (!subs.has(channel)) subs.set(channel, new Set());
        if (handler) subs.get(channel).add(handler);
        return client.isOpen ? client.send('subscribe', { channel }) : { ok: true, queued: true };
      };
      client.unsubscribe = async (channel) => {
        subs.delete(channel);
        return client.isOpen ? client.send('unsubscribe', { channel }) : { ok: true };
      };
    },
    onOpen(_, client) { for (const channel of subs.keys()) client.send('subscribe', { channel }); },
    afterReceive(msg) { for (const h of subs.get(msg.data?.channel) ?? []) h(msg); },
  };
}