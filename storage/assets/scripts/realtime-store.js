/**
 * realtime-store.js : store Alpine autonome (WebSocket natif, aucune dépendance).
 *
 * Le serveur envoie { type, data }.
 *
 * API :
 *   $store.realtime.connected / .hasData                   états réactifs
 *   $store.realtime.on('success', (data, msg) => ...)      renvoie une fonction de désabonnement
 *   $store.realtime.on('*', (data, msg) => ...)            tous les types
 *   $store.realtime.send(type, data)                       renvoie true/false
 *   $store.realtime.connect() / .disconnect()
 *   x-realtime:success="push($payload)"                    directive ($payload = data, $msg = message)
 *
 * ORDRE DES SCRIPTS : ce fichier AVANT Alpine.
 *   <script src="/assets/js/realtime-store.js"></script>
 *   <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
 */
(() => {
    const CONFIG = {
        ticketUrl: '/dashboard/realtime/ticket',
        wsPath: '/ws',
        autoConnect: true,          // connexion dès l'initialisation du store
        domEvents: true,            // émet aussi app:realtime / app:realtime-status sur window
        stopStatuses: [401, 403],   // statuts du ticket qui arrêtent les tentatives (ajoutez 422 si besoin)
        baseDelay: 1000,
        maxDelay: 30000,
        jitter: 500,                // aléa ajouté au délai (ms)
        rateLimit: { code: 4429, delay: 30000 }, // code de fermeture "trop de requêtes"
        heartbeat: { enabled: false, interval: 25000, timeout: 10000 }, // true seulement si le serveur répond à {type:'ping'}
    };

    // À adapter si votre getCsrfToken n'est pas global.
    const csrfToken = () => window.getCsrfToken?.() ?? '';

    /** Appelée à CHAQUE (re)connexion : un ticket frais est donc demandé à chaque fois. */
    async function getWsUrl() {
        const response = await fetch(`${CONFIG.ticketUrl}?csrf_token=${csrfToken()}`, {
            method: 'GET',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            if (CONFIG.stopStatuses.includes(response.status)) return null; // null = on abandonne
            throw new Error(`Ticket WebSocket indisponible (${response.status}).`);
        }

        const { ticket } = await response.json();
        const protocol = location.protocol === 'https:' ? 'wss:' : 'ws:';
        return `${protocol}//${location.host}${CONFIG.wsPath}?ticket=${encodeURIComponent(ticket)}`;
    }

    document.addEventListener('alpine:init', () => {
        // Tout l'état technique reste HORS du store : les objets WebSocket et les Map
        // ne doivent pas passer par le Proxy réactif d'Alpine.
        let ws = null;
        let attempt = 0;
        let connecting = false;
        let manual = false;
        let reconnectTimer = null;
        let heartbeatTimer = null;
        let lastActivity = 0;
        const handlers = new Map(); // type -> Set<fn>
        let debugOff = null;
        const emit = (msg) => {
            for (const key of [msg.type, '*']) {
                for (const fn of [...(handlers.get(key) ?? [])]) {
                    try { fn(msg.data, msg); }
                    catch (error) { console.error(`[realtime] handler "${key}" :`, error); }
                }
            }
        };

        const stopHeartbeat = () => { clearInterval(heartbeatTimer); heartbeatTimer = null; };
        const startHeartbeat = (socket) => {
            stopHeartbeat();
            const hb = CONFIG.heartbeat;
            if (!hb.enabled) return;
            lastActivity = Date.now();
            heartbeatTimer = setInterval(() => {
                if (Date.now() - lastActivity > hb.interval + hb.timeout) {
                    socket.close(4000, 'heartbeat timeout');
                    return;
                }
                if (socket.readyState === WebSocket.OPEN) socket.send(JSON.stringify({ type: 'ping' }));
            }, hb.interval);
        };

        Alpine.store('realtime', {
            connected: false,
            hasData: false,

            init() {
                if (CONFIG.autoConnect) this.connect();
            },

            _setStatus(connected) {
                this.connected = connected;
                this.hasData = false;
                if (CONFIG.domEvents) {
                    window.dispatchEvent(new CustomEvent('app:realtime-status', { detail: { connected } }));
                }
            },

            _scheduleReconnect(code = 0) {
                if (manual) return;
                const delay = code === CONFIG.rateLimit.code
                    ? CONFIG.rateLimit.delay
                    : Math.min(CONFIG.maxDelay, CONFIG.baseDelay * 2 ** attempt++) + Math.random() * CONFIG.jitter;
                clearTimeout(reconnectTimer);
                reconnectTimer = setTimeout(() => this.connect(), delay);
            },

            // ── API publique ──

            async connect() {
                if (connecting || ws?.readyState === WebSocket.OPEN || ws?.readyState === WebSocket.CONNECTING) return;

                manual = false;
                clearTimeout(reconnectTimer);
                connecting = true;
                try {
                    const url = await getWsUrl();
                    if (!url || manual) return; // pas de ticket (401/403) ou disconnect() appelé entre-temps

                    const socket = new WebSocket(url);
                    ws = socket;

                    socket.onopen = () => {
                        attempt = 0;
                        startHeartbeat(socket);
                        this._setStatus(true);
                    };

                    socket.onmessage = (event) => {
                        lastActivity = Date.now();
                        let msg;
                        try { msg = JSON.parse(event.data); }
                        catch (error) { console.error('[realtime] message invalide.', error); return; }
                        if (!msg || typeof msg !== 'object' || typeof msg.type !== 'string') return;

                        if (msg.type === 'pong') return; // réponse au heartbeat
                        if (msg.data !== undefined) this.hasData = true;
                        if (CONFIG.domEvents) {
                            window.dispatchEvent(new CustomEvent('app:realtime', { detail: msg }));
                        }
                        emit(msg);
                    };

                    socket.onclose = (event) => {
                        if (ws !== socket) return; // socket remplacée : on ignore
                        ws = null;
                        stopHeartbeat();
                        this._setStatus(false);
                        this._scheduleReconnect(event.code);
                    };

                    // onerror est toujours suivi de onclose : rien à faire ici.
                    socket.onerror = () => { };
                } catch (error) {
                    this._scheduleReconnect();
                } finally {
                    connecting = false;
                }
            },

            disconnect() {
                manual = true;
                clearTimeout(reconnectTimer);
                stopHeartbeat();
                ws?.close(1000, 'client closed');
            },

            send(type, data) {
                if (ws?.readyState !== WebSocket.OPEN) return false;
                try { ws.send(JSON.stringify({ type, data })); return true; }
                catch { return false; }
            },

            /**
             * S'abonne à un type de message : handler(data, msg). '*' = tous les types.
             * Renvoie la fonction de désabonnement.
             */
            on(type, handler) {
                if (!handlers.has(type)) handlers.set(type, new Set());
                handlers.get(type).add(handler);
                return () => handlers.get(type)?.delete(handler);
            },
            debug() {
                if (debugOff) {
                    debugOff();
                    debugOff = null;
                    console.log('[realtime] debug désactivé');
                    return false;
                }

                // Snapshot : état de la connexion + types écoutés
                const states = ['CONNECTING', 'OPEN', 'CLOSING', 'CLOSED'];
                console.log('[realtime] connexion :', {
                    connected: this.connected,
                    readyState: ws ? states[ws.readyState] : 'aucune socket',
                    url: ws?.url?.replace(/ticket=[^&]+/, 'ticket=***') ?? null,
                });

                const channels = [...handlers].map(([type, set]) => ({ type, abonnés: set.size }));
                if (channels.length) console.table(channels);
                else console.log('[realtime] aucun type écouté pour le moment');

                debugOff = this.on('*', (data, msg) => console.log('[realtime]', msg.type, data));
                console.log('[realtime] debug activé');
                return true;
            },
        });

        /**
         * Directive HTML :  x-realtime:<type>="expression"
         * Dans l'expression : $payload (= data) et $msg (= { type, data }).
         * Désabonnement automatique quand l'élément quitte le DOM.
         */
        Alpine.directive('realtime', (el, { value, expression }, { evaluateLater, cleanup }) => {
            const run = evaluateLater(expression);
            const off = Alpine.store('realtime').on(value || '*', (data, msg) => {
                run(() => { }, { scope: { $payload: data, $msg: msg } });
            });
            cleanup(off);
        });
    });
})();