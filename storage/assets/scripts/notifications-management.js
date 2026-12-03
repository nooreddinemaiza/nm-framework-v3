document.addEventListener('alpine:init', () => {
    Alpine.store('notificationManagement', {
        editorOpen: false,
        deleteOpen: false,
        detailsOpen: false,
        detailNotification: null,
        submitting: false,
        loading: false,
        search: '',
        recipientMessage: '',
        recipientResults: [],
        deleteTitle: '',
        deleteIds: [],
        selectedIds: [],
        list: [],
        currentPage: 1,
        totalPages: 1,
        totalItems: 0,
        itemsPerPage: 10,
        overview: { total: 0, draft: 0, scheduled: 0, sent: 0, expired: 0 },
        showAdvanced: false,
        filters: { q: '', creator: '', status: 'all', type: '', audience: '', date_from: '', date_to: '', sort: 'newest' },
        receiversOpen: false,
        receiversNotification: null,
        receivers: [],
        receiversSummary: { total: 0, read: 0, unread: 0, dismissed: 0 },
        receiversState: 'all',
        receiversSearch: '',
        receiversPage: 1,
        receiversLastPage: 1,
        receiversTotal: 0,
        receiversLoading: false,
        _receiversRequest: null,

        _listRequest: null,
        _recipientRequest: null,
        form: {},
        initialize(element) {
            this.list = JSON.parse(element.dataset.notifications || '[]');
            this.roles = JSON.parse(element.dataset.roles || '[]');
            this.groups = JSON.parse(element.dataset.groups || '[]');
            this.csrfToken = element.dataset.csrf || '';
            this.overview = JSON.parse(element.dataset.overview || '{}');
            this.filters = { ...this.defaultFilters(), ...JSON.parse(element.dataset.filters || '{}') };
            delete this.filters.perPage;
            const pagination = JSON.parse(element.dataset.pagination || '{}');
            this.currentPage = Number(pagination.current_page || 1);
            this.totalPages = Number(pagination.last_page || 1);
            this.totalItems = Number(pagination.total || 0);
            this.itemsPerPage = Number(pagination.per_page || 10);
            this.resetForm();
        },
        defaultFilters() {
            return { q: '', creator: '', status: 'all', type: '', audience: '', date_from: '', date_to: '', sort: 'newest' };
        },
        activeFilterCount() {
            const defaults = this.defaultFilters();
            return Object.keys(defaults).filter((key) => (this.filters[key] ?? '') !== defaults[key]).length;
        },
        overviewCards() {
            const o = this.overview || {};
            return [
                { key: 'all', status: 'all', label: 'Total', value: o.total || 0 },
                { key: 'draft', status: 'draft', label: 'Brouillons', value: o.draft || 0 },
                { key: 'scheduled', status: 'scheduled', label: 'Programmées', value: o.scheduled || 0 },
                { key: 'sent', status: 'sent', label: 'Envoyées', value: o.sent || 0 },
                { key: 'expired', status: 'expired', label: 'Expirées', value: o.expired || 0 },
            ];
        },
        stateLabel(notification) {
            return { draft: 'Brouillon', scheduled: 'Programmée', sent: 'Envoyée', expired: 'Expirée' }[notification?.state] || 'Brouillon';
        },
        stateClass(notification) {
            return {
                draft: 'bg-slate-100 text-slate-700',
                scheduled: 'bg-amber-100 text-amber-800',
                sent: 'bg-green-100 text-green-800',
                expired: 'bg-red-100 text-red-800',
            }[notification?.state] || 'bg-slate-100 text-slate-700';
        },
        audienceBadges(notification, max = 3) {
            const a = notification?.audiences || {};
            const labels = [];
            if (a.broadcast) labels.push('Tous les utilisateurs');
            (a.role_ids || []).forEach((id) => {
                const role = this.roles.find((r) => Number(r.id) === Number(id));
                labels.push(`Rôle : ${role ? role.name : '#' + id}`);
            });
            (a.group_ids || []).forEach((id) => {
                const group = this.groups.find((g) => Number(g.id) === Number(id));
                labels.push(`Groupe : ${group ? group.name : '#' + id}`);
            });
            if ((a.user_ids || []).length) labels.push(`${a.user_ids.length} utilisateur(s)`);
            if (labels.length > max) {
                const rest = labels.length - max;
                return [...labels.slice(0, max), `+${rest}`];
            }
            return labels;
        },
        audienceLabels(notification) {
            return this.audienceBadges(notification, 999);
        },
        openDuplicate(notification) {
            this.openEdit(notification);
            this.form.id = '';
            this.form.existing = false;
            this.form.sent = false;
            this.form.sendMode = false;
            this.form.scheduled_at = '';
            this.form.expires_at = '';
            this.form.title = `${this.form.title} (copie)`.slice(0, 150);
        },

        // ----- Destinataires -----
        receiverTabs() {
            const s = this.receiversSummary;
            return [
                { key: 'all', label: 'Tous', count: s.total },
                { key: 'read', label: 'Ont lu', count: s.read },
                { key: 'unread', label: 'Non lus', count: s.unread },
                { key: 'dismissed', label: 'Masqués', count: s.dismissed },
            ];
        },
        async openReceivers(notification) {
            this.receiversNotification = notification;
            this.receiversState = 'all';
            this.receiversSearch = '';
            this.receivers = [];
            this.receiversSummary = { total: 0, read: 0, unread: 0, dismissed: 0 };
            this.receiversOpen = true;
            await this.loadReceivers(1);
        },
        closeReceivers() {
            if (this._receiversRequest) this._receiversRequest.abort();
            this.receiversOpen = false;
            this.receiversNotification = null;
            this.receivers = [];
        },
        async setReceiversState(state) {
            this.receiversState = state;
            return this.loadReceivers(1);
        },
        async loadReceivers(page = 1) {
            if (!this.receiversNotification) return;
            if (this._receiversRequest) this._receiversRequest.abort();
            const controller = new AbortController();
            this._receiversRequest = controller;
            this.receiversLoading = true;
            const params = new URLSearchParams({
                id: String(this.receiversNotification.id),
                state: this.receiversState,
                q: this.receiversSearch.trim(),
                page: String(page),
                perPage: '25',
            });
            try {
                const response = await fetch(`/dashboard/notifications/receivers?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' },
                    signal: controller.signal,
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    this.showError(result.errors || result.error || 'Impossible de charger les destinataires.');
                    return;
                }
                this.receivers = result.data || [];
                this.receiversSummary = result.summary || this.receiversSummary;
                this.receiversPage = Number(result.meta.current_page || 1);
                this.receiversLastPage = Number(result.meta.last_page || 1);
                this.receiversTotal = Number(result.meta.total || 0);
            } catch (error) {
                if (error.name !== 'AbortError') this.showError(error.message || 'Erreur de connexion.');
            } finally {
                if (this._receiversRequest === controller) {
                    this._receiversRequest = null;
                    this.receiversLoading = false;
                }
            }
        },
        resetForm() {
            this.form = {
                id: '',
                existing: false,
                sent: false,
                sendMode: false,
                title: '',
                message: '',
                type: 'info',
                url: '',
                scheduled_at: '',
                expires_at: '',
                broadcast: false,
                user_ids: [],
                role_ids: [],
                group_ids: [],
                users: [],
            };
            this.search = '';
            this.recipientMessage = '';
            this.recipientResults = [];
        },
        openNew() {
            this.resetForm();
            this.editorOpen = true;
        },
        openEdit(notification, send = false) {
            const audiences = notification.audiences || {};
            this.form = {
                id: String(notification.id),
                existing: true,
                sent: Boolean(notification.sent_at),
                sendMode: send,
                title: notification.title === '(Sans titre)' ? '' : notification.title,
                message: notification.message || '',
                type: notification.type || 'info',
                url: notification.url || '',
                scheduled_at: this.toDateTimeLocal(notification.scheduled_at),
                expires_at: this.toDateTimeLocal(notification.expires_at),
                broadcast: Boolean(audiences.broadcast),
                user_ids: (audiences.user_ids || []).map(Number),
                role_ids: (audiences.role_ids || []).map(Number),
                group_ids: (audiences.group_ids || []).map(Number),
                users: audiences.users || [],
            };
            this.search = '';
            this.recipientMessage = '';
            this.recipientResults = [];
            this.editorOpen = true;
        },
        openDetails(notification) {
            this.detailNotification = notification;
            this.detailsOpen = true;
        },
        closeDetails() {
            this.detailsOpen = false;
            this.detailNotification = null;
        },
        listTitle(notification) {
            const title = String(notification.title || '(Sans titre)');
            const limit = notification.url ? 30 : 48;
            return title.length > limit ? `${title.slice(0, limit).trimEnd()}…` : title;
        },
        listLink(notification) {
            const url = this.safeNotificationUrl(notification);
            return url ? `..${url}` : '';
        },
        safeNotificationUrl(notification) {
            const url = String(notification?.url || '').trim();
            if (url.startsWith('/') && !url.startsWith('//')) return url;
            try {
                const parsed = new URL(url, window.location.origin);
                return ['http:', 'https:'].includes(parsed.protocol) && /^https?:\/\//i.test(url) ? url : '';
            } catch {
                return '';
            }
        },
        closeEditor() {
            this.editorOpen = false;
            this.submitting = false;
        },
        async save(action) {
            const formElement = document.getElementById('notification-editor-form');
            if (!formElement || !formElement.reportValidity()) return;
            if (this.submitting) return;

            if (action === 'send' && window.Toaster?.confirm) {
                const confirmed = await Toaster.confirm(
                    this.form.scheduled_at
                        ? 'Programmer cette notification pour les audiences sélectionnées ?'
                        : 'Envoyer cette notification aux audiences sélectionnées ?',
                    {
                        type: 'warning',
                        title: 'Confirmer l’envoi',
                        confirmText: this.form.scheduled_at ? 'Programmer' : 'Envoyer',
                        cancelText: 'Annuler',
                    }
                );
                if (!confirmed) return;
            }

            this.submitting = true;
            const payload = {
                action,
                title: this.form.title,
                message: this.form.message,
                type: this.form.type,
                url: this.form.url,
                scheduled_at: this.form.scheduled_at,
                expires_at: this.form.expires_at,
                user_ids: this.form.user_ids,
                role_ids: this.form.role_ids,
                group_ids: this.form.group_ids,
                broadcast: this.form.broadcast,
            };
            if (this.form.id) payload.id = Number(this.form.id);

            try {
                const result = await api.post('/dashboard/notifications/save', payload);
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible d’enregistrer la notification.');
                    return;
                }

                Toaster.success(result.message || 'Notification enregistrée.');
                this.closeEditor();
                await this.load(1);
            } catch (error) {
                if (error.code === 'SESSION_EXPIRED') return;
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },
        confirmDelete(notification) {
            this.deleteTitle = notification.title || '(Sans titre)';
            this.deleteIds = [Number(notification.id)];
            this.deleteOpen = true;
        },
        confirmDeleteSelected() {
            if (this.selectedIds.length === 0) return;
            this.deleteIds = [...new Set(this.selectedIds.map(Number))];
            this.deleteTitle = `${this.deleteIds.length} notifications sélectionnées`;
            this.deleteOpen = true;
        },
        isSelected(id) {
            return this.selectedIds.includes(Number(id));
        },
        toggleSelected(id, checked) {
            id = Number(id);
            this.selectedIds = checked
                ? [...new Set([...this.selectedIds, id])]
                : this.selectedIds.filter((selectedId) => selectedId !== id);
        },
        allPageSelected() {
            return this.list.length > 0 && this.list.every((notification) => this.isSelected(notification.id));
        },
        selectCurrentPage(checked) {
            const pageIds = this.list.map((notification) => Number(notification.id));
            this.selectedIds = checked
                ? [...new Set([...this.selectedIds, ...pageIds])]
                : this.selectedIds.filter((id) => !pageIds.includes(id));
        },
        async deleteNotification() {
            if (this.deleteIds.length === 0 || this.submitting) return;
            this.submitting = true;
            try {
                const result = await api.post('/dashboard/notifications/delete', { ids: this.deleteIds });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de supprimer la notification.');
                    return;
                }

                this.deleteOpen = false;
                this.deleteIds = [];
                this.selectedIds = [];
                Toaster.success(result.message || 'Notification supprimée définitivement.');
                await this.load(this.currentPage);
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },
        showError(errorsOrError) {
            Toaster.warning(Toaster.format(errorsOrError?.data ?? errorsOrError) || 'Une erreur est survenue.');
        },
        async load(page = this.currentPage) {
            this.selectedIds = [];
            if (this._listRequest) this._listRequest.abort();
            const controller = new AbortController();
            this._listRequest = controller;
            this.loading = true;
            const params = new URLSearchParams({
                page: String(page),
                perPage: String(this.itemsPerPage),
            });
            Object.entries(this.filters).forEach(([key, value]) => {
                if (value !== '' && value !== null && value !== undefined) params.set(key, String(value));
            });

            try {
                const response = await fetch(`/dashboard/notifications?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' },
                    signal: controller.signal,
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    if (result.sessionExpired) sessionExpired();
                    this.showError(result.errors || result.error || 'Impossible de charger les notifications.');
                    return;
                }
                this.list = result.data || [];
                if (result.stats) this.overview = result.stats;
                this.currentPage = Number(result.meta.current_page || 1);
                this.totalPages = Number(result.meta.last_page || 1);
                this.totalItems = Number(result.meta.total || 0);
                this.itemsPerPage = Number(result.meta.per_page || this.itemsPerPage);
            } catch (error) {
                if (error.code === 'ABORTED') return;
                if (error.code === 'SESSION_EXPIRED') return;  // api a déjà appelé sessionExpired()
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
            this.filters = this.defaultFilters();
            this.itemsPerPage = 10;
            return this.load(1);
        },
        async setStatus(value) {
            this.filters.status = value;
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
        hasRecipient(id) {
            return this.form.user_ids.includes(Number(id));
        },
        toggleRecipient(recipient) {
            const id = Number(recipient.id);
            if (this.hasRecipient(id)) {
                this.removeRecipient(id);
                return;
            }
            this.form.user_ids = [...this.form.user_ids, id];
            this.form.users = [...this.form.users, recipient];
        },
        removeRecipient(id) {
            id = Number(id);
            this.form.user_ids = this.form.user_ids.filter((userId) => userId !== id);
            this.form.users = this.form.users.filter((recipient) => Number(recipient.id) !== id);
        },
        async searchRecipients() {
            const query = this.search.trim();
            if (this._recipientRequest) this._recipientRequest.abort();
            if (query.length < 2) {
                this.recipientResults = [];
                this.recipientMessage = '';
                return;
            }

            const controller = new AbortController();
            this._recipientRequest = controller;
            this.recipientMessage = 'Recherche…';
            try {
                const q = encodeURIComponent(query);
                const signal = controller.signal;
                const result = await api.get('/dashboard/notifications/recipients', { params: { q }, signal });
                if (!result.success) throw new Error(result.error || 'Impossible de rechercher les utilisateurs.');
                this.recipientResults = result.data || [];
                this.recipientMessage = this.recipientResults.length
                    ? `${this.recipientResults.length} résultat(s)`
                    : 'Aucun utilisateur trouvé.';
            } catch (error) {
                if (error.code === 'ABORTED') return;
                if (error.code === 'SESSION_EXPIRED') return;  // api a déjà appelé sessionExpired()
                if (!error.notified) this.showError(error.message || 'Erreur de connexion.');
            } finally {
                if (this._recipientRequest === controller) this._recipientRequest = null;
            }
        },
        toDateTimeLocal(value) {
            if (!value) return '';
            return String(value).replace(' ', 'T').slice(0, 16);
        },
    });
});
