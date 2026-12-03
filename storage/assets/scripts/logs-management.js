document.addEventListener('alpine:init', () => {
    Alpine.store('logManagement', {
        files: [],
        selectedKey: '',
        entries: [],
        stats: null,
        loading: false,
        submitting: false,
        autoRefresh: false,
        confirmOpen: false,
        confirmAction: '',
        confirmTitle: '',
        confirmText: '',
        csrfToken: '',
        currentPage: 1,
        totalPages: 1,
        totalItems: 0,
        itemsPerPage: 50,
        filters: { level: '', q: '', date_from: '', date_to: '' },
        _timer: null,
        _request: null,

        levels: ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'],

        initialize(element) {
            this.files = JSON.parse(element.dataset.files || '[]');
            this.csrfToken = element.dataset.csrf || '';
            const first = this.files.find((f) => f.type === 'log') || this.files[0];
            if (first) {
                this.selectedKey = first.key;
                this.refreshAll();
            }
        },

        // ----- Fichier courant -----
        get current() {
            return this.files.find((f) => f.key === this.selectedKey) || null;
        },
        isArchive() {
            return this.current?.type === 'archive';
        },
        async selectFile(key) {
            this.selectedKey = key;
            this.filters = { level: '', q: '', date_from: '', date_to: '' };
            if (this.isArchive()) {
                this.autoRefresh = false;
                this.stopAutoRefresh();
            }
            await this.refreshAll();
        },
        async refreshAll() {
            await Promise.all([this.load(1), this.loadStats()]);
        },

        // ----- Auto-rafraîchissement (équivalent d'un « tail -f ») -----
        toggleAutoRefresh() {
            this.stopAutoRefresh();
            if (this.autoRefresh) {
                this._timer = setInterval(() => {
                    if (!this.loading && this.currentPage === 1 && !document.hidden) this.load(1, true);
                }, 5000);
            }
        },
        stopAutoRefresh() {
            if (this._timer) clearInterval(this._timer);
            this._timer = null;
        },

        // ----- Style -----
        levelClass(level) {
            return {
                emergency: 'bg-red-700 text-white',
                alert: 'bg-red-600 text-white',
                critical: 'bg-red-100 text-red-800',
                error: 'bg-red-100 text-red-700',
                warning: 'bg-amber-100 text-amber-800',
                notice: 'bg-sky-100 text-sky-800',
                info: 'bg-blue-100 text-blue-800',
                debug: 'bg-slate-100 text-slate-700',
            }[level] || 'bg-slate-100 text-slate-500';
        },
        levelLabel(level) {
            return level ? level.toUpperCase() : '·';
        },
        levelCards() {
            const counts = this.stats?.levels || {};
            return [{ key: '', label: 'Total', value: this.stats?.total ?? '—' }]
                .concat(this.levels.map((l) => ({ key: l, label: l, value: counts[l] ?? 0 })));
        },

        // ----- Chargement -----
        queryParams(page) {
            const c = this.current;
            const params = new URLSearchParams({
                type: c.type,
                name: c.name,
                page: String(page),
                perPage: String(this.itemsPerPage),
            });
            Object.entries(this.filters).forEach(([k, v]) => {
                if (v !== '' && v !== null && v !== undefined) params.set(k, String(v));
            });
            return params;
        },
        requestHeaders() {
            return {
                'Accept': 'application/json',
                'X-CSRF-Token': this.csrfToken,
            };
        },
        async load(page = this.currentPage, silent = false) {
            if (!this.current) return;
            if (this._request) this._request.abort();
            const controller = new AbortController();
            this._request = controller;
            const selectedKey = this.selectedKey;
            if (!silent) this.loading = true;
            try {
                const response = await fetch(`/dashboard/settings/logs/entries?${this.queryParams(page).toString()}`, {
                    headers: this.requestHeaders(),
                    signal: controller.signal,
                });
                const result = await response.json();
                if (this._request !== controller || this.selectedKey !== selectedKey) return;
                if (!response.ok || !result.success) {
                    if (result.sessionExpired) sessionExpired();
                    this.stopAutoRefresh();
                    this.autoRefresh = false;
                    this.showError(result.error || 'Impossible de charger les logs.');
                    return;
                }
                this.entries = result.data || [];
                this.currentPage = Number(result.meta.current_page || 1);
                this.totalPages = Number(result.meta.last_page || 1);
                this.totalItems = Number(result.meta.total || 0);
                this.itemsPerPage = Number(result.meta.per_page || this.itemsPerPage);
            } catch (error) {
                if (error.name === 'AbortError' || error.code === 'ABORTED') return;
                this.showError(error.message || 'Erreur de connexion.');
            } finally {
                if (this._request === controller) {
                    this._request = null;
                    this.loading = false;
                }
            }
        },
        async loadStats() {
            if (!this.current) return;
            this.stats = null;
            const c = this.current;
            const selectedKey = this.selectedKey;
            try {
                const params = new URLSearchParams({ type: c.type, name: c.name });
                const response = await fetch(`/dashboard/settings/logs/stats?${params.toString()}`, {
                    headers: this.requestHeaders(),
                });
                const result = await response.json();
                if (this.selectedKey !== selectedKey) return;
                if (!response.ok || !result.success) {
                    if (result.sessionExpired) sessionExpired();
                    this.showError(result.error || 'Impossible de charger les statistiques des logs.');
                    return;
                }
                this.stats = result.data;
            } catch (error) {
                if (this.selectedKey === selectedKey) {
                    this.showError(error.message || 'Impossible de charger les statistiques des logs.');
                }
            }
        },
        async reloadFiles() {
            try {
                const response = await fetch('/dashboard/settings/logs/files', { headers: this.requestHeaders() });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    if (result.sessionExpired) sessionExpired();
                    this.showError(result.error || 'Impossible de recharger la liste des logs.');
                    return false;
                }
                this.files = result.data || [];
                if (!this.current) {
                    this.selectedKey = (this.files.find((f) => f.type === 'log') || this.files[0])?.key || '';
                }
                if (!this.current || this.isArchive()) {
                    this.autoRefresh = false;
                    this.stopAutoRefresh();
                }
                return true;
            } catch (error) {
                this.showError(error.message || 'Impossible de recharger la liste des logs.');
                return false;
            }
        },

        // ----- Filtres / pagination -----
        async applyFilters() { return this.load(1); },
        async setLevel(level) { this.filters.level = level; return this.load(1); },
        async resetFilters() {
            this.filters = { level: '', q: '', date_from: '', date_to: '' };
            return this.refreshAll();
        },
        async setPerPage(value) {
            this.itemsPerPage = Number(value) || 50;
            return this.load(1);
        },
        async goToPage(page) {
            if (page >= 1 && page <= this.totalPages && page !== this.currentPage) return this.load(page);
        },

        // ----- Actions destructrices -----
        ask(action) {
            const name = this.current?.name || '';
            const texts = {
                rotate: ['Archiver ce log ?', `« ${name} » sera déplacé dans les archives et un nouveau fichier sera créé au prochain log.`],
                clear: ['Vider ce log ?', `Tout le contenu de « ${name} » sera supprimé définitivement.`],
                delete: ['Supprimer cette archive ?', `« ${name} » sera supprimée définitivement.`],
            };
            if (!texts[action]) return;
            [this.confirmTitle, this.confirmText] = texts[action];
            this.confirmAction = action;
            this.confirmOpen = true;
        },
        async confirm() {
            if (this.submitting || !this.current || !this.confirmAction) return;
            this.submitting = true;
            try {
                const result = await api.post(`/dashboard/settings/logs/${this.confirmAction}`, { name: this.current.name });
                if (!result.success) {
                    this.showError(result.error || 'Action impossible.');
                    return;
                }
                this.confirmOpen = false;
                this.confirmAction = '';
                Toaster.success(result.message || 'Terminé.');
                if (!await this.reloadFiles()) return;
                await this.refreshAll();
            } catch (error) {
                if (error.code === 'SESSION_EXPIRED') return;
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },

        showError(errorsOrError) {
            Toaster.warning(Toaster.format(errorsOrError?.data ?? errorsOrError) || 'Une erreur est survenue.');
        },
    });
});