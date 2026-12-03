document.addEventListener('alpine:init', () => {
    Alpine.store('realtimeOrganisations', {
        _searchDebounce: null,
        _abortControllers: {},
        _lastRequestAt: {},
        _minInterval: 400,
        loading: false,
        list: [],
        _defaultFilters: { search: '', dateFrom: '', dateTo: '', sortBy: 'id', sortDir: 'desc', status: '' },
        filters: { search: '', dateFrom: '', dateTo: '', sortBy: 'id', sortDir: 'desc', status: '' },
        viewing: null,
        currentPage: 1,
        itemsPerPage: 4,
        totalPages: 1,
        totalItems: 0,
        view(org) {
            this.viewing = org;
        },
        _organizationFields(org) {
            return [
                { name: 'name', value: org?.name ?? '', label: 'Titre', type: 'text', placeholder: 'Conversations...', required: true, errorText: 'Le titre est obligatoire.' },
                { name: 'slug', value: org?.slug ?? '', label: 'Slug', type: 'slug', from: 'name', placeholder: 'conversations', required: true, errorText: 'Le slug est obligatoire.' },
                { name: 'description', value: org?.description ?? '', label: 'Description', type: 'textarea', placeholder: 'Cette channel est faite pour les conversations...', errorText: 'Le description est obligatoire.' },
                {
                    name: 'status', value: org?.status ? 'active' : 'inactive', label: 'Le status', type: 'select', required: true, errorText: 'Veuillez choisir un status.',
                    options: [
                        { value: 'active', label: 'joignable' },
                        { value: 'inactive', label: 'Fermée' },
                    ],
                },
            ];
        },
        async new() {
            const allowedStatus = ['active', 'inactive',];
            let endpoint = '/dashboard/realtime/channels/new';
            await Form.new({
                fields: this._organizationFields(),
                title: 'Nouveau canal', type: 'add',
                confirmText: 'Ajouter', cancelText: 'Fermer', persistent: true,
                onSubmit: async (channel, { close, setErrors }) => {
                    if (!channel.name?.trim() || !channel.slug?.trim()) {
                        Toaster.warning('Veuillez remplire les champs obligatoire!');
                        return false;
                    }
                    if (!allowedStatus.includes(channel.status)) {
                        Toaster.warning('Le status doit être l\'une des valeurs données');
                        return false;
                    }
                    const payload = { ...channel };
                    const result = await this._fetchJson('new', endpoint, { body: payload });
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
        async edit(org) {
            const allowedStatus = ['active', 'inactive',];
            let endpoint = '/dashboard/realtime/channels/edit';

            await Form.edit({
                fields: this._organizationFields(org),
                title: `Modifier - ${org.name.toUpperCase()}`,
                confirmText: 'Enregistrer', cancelText: 'Fermer', persistent: true,
                onSubmit: async (channel, { close, setErrors }) => {
                    const payload = {};

                    if (!channel.name?.trim() || !channel.slug?.trim()) {
                        Toaster.warning('Veuillez remplire les champs obligatoire!');
                        return false;
                    }
                    if (!allowedStatus.includes(channel.status)) {
                        Toaster.warning('Le status doit être l\'une des valeurs données');
                        return false;
                    }
                    if (channel.name.trim() !== org.name) payload.name = channel.name;
                    if (channel.slug.trim() !== org.slug) payload.slug = channel.slug;
                    if (channel.description.trim() !== org.description) payload.description = channel.description;
                    if (channel.status !== org.status) payload.status = channel.status;

                    if (Object.keys(payload).length === 0) {
                        Toaster.warning("Aucun changement n'est détecté!");
                        return;
                    }
                    payload.id = org.id;
                    const result = await this._fetchJson('edit', endpoint, { body: payload });
                    if (!result) return;

                    if (result.success) {
                        Toaster.success(result.message);

                        const index = this.list.findIndex(u => u.id === org.id);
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
            const result = await this._fetchJson('remove', '/dashboard/realtime/channels/remove', {
                method: 'DELETE', body: { id },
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
            let deleteTitle = `${ids.length} channels sélectionnées`;
            const ok = await this.confirmToast("Supprimer définitivement '" + deleteTitle + "'?");
            if (!ok) return;
            this.loading = true;
            const result = await this._fetchJson('remove-selected', '/dashboard/realtime/channels/remove-selection', {
                method: 'DELETE', body: { ids },
            });
            this.loading = false;
            if (!result) return;
            if (result.success) {
                Toaster.success && Toaster.success(result.message || 'Opération effectuée.');
                this.list = this.list.filter(u => !ids.includes(u.id));
            }
        },
        async toggleStatus(org) {
            const result = await this._fetchJson('status', '/dashboard/realtime/channels/toggle-status', {
                throttle: true,
                body: { id: org.id },
            });
            if (!result || !result.success) return;

            const index = this.list.findIndex(u => u.id === org.id);
            Toaster.success(result.message || 'Opération effectuée.');
            if (index !== -1) {
                const updated = { ...this.list[index], ...org, status: result.newStatus ?? this.list[index].status };
                this.list[index] = updated;
                if (this.viewing && Object.keys(this.viewing).length > 0) {
                    this.viewing = updated;
                }
            }
        },
        refilter() {
            const table = Alpine.store('tables').get('organisations-table');
            if (!table) return;
            table.page = 1;
            return table.reload();
        },
        applyDateFilter() { return this.refilter(); },
        sortByStatus(status) {
            this.filters.status = status;
            this.refilter();
        },
        async _fetchJson(key, url, { method = 'POST', body = null, throttle = false } = {}) {
            if (this._abortControllers[key]) this._abortControllers[key].abort();

            if (throttle) {
                const elapsed = Date.now() - (this._lastRequestAt[key] || 0);
                if (elapsed < this._minInterval) {
                    await new Promise((resolve) => setTimeout(resolve, this._minInterval - elapsed));
                }
            }

            const controller = new AbortController();
            this._abortControllers[key] = controller;
            this._lastRequestAt[key] = Date.now();

            try {
                const result = method === 'GET'
                    ? await api.get(url, { signal: controller.signal })
                    : await api.request(method, url, { body: body ?? undefined, signal: controller.signal });

                // Contrat applicatif : success === false sur 200
                if (result?.success === false) {
                    if (result.errors) Toaster.warning(result.errors);
                    if (result.error) Toaster.warning(result.error);
                }
                return result;

            } catch (error) {
                if (error.code === 'ABORTED') return null;
                if (error.code === 'SESSION_EXPIRED') {
                    // api a déjà appelé sessionExpired() (dédup)
                    return null;
                }
                if (!error.notified) {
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

        async query(ctx) {
            this.loading = true;
            try {
                const result = await this._fetchJson('list', '/dashboard/realtime/channels/list', {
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
                this.currentPage = Number(result.meta?.current_page ?? 1);
                this.itemsPerPage = Number(result.meta?.per_page ?? this.itemsPerPage);
                this.totalPages = Number(result.meta?.last_page ?? 1);
                this.totalItems = Number(result.meta?.total ?? 0);
            } finally {
                this.loading = false;
            }
        },
    });
});
