document.addEventListener('alpine:init', () => {
    Alpine.store('permissionManagement', {
        editorOpen: false,
        deleteOpen: false,
        submitting: false,
        loading: false,
        list: [],
        currentPage: 1,
        totalPages: 1,
        totalItems: 0,
        itemsPerPage: 10,
        filters: { q: '' },
        csrfToken: '',
        deleteId: null,
        deleteName: '',
        _listRequest: null,
        form: { id: null, name: '', description: '' },
        initialize(element) {
            this.list = JSON.parse(element.dataset.permissions || '[]');
            this.filters = { q: '', ...JSON.parse(element.dataset.filters || '{}') };
            this.csrfToken = element.dataset.csrf || '';
            const pagination = JSON.parse(element.dataset.pagination || '{}');
            this.currentPage = Number(pagination.current_page || 1);
            this.totalPages = Number(pagination.last_page || 1);
            this.totalItems = Number(pagination.total || 0);
            this.itemsPerPage = Number(pagination.per_page || 25);
        },
        openNew() {
            this.form = { id: null, name: '', description: '' };
            this.editorOpen = true;
        },
        openEdit(permission) {
            this.form = {
                id: Number(permission.id),
                name: permission.name || '',
                description: permission.description || '',
            };
            this.editorOpen = true;
        },
        closeEditor() {
            this.editorOpen = false;
            this.submitting = false;
        },
        confirmDelete(permission) {
            this.deleteId = Number(permission.id);
            this.deleteName = permission.name || '';
            this.deleteOpen = true;
        },
        async save() {
            const form = document.getElementById('permission-editor-form');
            if (!form || !form.reportValidity() || this.submitting) return;
            this.submitting = true;
            const payload = {
                name: this.form.name.trim(),
                description: this.form.description.trim(),
            };
            if (this.form.id !== null) payload.id = this.form.id;

            try {
                const result = await api.post('/dashboard/permissions/save', payload);
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible d’enregistrer la permission.');
                    return;
                }
                Toaster.success(result.message || 'Permission enregistrée.');
                this.closeEditor();
                await this.load(this.currentPage);
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },
        async deletePermission() {
            if (!this.deleteId || this.submitting) return;
            this.submitting = true;
            try {
                const result = await api.post('/dashboard/permissions/delete', {
                    id: this.deleteId,
                });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de supprimer la permission.');
                    return;
                }
                this.deleteOpen = false;
                Toaster.success(result.message || 'Permission supprimée définitivement.');
                await this.load(this.currentPage);
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },
        showError(errors) {
            Toaster.warning(Toaster.format(errors) || 'Une erreur est survenue.');
        },
        async load(page = this.currentPage) {
            if (this._listRequest) this._listRequest.abort();
            const controller = new AbortController();
            this._listRequest = controller;
            this.loading = true;
            try {
                const result = await api.get('/dashboard/permissions', {
                    params: { page, perPage: this.itemsPerPage, q: this.filters.q || '' },
                    signal: controller.signal,
                });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de charger les permissions.');
                    return;
                }
                this.list = result.data || [];
                this.currentPage = Number(result.meta.current_page || 1);
                this.totalPages = Number(result.meta.last_page || 1);
                this.totalItems = Number(result.meta.total || 0);
                this.itemsPerPage = Number(result.meta.per_page || this.itemsPerPage);
            } catch (error) {
                if (error.code === 'ABORTED') return;
                if (error.code === 'SESSION_EXPIRED' && typeof sessionExpired === 'function') sessionExpired();
                if (!error.notified) this.showError(error.message || 'Erreur de connexion.');
            } finally {
                if (this._listRequest === controller) {
                    this._listRequest = null;
                    this.loading = false;
                }
            }
        },
        async applyFilters() {
            return this.load(1);
        },
        async resetFilters() {
            this.filters = { q: '' };
            this.itemsPerPage = 25;
            return this.load(1);
        },
        async setPerPage(value) {
            this.itemsPerPage = Number(value) || 25;
            return this.load(1);
        },
        async goToPage(page) {
            if (page >= 1 && page <= this.totalPages && page !== this.currentPage) {
                return this.load(page);
            }
        },
    });
});
