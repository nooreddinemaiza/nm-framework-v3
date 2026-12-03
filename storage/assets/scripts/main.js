
document.addEventListener('alpine:init', () => {
    Alpine.store('emailVerication', {
        isOpen: false,
        loading: false,

        // Données du formulaire
        formData: {
            email_verify_code: '',
            csrf_token: getCsrfToken()
        },
        // Erreurs de validation
        errors: {},
        open() {
            this.isOpen = true;
        },
        close() {
            this.isOpen = false;
        },
        // Réinitialiser le formulaire
        resetForm() {
            this.formData = {
                email_verify_code: '',
                csrf_token: getCsrfToken()
            };
            this.errors = {};
            this.loading = false;
        },
        // Validation du formulaire
        validateCodeForm() {
            this.errors = {};
            // Validation email_verify_code
            if (!this.formData.email_verify_code.trim()) {
                this.errors.email_verify_code = 'Le code de validation est obligatoire';
            } else if (this.formData.email_verify_code.trim().length < 6 || this.formData.email_verify_code.trim().length > 6) {
                this.errors.email_verify_code = 'Le code de validation doit contenir au moins 6 caractères';
            }
            return Object.keys(this.errors).length === 0;
        },
        // Soumission du formulaire de validation du code
        async validateCode() {
            if (!this.validateCodeForm()) {
                Toaster.warning(this.errors);
                return;
            }
            this.loading = true;
            try {
                const response = await fetch('/dashboard/account/email/verify/code', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify(this.formData)
                });

                const result = await response.json();

                if (result.success) {
                    Toaster.success(result.message);
                    this.close();
                } else {
                    if (result.errors) {
                        Toaster.warning(result.errors);
                    }

                    if (result.sessionExpired) {
                        sessionExpired();
                    }
                }
            } catch (error) {
                Toaster.warning('Erreur de connexion. Veuillez réessayer.');
            } finally {
                this.loading = false;
            }
        },
        async demandCode() {
            this.loading = true;
            try {
                const response = await fetch('/dashboard/account/email/demand/code', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        csrf_token: getCsrfToken()
                    })
                });

                const result = await response.json();

                if (result.success) {
                    Toaster.success(result.message);
                } else {
                    if (result.errors) {
                        Toaster.warning(result.errors);
                    }

                    if (result.sessionExpired) {
                        sessionExpired();
                    }
                }
            } catch (error) {
                Toaster.warning('Erreur de connexion. Veuillez réessayer.');
            } finally {
                this.loading = false;
            }
        }
    });
    Alpine.store('activities', {
        loading: false,
        list: [],
        currentPage: 1,
        itemsPerPage: 10,
        totalPages: 1,
        totalItems: 0,
        fromTab: true,
        filters: {
            search: '',
            dateFrom: '',
            dateTo: '',
            sortBy: 'created_at',
            sortDir: 'desc',
        },

        _searchDebounce: null,
        _abortController: null,
        _lastRequestAt: 0,
        _minInterval: 400,

        async open() {
            if (this.fromTab)
                await this.load(1);
            this.fromTab = false;
        },

        // Charger la liste des activités pour une page donnée
        async load(page = 1) {
            // 1. Annule toute requête en cours (on ne garde que la dernière demande)
            if (this._abortController) {
                this._abortController.abort();
            }

            // 2. Throttle : si on a envoyé une requête trop récemment, on attend
            const now = Date.now();
            const elapsed = now - this._lastRequestAt;
            if (elapsed < this._minInterval) {
                await new Promise(resolve => setTimeout(resolve, this._minInterval - elapsed));
            }

            this._abortController = new AbortController();
            this._lastRequestAt = Date.now();
            this.loading = true;

            try {
                const response = await fetch('/dashboard/account/activities/list', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    signal: this._abortController.signal,
                    body: JSON.stringify({
                        csrf_token: getCsrfToken(),
                        page: page,
                        per_page: this.itemsPerPage,
                        search: this.filters.search,
                        date_from: this.filters.dateFrom,
                        date_to: this.filters.dateTo,
                        sort_by: this.filters.sortBy,
                        sort_dir: this.filters.sortDir,
                    })
                });

                const result = await response.json();

                if (result.success) {
                    this.list = result.data;
                    this.currentPage = result.meta.current_page;
                    this.itemsPerPage = result.meta.per_page;
                    this.totalPages = result.meta.last_page;
                    this.totalItems = result.meta.total;
                } else {
                    if (result.errors) {
                        Toaster.warning(result.errors);
                    }
                    if (result.sessionExpired) {
                        sessionExpired();
                    }
                }
            } catch (error) {
                // Une requête annulée (AbortError) n'est pas une vraie erreur : on l'ignore silencieusement
                if (error.name !== 'AbortError') {
                    Toaster.warning('Erreur de connexion. Veuillez réessayer.');
                }
            } finally {
                this.loading = false;
            }
        },
        async removeAll() {
            const ok = await this.confirmToast('Supprimer définitivement toutes les activitées ?');
            if (!ok) return;
            this.loading = true;
            try {
                const response = await fetch('/dashboard/account/activities/remove-all', {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        csrf_token: getCsrfToken(),
                    })
                });

                const result = await response.json();

                if (result.success) {
                    Toaster.success && Toaster.success(result.message || 'Opération effectuée.');
                    this.selected = [];
                    await this.load(1);
                } else {
                    if (result.errors) {
                        Toaster.warning(result.errors);
                    }
                    if (result.sessionExpired) {
                        sessionExpired();
                    }
                }
            } catch (error) {
                Toaster.warning('Erreur de connexion. Veuillez réessayer.');
            } finally {
                this.loading = false;
            }
        },
        getBrowserInfo(userAgent) {
            if (!userAgent) return { name: 'Inconnu', icon: '💻' };
            const ua = userAgent.toLowerCase();

            // L'ordre compte : Edge et Opera contiennent aussi "chrome" dans leur UA
            if (ua.includes('edg/')) return { name: 'Edge', icon: '🌊' };
            if (ua.includes('opr/') || ua.includes('opera')) return { name: 'Opera', icon: '🎭' };
            if (ua.includes('firefox')) return { name: 'Firefox', icon: '🦊' };
            if (ua.includes('chrome') || ua.includes('crios')) return { name: 'Chrome', icon: '🌐' };
            if (ua.includes('safari')) return { name: 'Safari', icon: '🧭' };

            return { name: 'Inconnu', icon: '💻' };
        },
        async confirmToast(message, title) {
            const ok = await Toaster.confirm(message ?? 'Confirmation requise', {
                type: 'danger',
                title: title ?? 'Confirmation requise',
                confirmText: 'Confirmer',
                cancelText: 'Annuler',
            });
            return ok;
        },
        // Navigation pagination (recharge depuis le serveur)
        async goToPage(page) {
            if (page >= 1 && page <= this.totalPages && page !== this.currentPage) {
                await this.load(page);
            }
        },

        // Recherche avec debounce (évite une requête à chaque frappe)
        onSearchInput() {
            clearTimeout(this._searchDebounce);
            this._searchDebounce = setTimeout(() => {
                this.load(1);
            }, 350);
        },

        // Appliquer le filtre de dates
        async applyDateFilter() {
            await this.load(1);
        },

        // Réinitialiser tous les filtres
        async resetFilters() {
            this.filters.search = '';
            this.filters.dateFrom = '';
            this.filters.dateTo = '';
            this.filters.sortBy = 'created_at';
            this.filters.sortDir = 'desc';
            await this.load(1);
        },

        // Changer le tri (clic sur un en-tête de colonne par ex.)
        async setSort(field) {
            if (this.filters.sortBy === field) {
                this.filters.sortDir = this.filters.sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                this.filters.sortBy = field;
                this.filters.sortDir = 'asc';
            }
            await this.load(1);
        },

        // Changer le nombre de lignes par page
        async setPerPage(value) {
            this.itemsPerPage = parseInt(value, 10) || 10;
            await this.load(1);
        },
        // Formater la date
        formatDate(dateString) {
            return new Date(dateString).toLocaleDateString('fr-FR', {
                year: 'numeric',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        },
    });
    Alpine.store('sessions', {
        loading: false,
        list: [],
        fromTab: true,
        selected: [],      // ids sélectionnés (jamais la session courante)
        viewing: null,     // session actuellement affichée dans la modale "Voir"
        _searchDebounce: null,
        _abortController: null,
        _lastRequestAt: 0,
        _minInterval: 400,

        async open() {
            await this.load(1);
        },

        // Charger la liste des activités pour une page donnée
        async load(page = 1) {
            // 1. Annule toute requête en cours (on ne garde que la dernière demande)
            if (this._abortController) {
                this._abortController.abort();
            }

            // 2. Throttle : si on a envoyé une requête trop récemment, on attend
            const now = Date.now();
            const elapsed = now - this._lastRequestAt;
            if (elapsed < this._minInterval) {
                await new Promise(resolve => setTimeout(resolve, this._minInterval - elapsed));
            }

            this._abortController = new AbortController();
            this._lastRequestAt = Date.now();
            this.loading = true;

            try {
                const response = await fetch('/dashboard/account/securite/devices', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    signal: this._abortController.signal,
                    body: JSON.stringify({
                        csrf_token: getCsrfToken(),
                    })
                });

                const result = await response.json();

                if (result.success) {
                    this.list = result.data;
                    // On nettoie la sélection des ids qui n'existent plus / plus visibles
                    const validIds = new Set(this.list.map(s => s.id));
                    this.selected = this.selected.filter(id => validIds.has(id));
                } else {
                    if (result.errors) {
                        Toaster.warning(result.errors);
                    }
                    if (result.sessionExpired) {
                        sessionExpired();
                    }
                }
            } catch (error) {
                // Une requête annulée (AbortError) n'est pas une vraie erreur : on l'ignore silencieusement
                if (error.name !== 'AbortError') {
                    Toaster.warning('Erreur de connexion. Veuillez réessayer.');
                }
            } finally {
                this.loading = false;
            }
        },

        // Navigation pagination (recharge depuis le serveur)
        async goToPage(page) {
            if (page >= 1 && page <= this.totalPages && page !== this.currentPage) {
                await this.load(page);
            }
        },

        // Recherche avec debounce (évite une requête à chaque frappe)
        onSearchInput() {
            clearTimeout(this._searchDebounce);
            this._searchDebounce = setTimeout(() => {
                this.load(1);
            }, 350);
        },

        // Appliquer le filtre de dates
        async applyDateFilter() {
            await this.load(1);
        },

        // Réinitialiser tous les filtres
        async resetFilters() {
            this.filters.search = '';
            this.filters.dateFrom = '';
            this.filters.dateTo = '';
            this.filters.sortBy = 'created_at';
            this.filters.sortDir = 'desc';
            await this.load(1);
        },

        // Changer le tri (clic sur un en-tête de colonne par ex.)
        async setSort(field) {
            if (this.filters.sortBy === field) {
                this.filters.sortDir = this.filters.sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                this.filters.sortBy = field;
                this.filters.sortDir = 'asc';
            }
            await this.load(1);
        },

        // Changer le nombre de lignes par page
        async setPerPage(value) {
            this.itemsPerPage = parseInt(value, 10) || 10;
            await this.load(1);
        },

        // Formater la date
        formatDate(dateString) {
            return new Date(dateString).toLocaleDateString('fr-FR', {
                year: 'numeric',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        },

        // Détecter le navigateur à partir du user agent, avec une icône minimale
        getBrowserInfo(userAgent) {
            if (!userAgent) return { name: 'Inconnu', icon: '💻' };
            const ua = userAgent.toLowerCase();

            // L'ordre compte : Edge et Opera contiennent aussi "chrome" dans leur UA
            if (ua.includes('edg/')) return { name: 'Edge', icon: '🌊' };
            if (ua.includes('opr/') || ua.includes('opera')) return { name: 'Opera', icon: '🎭' };
            if (ua.includes('firefox')) return { name: 'Firefox', icon: '🦊' };
            if (ua.includes('chrome') || ua.includes('crios')) return { name: 'Chrome', icon: '🌐' };
            if (ua.includes('safari')) return { name: 'Safari', icon: '🧭' };

            return { name: 'Inconnu', icon: '💻' };
        },

        // --- Sélection ---

        // Liste des sessions sélectionnables (on exclut toujours la session courante)
        get selectableList() {
            return this.list.filter(s => !s.current);
        },

        get isAllSelected() {
            const selectable = this.selectableList;
            return selectable.length > 0 && selectable.every(s => this.selected.includes(s.id));
        },

        toggleSelect(id) {
            const session = this.list.find(s => s.id === id);
            if (!session || session.current) return;

            if (this.selected.includes(id)) {
                this.selected = this.selected.filter(sid => sid !== id);
            } else {
                this.selected.push(id);
            }
        },

        toggleSelectAll() {
            if (this.isAllSelected) {
                this.selected = [];
            } else {
                this.selected = this.selectableList.map(s => s.id);
            }
        },

        // --- Voir ---

        viewSession(session) {
            this.viewing = session;
        },

        // --- Actions unitaires ---

        async disconnectOne(id) {
            const session = this.list.find(s => s.id === id);
            if (!session || session.current) return;
            const ok = await this.confirmToast('Déconnecter cette session ?');
            if (!ok) return;
            await this._post('/dashboard/account/securite/devices/disconnect', { id });
        },
        async remove(id) {
            await this._post('/dashboard/account/securite/devices/remove', { id });
        },
        async removeOne(id) {
            const session = this.list.find(s => s.id === id);
            if (!session || session.current) return;
            const ok = await this.confirmToast('Supprimer définitivement cette session ?');
            if (!ok) return;

            await this._post('/dashboard/account/securite/devices/remove', { id });
        },

        // --- Actions sur la sélection ---

        async disconnectSelection() {
            if (this.selected.length === 0) return;
            const ok = await this.confirmToast(`Déconnecter ${this.selected.length} session(s) ?`);
            if (!ok) return;

            await this._post('/dashboard/account/securite/devices/disconnect-selection', { ids: [...this.selected] });
        },

        async removeSelection() {
            if (this.selected.length === 0) return;
            const ok = await this.confirmToast(`Supprimer définitivement ${this.selected.length} session(s) ?`);
            if (!ok) return;

            await this._post('/dashboard/account/securite/devices/remove-selection', { ids: [...this.selected] });
        },

        // --- Actions globales (toutes les sessions sauf la session actuelle) ---

        async disconnectAll() {
            const ids = this.selectableList.map(s => s.id);
            if (ids.length === 0) return;
            const ok = await this.confirmToast('Déconnecter toutes les autres sessions ?');
            if (!ok) return;
            await this._post('/dashboard/account/securite/devices/disconnect-others');
        },

        async removeAll() {
            const ids = this.selectableList.map(s => s.id);
            if (ids.length === 0) return;
            const ok = await this.confirmToast('Supprimer définitivement toutes les autres sessions ?');
            if (!ok) return;
            await this._post('/dashboard/account/securite/devices/remove-selection', { ids });
        },

        // --- Helper interne pour les appels POST d'action ---

        async _post(url, payload) {
            this.loading = true;
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        ...payload,
                        csrf_token: getCsrfToken(),
                    })
                });

                const result = await response.json();

                if (result.success) {
                    Toaster.success && Toaster.success(result.message || 'Opération effectuée.');
                    this.selected = [];
                    await this.load(1);
                } else {
                    if (result.errors) {
                        Toaster.warning(result.errors);
                    }
                    if (result.sessionExpired) {
                        sessionExpired();
                    }
                }
            } catch (error) {
                Toaster.warning('Erreur de connexion. Veuillez réessayer.');
            } finally {
                this.loading = false;
            }
        },
        async confirmToast(message, title) {
            const ok = await Toaster.confirm(message ?? 'Confirmation requise', {
                type: 'danger',
                title: title ?? 'Confirmation requise',
                confirmText: 'Confirmer',
                cancelText: 'Annuler',
            });
            return ok;
        }
    });
});
