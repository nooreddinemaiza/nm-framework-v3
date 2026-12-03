/*!
 * Toaster 2.0 : toasts, alertes et dialogues (confirm / prompt) stylés avec Tailwind CSS.
 *
 * PRÉREQUIS
 *  - Tailwind CSS (v3.4+ ou v4) chargé sur la page, avec le mode sombre actif :
 *      v3 : tailwind.config = { darkMode: 'class' }       (ou 'media')
 *      v4 : @custom-variant dark (&:where(.dark, .dark *));   (ou défaut = media)
 *  - Si vous compilez Tailwind, ajoutez ce fichier à "content" : toutes les classes
 *    sont écrites en entier dans le code (aucune classe n'est construite dynamiquement).
 *
 * API
 *  Toasts
 *    Toaster.info | success | warning | danger | error | neutral (message, options)
 *    Toaster.loading(message, options)          -> handle unique { update, dismiss }
 *    Toaster.promise(promise, { loading, success, error }, options)
 *    Toaster.show(messages, options)            -> accepte string, tableau ou objet (ex. erreurs Laravel)
 *    Toaster.format(messages)                   -> normalise une réponse en texte lisible
 *    Toaster.dismissAll()
 *
 *    Options toast : type, title, duration (ms), persistent, dismissible, position
 *      ('top|bottom'-'left|center|right'), progress (barre), pauseOnHover, id (anti-doublon),
 *      action { label, onClick(handle) }, onClose(), maxToasts, zIndex
 *
 *  Dialogues (retournent une Promise)
 *    Toaster.alert(message, options)            -> void
 *    Toaster.confirm(message, options)          -> boolean
 *    Toaster.prompt(fields, options)            -> null | valeur | { [name]: valeur }
 *
 *    Champs prompt : name, label, type (text, email, password, number, tel, url, date,
 *      textarea, select, checkbox), placeholder, value, required, hint, errorText, options,
 *      rows, min, max, minLength, maxLength, pattern, counter, autocomplete,
 *      strength (password : jauge de robustesse), matches (nom d'un autre champ),
 *      validate(value, allValues) -> message d'erreur | undefined
 *
 *    Options prompt : type, title, message, confirmText, cancelText, closeOnOverlayClick,
 *      closeOnEsc, persistent, onSubmit(result, { close, setErrors, clearErrors, setLoading }),
 *      zIndex, columns ('auto' | 1 | 2 | 3). En 'auto', plus de 4 champs passent en 2 colonnes
 *      (1 colonne sur mobile). Un champ avec fullWidth: true (ou un textarea) prend toute la largeur. En mode persistent, onSubmit peut renvoyer une Promise : le bouton affiche
 *      alors un spinner, et une erreur { errors: { champ: 'message' } } est affichée sur les champs.
 *
 *  Toaster.configure({ position, duration, maxToasts, zIndex, labels: {...} })
 */
(function (global) {
    'use strict';

    /* ==========================================================
     * Configuration
     * ========================================================== */
    const DEFAULTS = {
        type: 'info',
        title: '',
        duration: 5000,
        dismissible: true,
        position: 'bottom-right',
        persistent: false,
        zIndex: 9999,
        progress: true,
        pauseOnHover: true,
        id: null,
        action: null,
        onClose: null,
        maxToasts: 5,
    };

    const LABELS = {
        close: 'Fermer',
        confirm: 'Confirmer',
        cancel: 'Annuler',
        ok: 'OK',
        save: 'Enregistrer',
        showPassword: 'Afficher le mot de passe',
        hidePassword: 'Masquer le mot de passe',
        required: 'Ce champ est requis.',
        email: 'Adresse e-mail invalide.',
        pattern: 'Format invalide.',
        match: 'Les valeurs ne correspondent pas.',
        minLength: (n) => `${n} caractères minimum.`,
        maxLength: (n) => `${n} caractères maximum.`,
        min: (n) => `La valeur doit être supérieure ou égale à ${n}.`,
        max: (n) => `La valeur doit être inférieure ou égale à ${n}.`,
        strength: ['Très faible', 'Faible', 'Moyen', 'Bon', 'Fort'],
        genericError: 'Une erreur est survenue.',
    };

    let overlayZIndexCounter = 10000;
    let uid = 0;

    /* ==========================================================
     * Utilitaires DOM
     * ========================================================== */
    const toks = (s) => s.split(/\s+/).filter(Boolean);
    const addCls = (el, s) => el.classList.add(...toks(s));
    const rmCls = (el, s) => el.classList.remove(...toks(s));
    const swapCls = (el, from, to) => { rmCls(el, from); addCls(el, to); };

    function h(tag, className = '', props = {}) {
        const el = document.createElement(tag);
        if (className) el.className = className;
        for (const [k, v] of Object.entries(props)) {
            if (v === undefined || v === null || v === false) continue;
            if (k === 'text') el.textContent = v;
            else el.setAttribute(k, v === true ? '' : v);
        }
        return el;
    }

    /* ==========================================================
     * Icônes (Heroicons outline)
     * ========================================================== */
    const PATHS = {
        info: '<path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />',
        success: '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />',
        warning: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />',
        danger: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />',
        neutral: '<path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />',
        eye: '<path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />',
        eyeOff: '<path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />',
    };

    const icon = (name, cls) =>
        `<svg class="${cls}" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">${PATHS[name]}</svg>`;

    const spinner = (cls) =>
        `<svg class="${cls} animate-spin motion-reduce:animate-none" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>`;

    const CLOSE_SVG = '<svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" /></svg>';

    /* ==========================================================
     * Styles par type (classes Tailwind complètes, avec variantes dark:)
     * ========================================================== */
    const TYPES = {
        info: {
            border: 'border-l-blue-500 dark:border-l-blue-400',
            top: 'border-t-blue-500 dark:border-t-blue-400',
            icon: 'text-blue-500 dark:text-blue-400',
            bar: 'bg-blue-500 dark:bg-blue-400',
            btn: 'bg-blue-600 hover:bg-blue-700 focus-visible:ring-blue-500 dark:bg-blue-500 dark:hover:bg-blue-400',
        },
        success: {
            border: 'border-l-green-500 dark:border-l-green-400',
            top: 'border-t-green-500 dark:border-t-green-400',
            icon: 'text-green-500 dark:text-green-400',
            bar: 'bg-green-500 dark:bg-green-400',
            btn: 'bg-green-600 hover:bg-green-700 focus-visible:ring-green-500 dark:bg-green-500 dark:hover:bg-green-400',
        },
        warning: {
            border: 'border-l-amber-500 dark:border-l-amber-400',
            top: 'border-t-amber-500 dark:border-t-amber-400',
            icon: 'text-amber-500 dark:text-amber-400',
            bar: 'bg-amber-500 dark:bg-amber-400',
            btn: 'bg-amber-600 hover:bg-amber-700 focus-visible:ring-amber-500 dark:bg-amber-600 dark:hover:bg-amber-500',
        },
        danger: {
            border: 'border-l-red-500 dark:border-l-red-400',
            top: 'border-t-red-500 dark:border-t-red-400',
            icon: 'text-red-500 dark:text-red-400',
            bar: 'bg-red-500 dark:bg-red-400',
            btn: 'bg-red-600 hover:bg-red-700 focus-visible:ring-red-500 dark:bg-red-500 dark:hover:bg-red-400',
        },
        neutral: {
            border: 'border-l-gray-400 dark:border-l-gray-500',
            top: 'border-t-gray-400 dark:border-t-gray-500',
            icon: 'text-gray-500 dark:text-gray-400',
            bar: 'bg-gray-400 dark:bg-gray-500',
            btn: 'bg-gray-800 hover:bg-gray-900 focus-visible:ring-gray-500 dark:bg-gray-600 dark:hover:bg-gray-500',
        },
        loading: {
            border: 'border-l-indigo-500 dark:border-l-indigo-400',
            top: 'border-t-indigo-500 dark:border-t-indigo-400',
            icon: 'text-indigo-500 dark:text-indigo-400',
            bar: 'bg-indigo-500 dark:bg-indigo-400',
            btn: 'bg-indigo-600 hover:bg-indigo-700 focus-visible:ring-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400',
        },
    };

    const typeOf = (t) => (t === 'error' ? 'danger' : TYPES[t] ? t : 'info');
    const typeIcon = (t, cls) => (t === 'loading' ? spinner(cls) : icon(t, cls));

    const POSITIONS = {
        'top-left': { box: 'top-0 left-0', top: true },
        'top-center': { box: 'top-0 left-1/2 -translate-x-1/2', top: true },
        'top-right': { box: 'top-0 right-0', top: true },
        'bottom-left': { box: 'bottom-0 left-0', top: false },
        'bottom-center': { box: 'bottom-0 left-1/2 -translate-x-1/2', top: false },
        'bottom-right': { box: 'bottom-0 right-0', top: false },
    };

    /* États d'animation (toujours retirés puis ajoutés, jamais cumulés) */
    const HIDDEN_BOTTOM = 'opacity-0 translate-y-2 scale-95';
    const HIDDEN_TOP = 'opacity-0 -translate-y-2 scale-95';
    const SHOWN = 'opacity-100 translate-y-0 scale-100';

    /* ==========================================================
     * Toasts
     * ========================================================== */
    const TOAST_BASE = 'pointer-events-auto relative flex items-start gap-3 overflow-hidden rounded-xl border border-l-4 border-gray-200 bg-white p-3.5 pb-4 text-sm text-gray-800 shadow-lg ring-1 ring-black/5 transition duration-200 ease-out motion-reduce:transition-none dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 dark:ring-white/10';
    const CLOSE_CLS = 'shrink-0 rounded-md p-0.5 text-gray-400 transition hover:text-gray-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gray-400 dark:text-gray-500 dark:hover:text-gray-300';
    const ACTION_CLS = 'inline-flex rounded-md bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700 transition hover:bg-gray-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gray-400 dark:bg-gray-700 dark:text-gray-100 dark:hover:bg-gray-600';

    const registry = new Map(); // id -> handle (anti-doublon)

    function getContainer(position, zIndex) {
        const key = POSITIONS[position] ? position : 'bottom-right';
        let c = document.querySelector(`[data-toaster-container="${key}"]`);
        if (!c) {
            c = h('div', `pointer-events-none fixed flex w-full max-w-sm flex-col gap-2.5 p-4 ${POSITIONS[key].box}`, {
                'data-toaster-container': key,
                'aria-live': 'polite',
            });
            c._toasts = [];
            document.body.appendChild(c);
        }
        if (zIndex !== undefined && zIndex !== null) c.style.zIndex = zIndex;
        return c;
    }

    function createToast(message, options = {}) {
        const opts = Object.assign({}, DEFAULTS, options);
        opts.type = typeOf(opts.type);
        if (opts.type === 'loading' && options.duration === undefined && options.persistent === undefined) {
            opts.persistent = true;
        }
        if (opts.persistent) opts.dismissible = true;

        if (opts.id && registry.has(opts.id)) {
            const existing = registry.get(opts.id);
            existing.update(message, options);
            return existing;
        }

        const posKey = POSITIONS[opts.position] ? opts.position : 'bottom-right';
        const pos = POSITIONS[posKey];
        const container = getContainer(posKey, opts.zIndex);
        const hiddenCls = pos.top ? HIDDEN_TOP : HIDDEN_BOTTOM;

        const el = h('div', `${TOAST_BASE} ${hiddenCls}`);
        const iconWrap = h('span', 'mt-0.5 shrink-0');
        const content = h('div', 'min-w-0 flex-1');
        const titleEl = h('p', 'mb-0.5 font-semibold text-gray-900 dark:text-white');
        const msgEl = h('p', 'break-words leading-snug text-gray-600 dark:text-gray-300');
        const actionsEl = h('div', 'mt-2 flex gap-2');
        content.append(titleEl, msgEl, actionsEl);

        const closeBtn = h('button', CLOSE_CLS, { type: 'button', 'aria-label': LABELS.close });
        closeBtn.innerHTML = CLOSE_SVG;

        const track = h('div', 'absolute inset-x-0 bottom-0 h-1 bg-black/5 dark:bg-white/10', { 'aria-hidden': 'true' });
        const bar = h('div', 'h-full w-full origin-left');
        track.appendChild(bar);
        el.append(iconWrap, content, closeBtn, track);

        let applied = null;
        let anim = null;
        let hovering = false;
        let dismissed = false;

        function renderType() {
            const t = TYPES[opts.type];
            if (applied) {
                rmCls(el, applied.border);
                rmCls(iconWrap, applied.icon);
                rmCls(bar, applied.bar);
            }
            addCls(el, t.border);
            addCls(iconWrap, t.icon);
            addCls(bar, t.bar);
            applied = t;
            iconWrap.innerHTML = typeIcon(opts.type, 'h-5 w-5');
            el.setAttribute('role', opts.type === 'danger' || opts.type === 'warning' ? 'alert' : 'status');
        }

        function renderContent(msg) {
            if (msg !== undefined) msgEl.textContent = msg === null ? '' : String(msg);
            titleEl.textContent = opts.title || '';
            titleEl.classList.toggle('hidden', !opts.title);
            closeBtn.classList.toggle('hidden', !opts.dismissible);
            actionsEl.replaceChildren();
            actionsEl.classList.toggle('hidden', !opts.action);
            if (opts.action) {
                const btn = h('button', ACTION_CLS, { type: 'button', text: opts.action.label });
                btn.addEventListener('click', () => {
                    const r = typeof opts.action.onClick === 'function' ? opts.action.onClick(handle) : undefined;
                    if (r !== false) dismiss();
                });
                actionsEl.appendChild(btn);
            }
        }

        function stopTimer() {
            if (anim) {
                anim.onfinish = null;
                anim.cancel();
                anim = null;
            }
        }

        function startTimer() {
            stopTimer();
            const timed = !opts.persistent && opts.duration > 0;
            track.classList.toggle('invisible', !(timed && opts.progress));
            if (!timed) return;
            anim = bar.animate(
                [{ transform: 'scaleX(1)' }, { transform: 'scaleX(0)' }],
                { duration: opts.duration, easing: 'linear', fill: 'forwards' }
            );
            anim.onfinish = () => dismiss();
            if (hovering) anim.pause();
        }

        function dismiss() {
            if (dismissed) return;
            dismissed = true;
            stopTimer();
            if (opts.id) registry.delete(opts.id);
            const i = container._toasts.indexOf(handle);
            if (i > -1) container._toasts.splice(i, 1);
            swapCls(el, SHOWN, hiddenCls);
            setTimeout(() => {
                el.remove();
                if (typeof opts.onClose === 'function') opts.onClose();
            }, 200);
        }

        function update(msg, patch = {}) {
            if (dismissed) return;
            Object.assign(opts, patch);
            opts.type = typeOf(opts.type);
            if (patch.type !== undefined) {
                if (patch.persistent === undefined) opts.persistent = opts.type === 'loading' && patch.duration === undefined;
                if (patch.duration === undefined && opts.type !== 'loading') opts.duration = DEFAULTS.duration;
            }
            if (opts.persistent) opts.dismissible = true;
            renderType();
            renderContent(msg);
            startTimer();
        }

        const handle = {
            el,
            id: opts.id,
            dismiss,
            update,
            pause: () => { hovering = true; if (anim) anim.pause(); },
            resume: () => { hovering = false; if (anim) anim.play(); },
        };

        closeBtn.addEventListener('click', dismiss);
        if (opts.pauseOnHover) {
            el.addEventListener('mouseenter', handle.pause);
            el.addEventListener('mouseleave', handle.resume);
            el.addEventListener('focusin', handle.pause);
            el.addEventListener('focusout', handle.resume);
        }

        renderType();
        renderContent(message);

        if (pos.top) container.prepend(el);
        else container.appendChild(el);
        void el.offsetHeight; // force le calcul de style avant la transition d'entrée
        requestAnimationFrame(() => swapCls(el, hiddenCls, SHOWN));
        startTimer();

        container._toasts.push(handle);
        if (opts.id) registry.set(opts.id, handle);
        while (container._toasts.length > opts.maxToasts) container._toasts[0].dismiss();

        return handle;
    }

    function collectMessages(value, results, seen = new WeakSet()) {
        if (value === undefined || value === null || typeof value === 'boolean') return;
        if (typeof value === 'string' || typeof value === 'number') {
            const message = String(value).trim();
            if (message && !results.includes(message)) results.push(message);
            return;
        }
        if (typeof value !== 'object' || seen.has(value)) return;
        seen.add(value);

        if (value instanceof Error) {
            collectMessages(value.message, results, seen);
            return;
        }
        if (Array.isArray(value)) {
            value.forEach((item) => collectMessages(item, results, seen));
            return;
        }

        const messageKeys = ['errors', 'error', 'message', 'detail', 'title'];
        const hasMessageKey = messageKeys.some((key) => Object.prototype.hasOwnProperty.call(value, key));
        const values = hasMessageKey
            ? messageKeys.filter((key) => Object.prototype.hasOwnProperty.call(value, key)).map((key) => value[key])
            : Object.values(value);
        values.forEach((item) => collectMessages(item, results, seen));
    }

    function normalizeMessages(messages) {
        const normalized = [];
        collectMessages(messages, normalized);
        return normalized;
    }

    function showMany(messages, options = {}) {
        return normalizeMessages(messages).map((message) => createToast(message, options));
    }

    function promiseToast(promise, msgs = {}, options = {}) {
        const t = createToast(msgs.loading || '…', Object.assign({}, options, { type: 'loading' }));
        const resolveMsg = (m, arg, fallback) => (typeof m === 'function' ? m(arg) : m !== undefined ? m : fallback);
        Promise.resolve(promise).then(
            (res) => t.update(normalizeMessages(resolveMsg(msgs.success, res, '')).join(' '), { type: 'success', duration: options.duration }),
            (err) => t.update(normalizeMessages(resolveMsg(msgs.error, err, (err && err.message) || LABELS.genericError)).join(' ') || LABELS.genericError, { type: 'danger', duration: options.duration })
        );
        return promise;
    }

    function dismissAll() {
        document.querySelectorAll('[data-toaster-container]').forEach((c) => [...c._toasts].forEach((t) => t.dismiss()));
    }

    /* ==========================================================
     * Infrastructure des dialogues (pile, focus, scroll, clavier)
     * ========================================================== */
    const OVERLAY_BASE = 'fixed inset-0 flex items-center justify-center p-4 transition duration-200 motion-reduce:transition-none';
    const OVERLAY_HIDDEN = 'bg-gray-900/0 backdrop-blur-none dark:bg-black/0';
    const OVERLAY_SHOWN = 'bg-gray-900/50 backdrop-blur-sm dark:bg-black/60';
    const DIALOG_BASE = 'max-h-full w-full max-w-md overflow-y-auto rounded-2xl border border-t-4 border-gray-200 bg-white p-5 text-gray-800 shadow-2xl ring-1 ring-black/5 outline-none transition duration-200 motion-reduce:transition-none dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 dark:ring-white/10';
    const BTN_CANCEL = 'rounded-lg bg-gray-100 px-3.5 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gray-400 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-gray-700 dark:text-gray-200 dark:ring-offset-gray-800 dark:hover:bg-gray-600';
    const BTN_CONFIRM = 'inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-medium text-white shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:ring-offset-gray-800';
    const FOCUSABLE = 'button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])';

    const dialogStack = [];
    let scrollLocks = 0;

    function onGlobalKeydown(e) {
        const top = dialogStack[dialogStack.length - 1];
        if (top) top.onKeydown(e);
    }

    function lockScroll() {
        if (scrollLocks++ === 0) document.documentElement.classList.add('overflow-hidden');
    }
    function unlockScroll() {
        if (--scrollLocks <= 0) {
            scrollLocks = 0;
            document.documentElement.classList.remove('overflow-hidden');
        }
    }

    function trapFocus(e, root) {
        const items = [...root.querySelectorAll(FOCUSABLE)].filter((n) => n.offsetParent !== null);
        if (!items.length) { e.preventDefault(); return; }
        const first = items[0];
        const last = items[items.length - 1];
        const active = document.activeElement;
        if (e.shiftKey && (active === first || active === root)) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && active === last) { e.preventDefault(); first.focus(); }
    }

    /** Construit la structure commune (en-tête, corps optionnel, zone d'actions). */
    function scaffold(opts, withBody) {
        const typeKey = typeOf(opts.type === 'loading' ? 'info' : opts.type);
        const t = TYPES[typeKey];
        const id = `toaster-dlg-${++uid}`;

        const overlay = h('div', `${OVERLAY_BASE} ${OVERLAY_HIDDEN}`);
        const dialog = h('div', `${DIALOG_BASE} ${t.top} ${HIDDEN_BOTTOM}`, {
            role: 'dialog',
            'aria-modal': 'true',
            tabindex: '-1',
            'aria-labelledby': opts.title ? `${id}-title` : null,
            'aria-describedby': opts.message ? `${id}-msg` : null,
        });

        const head = h('div', 'flex items-start gap-3');
        head.innerHTML = `<span class="mt-0.5 shrink-0 ${t.icon}">${icon(typeKey, 'h-6 w-6')}</span><div class="min-w-0 flex-1"></div>`;
        const text = head.lastElementChild;
        if (opts.title) text.appendChild(h('p', 'text-base font-semibold text-gray-900 dark:text-white', { id: `${id}-title`, text: opts.title }));
        if (opts.message) text.appendChild(h('p', 'mt-1 whitespace-pre-line break-words text-sm leading-relaxed text-gray-600 dark:text-gray-300', { id: `${id}-msg`, text: opts.message }));
        dialog.appendChild(head);

        const body = withBody ? h('div', 'mt-4 space-y-3.5') : null;
        if (body) dialog.appendChild(body);

        const actions = h('div', 'mt-5 flex justify-end gap-2');
        dialog.appendChild(actions);

        const cancelBtn = h('button', BTN_CANCEL, { type: 'button' });
        const confirmBtn = h('button', `${BTN_CONFIRM} ${t.btn}`, { type: 'button' });
        const spin = h('span', 'hidden');
        spin.innerHTML = spinner('h-4 w-4');
        const label = h('span');
        confirmBtn.append(spin, label);

        return { id, overlay, dialog, body, actions, cancelBtn, confirmBtn, spin, label };
    }

    function present(parts, o) {
        const { overlay, dialog } = parts;
        const previous = document.activeElement;
        const autoZ = o.zIndex === null || o.zIndex === undefined;
        overlay.style.zIndex = autoZ ? (overlayZIndexCounter += 10) : o.zIndex;
        overlay.appendChild(dialog);
        document.body.appendChild(overlay);
        lockScroll();
        void overlay.offsetWidth;
        requestAnimationFrame(() => {
            swapCls(overlay, OVERLAY_HIDDEN, OVERLAY_SHOWN);
            swapCls(dialog, HIDDEN_BOTTOM, SHOWN);
        });

        const entry = {
            onKeydown(e) {
                if (e.key === 'Escape') {
                    if (o.closeOnEsc) { e.preventDefault(); o.onCancel(); }
                } else if (e.key === 'Tab') {
                    trapFocus(e, dialog);
                } else if (e.key === 'Enter' && !e.isComposing) {
                    o.onEnter(e);
                }
            },
        };
        dialogStack.push(entry);
        if (dialogStack.length === 1) document.addEventListener('keydown', onGlobalKeydown);

        if (o.closeOnOverlayClick) {
            overlay.addEventListener('mousedown', (e) => { if (e.target === overlay) o.onCancel(); });
        }
        (o.focusEl || dialog).focus();

        return {
            destroy() {
                const i = dialogStack.indexOf(entry);
                if (i > -1) dialogStack.splice(i, 1);
                if (!dialogStack.length) document.removeEventListener('keydown', onGlobalKeydown);
                unlockScroll();
                if (autoZ) overlayZIndexCounter -= 10;
                swapCls(overlay, OVERLAY_SHOWN, OVERLAY_HIDDEN);
                swapCls(dialog, SHOWN, HIDDEN_BOTTOM);
                setTimeout(() => overlay.remove(), 200);
                if (previous && typeof previous.focus === 'function' && document.contains(previous)) previous.focus();
            },
        };
    }

    /* ==========================================================
     * Confirm / Alert
     * ========================================================== */
    const DIALOG_DEFAULTS = {
        type: 'info',
        title: '',
        confirmText: null,
        cancelText: null,
        closeOnOverlayClick: true,
        closeOnEsc: true,
        zIndex: null,
        showCancel: true,
        autoFocus: 'confirm', // 'cancel' conseillé pour les actions destructrices
    };

    function confirmDialog(message, options = {}) {
        const opts = Object.assign({}, DIALOG_DEFAULTS, options, { message });
        return new Promise((resolve) => {
            const parts = scaffold(opts, false);
            parts.label.textContent = opts.confirmText ?? (opts.showCancel ? LABELS.confirm : LABELS.ok);
            parts.cancelBtn.textContent = opts.cancelText ?? LABELS.cancel;
            if (opts.showCancel) parts.actions.appendChild(parts.cancelBtn);
            parts.actions.appendChild(parts.confirmBtn);

            let done = false;
            const finish = (result) => {
                if (done) return;
                done = true;
                modal.destroy();
                resolve(result);
            };
            const modal = present(parts, {
                zIndex: opts.zIndex,
                closeOnEsc: opts.closeOnEsc,
                closeOnOverlayClick: opts.closeOnOverlayClick,
                onCancel: () => finish(false),
                onEnter: (e) => {
                    if (e.target.tagName === 'BUTTON') return; // le bouton focalisé gère lui-même Entrée
                    e.preventDefault();
                    finish(true);
                },
                focusEl: opts.autoFocus === 'cancel' && opts.showCancel ? parts.cancelBtn : parts.confirmBtn,
            });
            parts.cancelBtn.addEventListener('click', () => finish(false));
            parts.confirmBtn.addEventListener('click', () => finish(true));
        });
    }

    function alertDialog(message, options = {}) {
        return confirmDialog(message, Object.assign({ showCancel: false }, options)).then(() => undefined);
    }

    /* ==========================================================
     * Prompt (un ou plusieurs champs)
     * ========================================================== */
    const PROMPT_DEFAULTS = {
        type: 'info',
        title: '',
        message: '',
        confirmText: null,
        cancelText: null,
        closeOnOverlayClick: false,
        closeOnEsc: true,
        persistent: false,
        onSubmit: null,
        zIndex: 8000,
        columns: 'auto', // 'auto' : 2 colonnes dès 5 champs ; ou 1, 2, 3
    };

    /* Mise en page en colonnes (classes complètes pour que Tailwind les détecte) */
    const COLS_GRID = {
        2: 'sm:grid-cols-2',
        3: 'sm:grid-cols-2 lg:grid-cols-3',
    };
    const COLS_WIDTH = { 2: 'max-w-2xl', 3: 'max-w-4xl' };
    const COLS_THRESHOLD = 4; // au-delà de ce nombre de champs, passage en colonnes

    const INPUT_BASE = 'block w-full rounded-lg border bg-white px-3 py-2 text-sm text-gray-900 placeholder-gray-400 shadow-sm outline-none transition focus:ring-2 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-gray-900 dark:text-gray-100 dark:placeholder-gray-500 dark:[color-scheme:dark]';
    const INPUT_OK = 'border-gray-300 focus:border-blue-500 focus:ring-blue-500/30 dark:border-gray-600 dark:focus:border-blue-400 dark:focus:ring-blue-400/30';
    const INPUT_ERR = 'border-red-500 focus:border-red-500 focus:ring-red-500/30 dark:border-red-400 dark:focus:border-red-400 dark:focus:ring-red-400/30';
    const TOGGLE_CLS = 'absolute inset-y-0 right-0 flex items-center rounded-r-lg px-3 text-gray-400 transition hover:text-gray-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-gray-500 dark:hover:text-gray-300';
    const SEG_BASE = 'h-1 flex-1 rounded-full transition-colors';
    const SEG_EMPTY = 'bg-gray-200 dark:bg-gray-700';
    const STRENGTH_CLS = [
        'bg-red-500 dark:bg-red-400',
        'bg-orange-500 dark:bg-orange-400',
        'bg-lime-500 dark:bg-lime-400',
        'bg-green-500 dark:bg-green-400',
    ];
    const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    function buildInput(field, type, id) {
        let input;
        if (type === 'textarea') {
            input = h('textarea', `${INPUT_BASE} ${INPUT_OK} min-h-[4.5rem] resize-y`);
            if (field.rows) input.rows = field.rows;
        } else if (type === 'select') {
            input = h('select', `${INPUT_BASE} ${INPUT_OK}`);
            (field.options || []).forEach((opt) => {
                const o = document.createElement('option');
                if (typeof opt === 'object' && opt !== null) {
                    o.value = opt.value;
                    o.textContent = opt.label ?? opt.value;
                } else {
                    o.value = opt;
                    o.textContent = opt;
                }
                input.appendChild(o);
            });
        } else {
            input = h('input', `${INPUT_BASE} ${INPUT_OK}${type === 'password' ? ' pr-10' : ''}`);
            input.type = type;
        }
        input.id = id;
        if (field.placeholder) input.placeholder = field.placeholder;
        if (field.value !== undefined && field.value !== null) input.value = field.value;
        if (field.min !== undefined) input.min = field.min;
        if (field.max !== undefined) input.max = field.max;
        if (field.maxLength) input.maxLength = field.maxLength;
        if (field.autocomplete) input.setAttribute('autocomplete', field.autocomplete);
        if (field.required) input.setAttribute('aria-required', 'true');
        return input;
    }

    function passwordScore(v) {
        if (!v) return 0;
        let s = 0;
        if (v.length >= 8) s++;
        if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
        if (/\d/.test(v)) s++;
        if (/[^A-Za-z0-9]/.test(v)) s++;
        if (v.length < 6) s = Math.min(s, 1);
        return s;
    }

    function buildField(field, idx, base) {
        const type = field.type || 'text';
        const name = field.name !== undefined ? field.name : idx === 0 ? 'value' : `field${idx}`;
        const id = `${base}-f${idx}`;
        const wrapper = h('div', 'text-left');
        const errorEl = h('p', 'mt-1 hidden text-xs text-red-600 dark:text-red-400', { id: `${id}-err`, role: 'alert' });
        let input;

        if (type === 'checkbox') {
            const label = h('label', 'flex cursor-pointer items-start gap-2.5 text-sm text-gray-700 dark:text-gray-200');
            input = h('input', 'mt-0.5 h-4 w-4 shrink-0 rounded border-gray-300 text-blue-600 focus:ring-2 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900 dark:focus:ring-blue-400', { type: 'checkbox', id });
            input.checked = !!field.value;
            label.append(input, h('span', '', { text: field.label || '' }));
            wrapper.appendChild(label);
        } else {
            if (field.label) {
                const label = h('label', 'mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-200', { for: id, text: field.label });
                if (field.required) label.appendChild(h('span', 'ml-0.5 text-red-500 dark:text-red-400', { text: '*', 'aria-hidden': 'true' }));
                wrapper.appendChild(label);
            }
            input = buildInput(field, type, id);
            const holder = h('div', 'relative');
            holder.appendChild(input);

            if (type === 'password') {
                const toggle = h('button', TOGGLE_CLS, { type: 'button', 'aria-label': LABELS.showPassword, 'aria-pressed': 'false' });
                toggle.innerHTML = icon('eye', 'h-5 w-5');
                toggle.addEventListener('mousedown', (e) => e.preventDefault()); // garde le focus dans le champ
                toggle.addEventListener('click', () => {
                    const show = input.type === 'password';
                    input.type = show ? 'text' : 'password';
                    toggle.innerHTML = icon(show ? 'eyeOff' : 'eye', 'h-5 w-5');
                    toggle.setAttribute('aria-label', show ? LABELS.hidePassword : LABELS.showPassword);
                    toggle.setAttribute('aria-pressed', String(show));
                });
                holder.appendChild(toggle);
            }
            wrapper.appendChild(holder);

            if (type === 'password' && field.strength) {
                const meter = h('div', 'mt-2');
                const bars = h('div', 'flex gap-1');
                const segs = [0, 1, 2, 3].map(() => bars.appendChild(h('div', `${SEG_BASE} ${SEG_EMPTY}`)));
                const lbl = h('p', 'mt-1 text-xs text-gray-500 dark:text-gray-400');
                meter.append(bars, lbl);
                wrapper.appendChild(meter);
                const refresh = () => {
                    const score = passwordScore(input.value);
                    const n = input.value ? Math.max(1, score) : 0;
                    segs.forEach((s, i) => { s.className = `${SEG_BASE} ${i < n ? STRENGTH_CLS[n - 1] : SEG_EMPTY}`; });
                    lbl.textContent = input.value ? LABELS.strength[score] : '';
                };
                input.addEventListener('input', refresh);
                refresh();
            }

            const showCounter = field.maxLength && (type === 'textarea' || field.counter);
            if (field.hint || showCounter) {
                const meta = h('div', 'mt-1 flex items-start justify-between gap-2');
                meta.appendChild(h('p', 'flex-1 text-xs text-gray-500 dark:text-gray-400', { text: field.hint || '' }));
                if (showCounter) {
                    const counter = h('p', 'ml-auto shrink-0 text-xs text-gray-400 dark:text-gray-500');
                    const refresh = () => { counter.textContent = `${input.value.length}/${field.maxLength}`; };
                    input.addEventListener('input', refresh);
                    refresh();
                    meta.appendChild(counter);
                }
                wrapper.appendChild(meta);
            }
        }
        wrapper.appendChild(errorEl);

        const ref = {
            field, name, input, wrapper, type,
            getValue() {
                if (type === 'checkbox') return input.checked;
                if (type === 'number') return input.value === '' ? '' : Number(input.value);
                return input.value;
            },
            setError(msg) {
                const on = !!msg;
                errorEl.textContent = on ? msg : '';
                errorEl.classList.toggle('hidden', !on);
                if (type !== 'checkbox') swapCls(input, on ? INPUT_OK : INPUT_ERR, on ? INPUT_ERR : INPUT_OK);
                if (on) {
                    input.setAttribute('aria-invalid', 'true');
                    input.setAttribute('aria-describedby', errorEl.id);
                } else {
                    input.removeAttribute('aria-invalid');
                    input.removeAttribute('aria-describedby');
                }
            },
            focus() { input.focus(); },
        };
        input.addEventListener(type === 'select' || type === 'checkbox' ? 'change' : 'input', () => ref.setError(null));
        return ref;
    }

    function validateField(ref, values) {
        const f = ref.field;
        const v = ref.getValue();

        if (ref.type === 'checkbox') {
            if (f.required && !v) return f.errorText || LABELS.required;
        } else {
            if (String(v).trim() === '') return f.required ? f.errorText || LABELS.required : undefined;
            const s = String(v);
            if (ref.type === 'email' && !EMAIL_RE.test(s.trim())) return LABELS.email;
            if (f.minLength && s.length < f.minLength) return LABELS.minLength(f.minLength);
            if (f.maxLength && s.length > f.maxLength) return LABELS.maxLength(f.maxLength);
            if (f.pattern && !(f.pattern instanceof RegExp ? f.pattern : new RegExp(f.pattern)).test(s)) return f.patternText || LABELS.pattern;
            if (ref.type === 'number') {
                if (f.min !== undefined && v < Number(f.min)) return LABELS.min(f.min);
                if (f.max !== undefined && v > Number(f.max)) return LABELS.max(f.max);
            }
            if (f.matches && values[f.matches] !== v) return LABELS.match;
        }
        if (typeof f.validate === 'function') {
            const r = f.validate(v, values);
            if (typeof r === 'string' && r) return r;
            if (r === false) return LABELS.pattern;
        }
        return undefined;
    }

    function promptDialog(fields, options = {}) {
        const opts = Object.assign({}, PROMPT_DEFAULTS, options);
        const fieldsArr = Array.isArray(fields) ? fields : [fields];

        return new Promise((resolve) => {
            const parts = scaffold(opts, true);
            parts.label.textContent = opts.confirmText ?? LABELS.save;
            parts.cancelBtn.textContent = opts.cancelText ?? LABELS.cancel;
            parts.actions.append(parts.cancelBtn, parts.confirmBtn);

            const refs = fieldsArr.map((f, i) => buildField(f, i, parts.id));

            let cols = opts.columns === 'auto'
                ? (fieldsArr.length > COLS_THRESHOLD ? 2 : 1)
                : Math.min(3, Math.max(1, Number(opts.columns) || 1));
            if (cols > 1) {
                parts.body.className = `mt-4 grid grid-cols-1 gap-x-4 gap-y-3.5 ${COLS_GRID[cols]}`;
                swapCls(parts.dialog, 'max-w-md', COLS_WIDTH[cols]);
            }
            refs.forEach((r) => {
                // les textarea (et tout champ { fullWidth: true }) occupent toute la largeur
                if (cols > 1 && (r.type === 'textarea' || r.field.fullWidth)) addCls(r.wrapper, 'sm:col-span-full');
                parts.body.appendChild(r.wrapper);
            });

            let done = false;
            let loading = false;

            const finish = (result) => {
                if (done) return;
                done = true;
                modal.destroy();
                resolve(result);
            };
            const cancel = () => { if (!loading) finish(null); };

            const setLoading = (on) => {
                loading = on;
                parts.confirmBtn.disabled = on;
                parts.cancelBtn.disabled = on;
                parts.spin.classList.toggle('hidden', !on);
            };
            const clearErrors = () => refs.forEach((r) => r.setError(null));
            const setErrors = (errors) => {
                if (!errors) return;
                let first = null;
                refs.forEach((r) => {
                    let msg = errors[r.name];
                    if (Array.isArray(msg)) msg = msg[0];
                    if (msg) {
                        r.setError(String(msg));
                        if (!first) first = r;
                    }
                });
                if (first) first.focus();
            };
            const collect = () => {
                const values = {};
                refs.forEach((r) => { values[r.name] = r.getValue(); });
                return values;
            };
            const handleError = (err) => {
                if (err && typeof err.errors === 'object' && err.errors) setErrors(err.errors);
                else createToast((err && err.message) || LABELS.genericError, { type: 'danger' });
            };

            const trySubmit = () => {
                if (loading) return;
                clearErrors();
                const values = collect();
                let first = null;
                refs.forEach((r) => {
                    const msg = validateField(r, values);
                    if (msg) {
                        r.setError(msg);
                        if (!first) first = r;
                    }
                });
                if (first) { first.focus(); return; }

                const result = refs.length === 1 ? values[refs[0].name] : values;

                if (opts.persistent && typeof opts.onSubmit === 'function') {
                    let ret;
                    try {
                        ret = opts.onSubmit(result, { close: () => finish(result), setErrors, clearErrors, setLoading });
                    } catch (e) {
                        handleError(e);
                        return;
                    }
                    if (ret && typeof ret.then === 'function') {
                        setLoading(true);
                        ret.then(undefined, handleError).then(() => { if (!done) setLoading(false); });
                    }
                    return;
                }
                finish(result);
            };

            const modal = present(parts, {
                zIndex: opts.zIndex,
                closeOnEsc: opts.closeOnEsc,
                closeOnOverlayClick: opts.closeOnOverlayClick,
                onCancel: cancel,
                onEnter: (e) => {
                    const tag = e.target.tagName;
                    if (tag === 'TEXTAREA' || tag === 'BUTTON') return;
                    e.preventDefault();
                    trySubmit();
                },
                focusEl: refs[0] ? refs[0].input : parts.confirmBtn,
            });
            parts.cancelBtn.addEventListener('click', cancel);
            parts.confirmBtn.addEventListener('click', trySubmit);
        });
    }

    /* ==========================================================
     * API publique
     * ========================================================== */
    const withType = (type) => (msg, opts) => showMany(msg, Object.assign({}, opts, { type }));

    const Toaster = {
        version: '2.0.0',
        configure(config = {}) {
            const { labels, ...rest } = config;
            if (labels) Object.assign(LABELS, labels);
            Object.assign(DEFAULTS, rest);
            return Toaster;
        },
        show: showMany,
        format: (messages) => normalizeMessages(messages).join(' '),
        info: withType('info'),
        success: withType('success'),
        warning: withType('warning'),
        danger: withType('danger'),
        error: withType('danger'),
        neutral: withType('neutral'),
        loading: (msg, opts) => createToast(String(msg), Object.assign({}, opts, { type: 'loading' })),
        promise: promiseToast,
        dismissAll,
        alert: alertDialog,
        confirm: confirmDialog,
        prompt: promptDialog,
    };

    global.Toaster = Toaster;
    if (typeof module !== 'undefined' && module.exports) module.exports = Toaster;
})(typeof window !== 'undefined' ? window : globalThis);