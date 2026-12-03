document.addEventListener('alpine:init', () => {
    // Mapping des clés internes → méthodes HTTP attendues par le backend.
    // (l'ancien code forçait tout en POST sauf remove/remove-selected en DELETE)
    const _methodByKey = {
        'new': 'POST',
        'edit': 'POST',
        'remove': 'DELETE',
        'remove-selected': 'DELETE',
        'enabled': 'POST',   // toggle-status
        'list': 'POST',
        'channels': 'GET',
    };

    Alpine.store('realtimeOrgRules', {
        _abortControllers: {},
        _lastRequestAt: {},
        _minInterval: 400,
        loading: false,
        list: [],
        selectedOrgs: [],
        _defaultFilters: { search: '', dateFrom: '', dateTo: '', sortBy: 'id', sortDir: 'desc', status: '' },
        filters: { search: '', dateFrom: '', dateTo: '', sortBy: 'id', sortDir: 'desc', status: '' },
        viewing: null,
        currentPage: 1,
        itemsPerPage: 4,
        totalPages: 1,
        totalItems: 0,
        stopLoading: false,
        channels: [],
        async _request(key, path, { method, body = null, throttle = false, params } = {}) {
            // 1) Annulation de la requête précédente de même clé
            if (this._abortControllers[key]) {
                this._abortControllers[key].abort();
            }

            // 2) Throttle applicatif (le client n'en fait pas)
            if (throttle) {
                const elapsed = Date.now() - (this._lastRequestAt[key] || 0);
                if (elapsed < this._minInterval) {
                    await new Promise(r => setTimeout(r, this._minInterval - elapsed));
                }
            }

            const controller = new AbortController();
            this._abortControllers[key] = controller;
            this._lastRequestAt[key] = Date.now();

            const fullPath = `/dashboard/realtime/channels/${path}`;

            try {
                let result;
                if (method === 'GET') {
                    result = await api.get(fullPath, { signal: controller.signal, params });
                } else if (method === 'DELETE') {
                    // DELETE avec corps : le client api-client accepte body sur DELETE
                    result = await api.delete(fullPath, { signal: controller.signal, body });
                } else {
                    result = await api.post(fullPath, body ?? {}, { signal: controller.signal });
                }

                // Contrat applicatif : success === false sur un 200
                if (!result?.success) {
                    if (result?.errors) Toaster.warning(result.errors);
                    if (result?.error) Toaster.warning(result.error);
                }
                return result;

            } catch (error) {
                if (error.code === 'ABORTED') return null;
                if (error.code === 'SESSION_EXPIRED') {
                    // window.sessionExpired() a déjà été appelée par le client (dédup 2 s)
                    this.stopLoading = true;
                    return null;
                }
                if (!error.notified) {
                    // error.data contient le corps JSON de la réponse d'erreur
                    if (error.data?.errors) Toaster.warning(error.data.errors);
                    else if (error.data?.error) Toaster.warning(error.data.error);
                    else Toaster.warning('Erreur de connexion. Veuillez réessayer.');
                }
                return null;

            } finally {
                if (this._abortControllers[key] === controller) {
                    this._abortControllers[key] = null;
                }
            }
        },
        async getChannels() {
            try {
                const result = await this._request('channels', 'slugs', {
                    method: 'GET',
                    throttle: true,
                });
                if (!result) return;

                if (!result.success) {
                    Toaster.warning(result.errors || 'Impossible de charger les canaux.');
                    return;
                }
                this.channels = result.data;

            } catch (error) {
                // _request gère déjà les ApiError ; on ne devrait pas arriver ici
                if (!error.notified) Toaster.warning(error.message);
            }
        },
        view(org) {
            this.viewing = org;
        },
        async _ruleFields(org) {
            return [
                {
                    type: 'row',
                    fields: [
                        { name: 'name', value: org?.name ?? '', label: 'Titre', type: 'text', placeholder: 'Régl...', required: true, errorText: 'Le titre est obligatoire.' },
                    ],
                },
                {
                    type: 'row',
                    fields: [{
                        name: 'channel', value: org?.channel, label: 'Canal', type: 'select', required: true, errorText: 'Veuillez choisir un canal.',
                        options: this.channels,
                    },
                    { name: 'motif', value: org?.motif ?? '', label: 'Motif', type: 'text', placeholder: '{user} | * | **', required: true, errorText: 'Le motif est obligatoire.' },

                    ],
                },
                {
                    type: 'row',
                    fields: [{
                        name: 'action', value: org?.action ?? 'subscribe', label: 'Action', type: 'select', required: true, errorText: 'Veuillez choisir une action.',
                        options: [
                            { value: 'subscribe', label: 'Souscription' },
                            { value: 'publish', label: 'Publication' },
                        ],
                    }, {
                        name: 'effect', value: org?.effect == 'allow' ? 'allow' : 'deny', label: 'Effet', type: 'select', required: true, errorText: 'Veuillez choisir un effet.',
                        options: [
                            { value: 'allow', label: 'Autoriser' },
                            { value: 'deny', label: 'Refuser' },
                        ],
                    },
                    {
                        name: 'subject_type', value: org?.subject_type ?? 'any', label: 'Type de sujet', type: 'select', required: true, errorText: 'Veuillez choisir un type de sujet .',
                        options: [
                            { value: 'any', label: 'Tout utilisateur' },
                            { value: 'user', label: 'Utilisateur' },
                            { value: 'group', label: 'Groupe' },
                            { value: 'role', label: 'Rôle' },
                            { value: 'param_user', label: 'Paramètre utilisateur' },
                            { value: 'resolver', label: 'Résolveur' },
                        ],
                    },
                    ],
                },
                {
                    type: 'row',
                    fields: [{ name: 'subject_value', value: org?.subject_value ?? '', label: 'Valeur du sujet', type: 'text', placeholder: 'slug du rôle, ID utilisateur ou nom du résolveur' },
                    { name: 'subject_param', value: org?.subject_param ?? '', label: ' Paramètre du motif', type: 'text', placeholder: 'user_id' },

                    ],
                },
                {
                    type: 'row',
                    fields: [{ name: 'auto_subscribe', value: org?.auto_subscribe ?? '', label: 'Souscrire automatiquement?', type: 'checkbox', },
                    { name: 'enabled', value: org?.enabled ?? '', label: 'Règle activée?', type: 'checkbox', },

                    ],
                },
            ];
        },
        async new() {
            await this.getChannels();
            await Form.new({
                fields: await this._ruleFields(),
                title: 'Nouvelle instance', type: 'add',
                confirmText: 'Créer', cancelText: 'Fermer', persistent: true,
                onSubmit: async (rule, { close, setErrors }) => {
                    if (['user', 'role', 'resolver'].includes(rule.subject_type) && rule.subject_value.trim().length <= 0) {
                        setErrors({ subject_value: 'Veuillez saisir une valeur du sujet correspondante au type' })
                        Toaster.warning('Veuillez saisir une valeur du sujet correspondante au type');
                        return false;
                    }
                    if (!rule.name?.trim()) {
                        Toaster.warning('Veuillez remplire les champs obligatoire!');
                        return false;
                    }
                    const subjectTypes = ['any', 'user', 'group', 'role', 'param_user', 'resolver'];
                    if (!subjectTypes.includes(rule.subject_type)) {
                        Toaster.warning('Le type de sujet doit être l\'une des valeurs données');
                        return false;
                    }
                    const effects = ['allow', 'deny'];
                    if (!effects.includes(rule.effect)) {
                        Toaster.warning('Le type de sujet doit être l\'une des valeurs données');
                        return false;
                    }
                    if (!this.channels.some(item => item.value === rule.channel)) {
                        Toaster.warning('Le canal doit être l\'une des valeurs données');
                        return false;
                    }

                    const payload = { ...rule };
                    const result = await this._request('new', 'rules/new', {
                        method: 'POST',
                        body: payload,
                    });
                    if (!result) return;

                    if (result.success) {
                        Toaster.success(result.message);
                        await this.query();
                        close();
                    } else if (result.errors) {
                        setErrors(result.errors);
                    }
                },
            });
        },
        async edit(base) {
            await this.getChannels();
            await Form.edit({
                fields: await this._ruleFields(base),
                title: `Modifier - ${base.name.toUpperCase()}`,
                confirmText: 'Enregistrer', cancelText: 'Fermer', persistent: true,
                onSubmit: async (rule, { close, setErrors }) => {
                    const payload = {};

                    if (!rule.name?.trim()) {
                        Toaster.warning('Veuillez remplire les champs obligatoire!');
                        return false;
                    }
                    const subjectTypes = ['any', 'user', 'group', 'role', 'param_user', 'resolver'];
                    if (!subjectTypes.includes(rule.subject_type)) {
                        Toaster.warning('Le type de sujet doit être l\'une des valeurs données');
                        return false;
                    }
                    const effects = ['allow', 'deny'];
                    if (!effects.includes(rule.effect)) {
                        Toaster.warning('Le type de sujet doit être l\'une des valeurs données');
                        return false;
                    }
                    if (!this.channels.some(item => item.value === rule.channel)) {
                        Toaster.warning('Le canal doit être l\'une des valeurs données');
                        return false;
                    }
                    if (rule.name.trim() !== base.name) payload.name = rule.name;
                    if (rule.channel !== base.channel) payload.channel = rule.channel;
                    if (rule.motif.trim() !== base.motif) payload.motif = rule.motif;
                    if (rule.action !== base.action) payload.action = rule.action;
                    if (rule.effect !== base.effect) payload.effect = rule.effect;
                    if (rule.subject_type !== base.subject_type) payload.subject_type = rule.subject_type;
                    if (rule.subject_value.trim() !== base.subject_value) payload.subject_value = rule.subject_value;
                    if (rule.subject_param.trim() !== base.subject_param) payload.subject_param = rule.subject_param;
                    if (rule.auto_subscribe !== base.auto_subscribe) payload.auto_subscribe = rule.auto_subscribe;
                    if (rule.enabled !== base.enabled) payload.enabled = rule.enabled;

                    if (Object.keys(payload).length === 0) {
                        Toaster.warning("Aucun changement n'est détecté!");
                        return;
                    }
                    payload.id = base.id;
                    const result = await this._request('edit', 'rules/edit', {
                        method: 'POST',
                        body: payload,
                    });
                    if (!result) return;

                    if (result.success) {
                        Toaster.success(result.message);
                        const index = this.list.findIndex(u => u.id === base.id);
                        if (index !== -1) {
                            const updated = { ...this.list[index], ...payload };
                            this.list[index] = updated;
                        } close();
                    } else if (result.errors) {
                        setErrors(result.errors);
                    }
                },
            });
        },
        async removeOne(org) {
            const ok = await this.confirmToast("Supprimer définitivement '" + org.name + "'?");
            if (!ok) return;
            this.loading = true;
            const id = org.id;
            let endpoint = `rules/remove`;
            const result = await this._request('remove', 'rules/remove', {
                method: 'DELETE',
                body: { id },
            });
            this.loading = false;
            if (!result) return;
            if (result.success) {
                Toaster.success && Toaster.success(result.message || 'Opération effectuée.');
                this.list = this.list.filter(u => u.id !== id);
            }
        },
        async confirmToast(message, title) {
            return await Toaster.confirm(message ?? 'Confirmation requise', { type: 'danger', title: title ?? 'Confirmation requise', confirmText: 'Confirmer', cancelText: 'Annuler', });
        },
        async removeSelected(ids) {
            if (ids.length === 0) return;
            let deleteTitle = `${ids.length} organisations sélectionnées`;
            const ok = await this.confirmToast("Supprimer définitivement '" + deleteTitle + "'?");
            if (!ok) return;
            this.loading = true;
            let endpoint = `rules/remove-selection`;
            const result = await this._request('remove-selected', 'rules/remove-selection', {
                method: 'DELETE',
                body: { ids },
            });
            this.loading = false;
            if (!result) return;
            if (result.success) {
                Toaster.success && Toaster.success(result.message || 'Opération effectuée.');
                this.list = this.list.filter(u => !ids.includes(u.id));
            }
        },
        async toggleStatus(org) {
            const result = await this._request('enabled', 'rules/toggle-status', {
                method: 'POST',
                throttle: true,
                body: { id: org.id },
            });

            if (result && result.success) {
                const index = this.list.findIndex(u => u.id === org.id);
                Toaster.success(result.message);
                if (index !== -1) {
                    const updated = { ...this.list[index], ...org, enabled: result.newStatus ?? this.list[index].enabled };
                    this.list[index] = updated;
                }
            }
        }, async query(ctx) {
            this.loading = true;
            try {
                const result = await this._request('list', 'rules/list', {
                    method: 'POST',
                    throttle: true,
                    body: {
                        search: this.filters.search,
                        sort_by: ctx?.sort?.key ?? this.filters.sortBy,
                        sort_dir: ctx?.sort?.dir ?? this.filters.sortDir,
                        page: ctx?.page ?? this.currentPage,
                        per_page: ctx?.pageSize ?? this.itemsPerPage,
                        date_from: this.filters.dateFrom,
                        date_to: this.filters.dateTo,
                        status: this.filters.status,
                    },
                });
                if (!result) return;

                if (!result.success) {
                    if (result.errors) Toaster.warning(result.errors);
                    return;
                }

                this.list = result.data ?? [];
                this.currentPage = result.meta.current_page;
                this.itemsPerPage = result.meta.per_page;
                this.totalPages = result.meta.last_page;
                this.totalItems = result.meta.total;

            } finally {
                this.loading = false;
            }
        },
        refilter() {
            const table = Alpine.store('tables').get('org-rules-table');
            if (!table) return;
            table.page = 1;
            return table.reload();
        },
        applyDateFilter() { return this.refilter(); },
        sortByStatus(status) { this.filters.status = status; return this.refilter(); },

    });
});
