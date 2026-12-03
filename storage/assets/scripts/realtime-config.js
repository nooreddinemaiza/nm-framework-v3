document.addEventListener('alpine:init', () => {
    Alpine.store('websocket', {
        _abortControllers: {},
        _lastRequestAt: {},
        _minInterval: 400,
        loading: { save: false, disable: false, secret: false },
        errors: {},
        state: { enabled: false, reachable: null, configured: false, hasSecret: false },
        form: { enabled: false, host: '127.0.0.1', port: '8081', allowed_origins: '', public_url: '' },
        restartNeeded: false,

        // Alimente le store avec l'état rendu côté serveur (ou renvoyé par l'API).
        hydrate(data) {
            if (!data) return;
            this.state = {
                enabled: !!data.use_websocket,
                reachable: data.reachable ?? null,
                configured: !!data.configured,
                hasSecret: !!data.has_secret,
            };
            this.form = {
                enabled: !!data.use_websocket,
                host: data.host || '127.0.0.1',
                port: String(data.port || '8081'),
                allowed_origins: data.allowed_origins || '',
                public_url: data.public_url || '',
            };
        },

        get status() {
            if (!this.state.enabled) return 'disabled';
            return this.state.reachable === true ? 'online' : 'unreachable';
        },

        _validate() {
            const errors = {};
            const host = this.form.host.trim();
            const port = String(this.form.port).trim();
            if (!host) errors.host = ["L'adresse d'écoute est obligatoire."];
            if (!port) errors.port = ['Le port est obligatoire.'];
            else if (!/^\d+$/.test(port) || +port < 1 || +port > 65535) errors.port = ['Le port doit être compris entre 1 et 65535.'];
            this.errors = errors;
            return Object.keys(errors).length === 0;
        },

        async save() {
            // Interrupteur sur « off » : l'enregistrement équivaut à une désactivation.
            if (!this.form.enabled) {
                if (!this.state.enabled) {
                    Toaster.warning("Aucun changement n'est détecté!");
                    return;
                }
                return this.disable(true);
            }
            if (!this._validate()) {
                Toaster.warning('Veuillez corriger les champs en erreur.');
                return;
            }
            this.loading.save = true;
            const result = await this._fetchJson('save', '/dashboard/realtime/websocket', {
                body: {
                    use_websocket: '1',
                    host: this.form.host.trim(),
                    port: String(this.form.port).trim(),
                    allowed_origins: this.form.allowed_origins.trim(),
                    public_url: this.form.public_url.trim(),
                },
            });
            this.loading.save = false;
            if (!result) return;
            if (result.success) {
                this.errors = {};
                this.hydrate(result.data);
                this.restartNeeded = true;
                Toaster.success(result.message);
            } else if (result.errors && !Array.isArray(result.errors)) {
                this.errors = result.errors;
            }
        },

        async disable(skipConfirm = false) {
            if (!skipConfirm) {
                const ok = await this.confirmToast('Désactiver le serveur WebSocket ? Les fonctions temps réel seront coupées.', 'Désactiver le temps réel');
                if (!ok) return;
            } else {
                const ok = await this.confirmToast('Désactiver le serveur WebSocket ?', 'Désactiver le temps réel');
                if (!ok) { this.form.enabled = true; return; }
            }
            this.loading.disable = true;
            const result = await this._fetchJson('disable', '/dashboard/realtime/websocket/disable', {});
            this.loading.disable = false;
            if (!result) return;
            if (result.success) {
                this.errors = {};
                this.hydrate(result.data);
                this.restartNeeded = true;
                Toaster.success(result.message);
            }
        },

        async regenerateSecret() {
            const ok = await this.confirmToast('Régénérer le secret ? Les tickets en cours seront invalidés.', 'Régénérer le secret');
            if (!ok) return;
            this.loading.secret = true;
            const result = await this._fetchJson('secret', '/dashboard/realtime/websocket/secret', {});
            this.loading.secret = false;
            if (!result) return;
            if (result.success) {
                this.hydrate(result.data);
                this.restartNeeded = true;
                Toaster.success(result.message);
            }
        },

        async confirmToast(message, title) {
            return await Toaster.confirm(message ?? 'Confirmation requise', { type: 'danger', title: title ?? 'Confirmation requise', confirmText: 'Confirmer', cancelText: 'Annuler', });
        },

        async _fetchJson(key, url, { method = 'POST', body = null, throttle = false } = {}) {
            if (this._abortControllers[key]) {
                this._abortControllers[key].abort();
            }
            if (throttle) {
                const now = Date.now();
                const elapsed = now - (this._lastRequestAt[key] || 0);
                if (elapsed < this._minInterval) {
                    await new Promise(resolve => setTimeout(resolve, this._minInterval - elapsed));
                }
            }
            const controller = new AbortController();
            this._abortControllers[key] = controller;
            this._lastRequestAt[key] = Date.now();
            const payload = { csrf_token: getCsrfToken(), ...(body || {}) };
            try {
                const response = await fetch(url, {
                    method, headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', },
                    signal: controller.signal, body: JSON.stringify(payload),
                });
                const result = await response.json();
                if (!result.success) {
                    if (result.error) Toaster.warning(result.error);
                    if (result.message && !result.errors) Toaster.warning(result.message);
                    if (result.sessionExpired) sessionExpired();
                }
                return result;
            } catch (error) {
                if (error.name === 'AbortError') return;
                Toaster.warning('Erreur de connexion. Veuillez réessayer.');
                return null;
            } finally {
                if (this._abortControllers[key] === controller) {
                    this._abortControllers[key] = null;
                }
            }
        },
    });
});