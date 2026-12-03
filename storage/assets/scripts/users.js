document.addEventListener('alpine:init', () => {
    Alpine.store('users', {
        loading: false,
        permissionModal: false,
        permissionLoading: false,
        permissionSearch: '',
        userGroupsModal: false,
        userGroupsLoading: false,
        userGroupSaving: false,
        groupUser: null,
        userGroups: [],
        currentUserId: null,
        selectedPermissions: [],
        initialPermissions: [],
        reservedPermissionIds: [],
        list: [],
        viewing: null,
        errors: [],
        currentPage: 1,
        itemsPerPage: 4,
        totalPages: 1,
        totalItems: 0,
        fromTab: true,
        _initialized: false,
        statsLoading: false,
        stats: {},
        roles: roles,
        selectedUsers: [],
        _defaultFilters: { search: '', dateFrom: '', dateTo: '', sortBy: 'last_activity', sortDir: 'desc', role: '', status: '', is_online: '', groupId: '', },
        filters: { search: '', dateFrom: '', dateTo: '', sortBy: 'last_activity', sortDir: 'desc', role: '', status: '', is_online: '', groupId: '', },

        statsFilters: { dateFrom: '', dateTo: '' },
        _searchDebounce: null, _abortControllers: {},
        _lastRequestAt: {},
        _minInterval: 400,
        icons: { users: `<svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 20v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1"/><circle cx="9" cy="7" r="4"/><path d="M23 20v-1a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>`, calendar: `<svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>`, dot: `<svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="6"/></svg>`, alert: `<svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 9v4M12 17h.01"/><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/></svg>`, },
        activeSection: 'stats',
        async open() { await this.load(1); },
        get selectedCount() {
            return this.selectedUsers.length;
        },
        get pageAllSelected() {
            return this.list.length > 0 && this.list.every(u => this.selectedUsers.includes(u.id));
        },
        get pageSomeSelected() {
            const n = this.list.filter(u => this.selectedUsers.includes(u.id)).length;
            return n > 0 && n < this.list.length;
        },
        // À ajouter dans le state du store
        groupSearch: '',
        groupFilter: 'all', // all | member | admin | none

        _norm(s) {
            return (s ?? '').toString().normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
        },

        get filteredUserGroups() {
            const q = this._norm(this.groupSearch);
            return this.userGroups.filter(g => {
                if (q && !this._norm(g.name).includes(q)) return false;
                switch (this.groupFilter) {
                    case 'member': return g.role !== 'none';   // déjà membre (tous rôles confondus)
                    case 'admin': return g.role === 'admin';
                    case 'none': return g.role === 'none';
                    default: return true;
                }
            });
        },

        get groupCounts() {
            const list = this.userGroups;
            return {
                all: list.length,
                member: list.filter(g => g.role !== 'none').length,
                admin: list.filter(g => g.role === 'admin').length,
                none: list.filter(g => g.role === 'none').length,
            };
        },

        async messageMember(member) {
            Alpine.store('chatPanel').openUser(member);
        },
        isSelected(id) {
            return this.selectedUsers.includes(id);
        },
        toggleUser(id) {
            this.selectedUsers = this.isSelected(id)
                ? this.selectedUsers.filter(x => x !== id)
                : [...this.selectedUsers, id];
        },
        togglePageSelection() {
            const pageIds = this.list.map(u => u.id);
            this.selectedUsers = this.pageAllSelected
                ? this.selectedUsers.filter(id => !pageIds.includes(id))
                : [...new Set([...this.selectedUsers, ...pageIds])];
        },
        clearSelection() {
            this.selectedUsers = [];
        },
        permsAllSelected(ids) {
            return ids.length > 0 && ids.every(id => this.selectedPermissions.includes(id));
        },
        permsSomeSelected(ids) {
            const n = ids.filter(id => this.selectedPermissions.includes(id)).length;
            return n > 0 && n < ids.length;
        },
        setPermissions(ids, selected) {
            const permissionIds = ids.map(Number);
            this.selectedPermissions = selected
                ? [...new Set([
                    ...this.selectedPermissions,
                    ...permissionIds.filter((id) => !this.isReservedPermission(id)),
                ])]
                : this.selectedPermissions.filter(id => !permissionIds.includes(id));
        },
        isReservedPermission(id) {
            return this.reservedPermissionIds.includes(Number(id));
        },
        resetPermissions() {
            this.selectedPermissions = [...this.initialPermissions];
        },
        permissionsMatchInitial() {
            return this.selectedPermissions.length === this.initialPermissions.length
                && this.initialPermissions.every(id => this.selectedPermissions.includes(id));
        },
        permissionMatches(groupName, name, description = '') {
            const query = this.permissionSearch.trim().toLocaleLowerCase();
            if (!query) return true;
            return [groupName, name, description]
                .some(value => String(value ?? '').toLocaleLowerCase().includes(query));
        },
        permissionGroupMatches(groupName, permissions) {
            return !this.permissionSearch.trim()
                || String(groupName).toLocaleLowerCase().includes(this.permissionSearch.trim().toLocaleLowerCase())
                || permissions.some(permission => this.permissionMatches(
                    '',
                    permission.name,
                    permission.description
                ));
        },
        togglePermissions(ids) {
            this.selectedPermissions = this.permsAllSelected(ids)
                ? this.selectedPermissions.filter(id => !ids.includes(id))
                : [...new Set([...this.selectedPermissions, ...ids])];
        },
        async changePermissions() {
            if (!this.currentUserId) return;

            const added = this.selectedPermissions.filter(
                id => !this.initialPermissions.includes(id)
            );
            const removed = this.initialPermissions.filter(
                id => !this.selectedPermissions.includes(id)
            );

            // Aucun changement -> on n'envoie rien, on ne fait rien
            if (added.length === 0 && removed.length === 0) {
                Toaster.warning("Aucun changement n'est détecté!")
                return;
            }

            this.permissionLoading = true;

            const result = await this._fetchJson('permissionLoading', '/dashboard/users/permissions-edit', {
                throttle: true,
                body: {
                    id: this.currentUserId,
                    added,
                    removed,
                },
            });

            this.permissionLoading = false;

            if (result && result.success) {
                this.initialPermissions = [...this.selectedPermissions];

                const variant = result.variant ?? 'success';
                const message = result.message ?? 'Modifications enregistrées avec succès';

                if (typeof Toaster[variant] === 'function') {
                    Toaster[variant](message);
                } else {
                    Toaster.info(message);
                }
            }
        },
        async openUserGroups(user) {
            this.groupUser = user;
            this.userGroups = [];
            this.groupSearch = '';
            this.groupFilter = 'all';
            this.userGroupsModal = true;
            this.userGroupsLoading = true;
            const result = await this._fetchJson('userGroups', '/dashboard/users/groups', {
                body: { user_id: user.id },
            });
            this.userGroupsLoading = false;
            if (result?.success) this.userGroups = result.data ?? [];
        },
        async updateUserGroup(group, role, select) {
            const previousRole = group.role;
            if (role === 'none' && previousRole !== 'none') {
                const confirmed = await Toaster.confirm(
                    `Retirer définitivement ${this.groupUser?.name ?? 'cet utilisateur'} du groupe « ${group.name} » ?`,
                    { type: 'warning', title: 'Retirer du groupe', confirmText: 'Retirer', cancelText: 'Annuler' }
                );
                if (!confirmed) {
                    select.value = previousRole;
                    return;
                }
            }
            this.userGroupSaving = true;
            const result = await this._fetchJson('userGroupSave', '/dashboard/users/groups-edit', {
                body: { user_id: this.groupUser.id, group_id: group.id, role },
            });
            this.userGroupSaving = false;
            if (result?.success) {
                group.role = role;
                group.can_assign_admin = result.can_assign_admin ?? group.can_assign_admin;
                Toaster.success(result.message ?? 'Appartenance au groupe mise à jour.');
                return;
            }
            select.value = previousRole;
        },
        init() {
            this._initialized = true;

        },
        setSection(section) {
            if (this.activeSection === section) return;

            this.activeSection = section;

            this.refreshActive();

        },
        async refreshActive(page = 1) {
            if (this.activeSection !== 'stats') {
                await this.load(page);
            } else {
                await this.loadStats();

            }
        },
        async loadStats(initialStats = null) {
            if (!this._initialized) {
                this._initialized = true;

                if (initialStats && Object.keys(initialStats).length) {
                    this.stats = initialStats;

                    return;

                }
            }
            this.statsLoading = true;

            const result = await this._fetchJson('stats', '/dashboard/users/stats', {
                throttle: true,
                body: {
                    date_from: this.statsFilters.dateFrom,
                    date_to: this.statsFilters.dateTo,
                },
            });

            this.statsLoading = false;

            if (result && result.success) {
                this.stats = result.stats ?? {};

            }
        },
        async toggleStatus(user) {
            const result = await this._fetchJson('status', '/dashboard/users/toggle-status', {
                throttle: true,
                body: {
                    id: user.id,
                },
            });

            if (result && result.success) {
                const index = this.list.findIndex(u => u.id === user.id);

                if (index !== -1) {
                    const updatedUser = { ...this.list[index], ...user, is_active: result.status ?? this.list[index].is_active };
                    this.list[index] = updatedUser;
                }
            }
        },
        async toggleRole(user, newRole) {
            if (!Object.prototype.hasOwnProperty.call(this.roles, newRole)) {
                Toaster.warning(`Rôle invalide: ${newRole}`);
                return { success: false, error: 'invalid_role' };
            }
            const result = await this._fetchJson('role', '/dashboard/users/toggle-role', {
                throttle: true,
                body: {
                    id: user.id,
                    role: newRole,
                },
            });

            if (result && result.success) {
                const index = this.list.findIndex(u => u.id === user.id);
                if (index !== -1) {
                    const updatedUser = { ...this.list[index], ...user, role_slug: result.role ?? this.list[index].role_slug };
                    this.list[index] = updatedUser;
                }
            }
        },
        get kpiCards() {
            const s = this.stats || {};
            const summary = s.summary || {};
            const users = summary.users || {};
            const sessions = summary.sessions || {};
            const logins = summary.logins || {};
            return [{ label: 'Total utilisateurs', value: s.total ?? 0, sub: `${s.active ?? 0} actifs`, icon: this.icons.users, iconBg: 'bg-indigo-50 dark:bg-indigo-500/10', iconColor: 'text-indigo-600 dark:text-indigo-400', },
            { label: "Inscrits aujourd'hui", value: s.registeredToday ?? 0, sub: `${users.registered_this_week ?? 0} cette semaine`, icon: this.icons.calendar, iconBg: 'bg-emerald-50 dark:bg-emerald-500/10', iconColor: 'text-emerald-600 dark:text-emerald-400', },
            { label: 'En ligne', value: s.onlineUsers ?? 0, sub: `${sessions.active_sessions ?? 0} sessions actives`, icon: this.icons.dot, iconBg: 'bg-sky-50 dark:bg-sky-500/10', iconColor: 'text-sky-600 dark:text-sky-400', },
            { label: 'Échecs de connexion', value: s.loginFailuresToday ?? 0, sub: `${logins.successes_today ?? 0} succès aujourd'hui`, icon: this.icons.alert, iconBg: 'bg-rose-50 dark:bg-rose-500/10', iconColor: 'text-rose-600 dark:text-rose-400', },

            ];

        },
        get statsRoles() {
            const byRole = (this.stats && this.stats.byRole) || {};
            return Object.entries(byRole).map(([key, r]) => ({ key, name: r?.name ?? key, count: r?.count ?? 0, }));
        },
        get statsSummaryRows() {
            const s = this.stats || {};
            const summary = s.summary || {};
            const users = summary.users || {};
            const logins = summary.logins || {};
            return [{ label: 'Comptes vérifiés', value: users.verified ?? 0 },
            { label: 'Comptes verrouillés', value: users.locked ?? 0 },
            { label: 'Double authentification', value: users.two_factor_enabled ?? 0 },
            { label: 'Rôles filtrés (forRole)', value: s.forRole ?? 0 },
            { label: 'Connexions réussies (jour)', value: logins.successes_today ?? 0 },
            { label: 'Connexions échouées (jour)', value: logins.failures_today ?? 0 },

            ];

        },
        statsPercent(count) {
            const total = this.stats?.total ?? 0;
            return total ? Math.round((count / total) * 100) : 0;

        },
        viewUser(user) {
            this.viewing = user;
        },
        async verifyEmail(user) {
            if (!user || user.email_verified_at) return;

            await Form.edit({
                title: `Vérification manuelle - ${user.name}`,
                message: "À utiliser uniquement après avoir confirmé le contrôle de cette adresse par un canal indépendant. Le motif sera conservé dans le journal d'activité; n'y saisissez aucune donnée sensible.",
                confirmText: 'Confirmer la vérification',
                fields: [{
                    name: 'reason',
                    label: 'Méthode et preuve du contrôle',
                    type: 'textarea',
                    required: true,
                    minLength: 10,
                    maxLength: 500,
                    placeholder: 'Ex. contrôle effectué via un canal préenregistré; adresse confirmée…',
                }],
                onSubmit: async (data, { close, setErrors }) => {
                    const result = await this._fetchJson('verifyEmail', '/dashboard/users/verify-email', {
                        body: { id: user.id, reason: data.reason },
                    });
                    if (!result) return;
                    if (result.success) {
                        const index = this.list.findIndex((item) => item.id === user.id);
                        if (index !== -1) {
                            this.list[index] = { ...this.list[index], email_verified_at: result.verified_at };
                        }
                        if (this.viewing?.id === user.id) {
                            this.viewing = { ...this.viewing, email_verified_at: result.verified_at };
                        }
                        Toaster.success(result.message);
                        close();
                    } else if (result.errors) {
                        setErrors(result.errors);
                    }
                },
            });
        },

        _userFields(user) {
            return [
                { name: 'name', value: user?.name ?? '', label: 'Nom complet', type: 'text', required: true, errorText: 'Le nom complet est obligatoire.' },
                { name: 'email', value: user?.email ?? '', label: 'Adresse email', type: 'email', },
                { name: 'username', value: user?.username ?? '', label: "Nom d'utilisateur", type: 'text', },
                { name: 'password', value: user?.password ?? '', label: 'Mot de passe', type: 'password', },
                { name: 'is_active', value: user?.is_active ?? '', label: 'Compte actif?', type: 'checkbox', },
                {
                    name: 'type', value: user?.role_slug ?? '', label: 'Le Rôle', type: 'select', required: true, errorText: 'Veuillez choisir un rôle.',
                    options: Object.entries(this.roles).map(([value, label]) => ({ value, label }))
                },
            ];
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

                if (result?.success === false) {
                    if (result.errors) Toaster.warning(result.errors);
                    if (result.error) Toaster.warning(result.error);
                }
                return result;
            } catch (error) {
                if (error.code === 'ABORTED') return null;
                if (error.code === 'SESSION_EXPIRED') return null; // api a déjà alerté (dédup)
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
                const result = await this._fetchJson('list', '/dashboard/users/list', {
                    throttle: true,
                    body: {
                        search: this.filters.search,
                        sort_by: ctx?.sort?.key ?? this.filters.sortBy ?? '',
                        sort_dir: ctx?.sort?.dir ?? this.filters.sortDir ?? 'desc',   // ✅ corrigé
                        page: ctx?.page ?? this.currentPage,
                        per_page: ctx?.pageSize ?? this.itemsPerPage,
                        date_from: this.filters.dateFrom,
                        date_to: this.filters.dateTo,
                        group_id: this.filters.groupId,
                        role: this.filters.role,
                        online: this.filters.is_online,
                        status: this.filters.status,
                    },
                });
                if (!result) return;
                this.list = result.data ?? [];
                this.currentPage = Number(result.meta?.current_page ?? 1);
                this.itemsPerPage = Number(result.meta?.per_page ?? this.itemsPerPage);
                this.totalPages = Number(result.meta?.last_page ?? 1);
                this.totalItems = Number(result.meta?.total ?? 0);
            } finally {
                this.loading = false;
            }
        },

        async togglePermissionModal(user) {
            this.permissionModal = true;
            this.currentUserId = user?.id ?? this.currentUserId;
            this.selectedPermissions = [];
            this.initialPermissions = [];
            this.permissionSearch = '';

            const result = await this._fetchJson('permissions', '/dashboard/users/permissions', {   // ✅ clé dédiée
                throttle: true,
                body: { id: user.id },
            });
            if (result?.success) {
                const ids = (result.permissions ?? []).map(Number);
                this.selectedPermissions = [...ids];
                this.initialPermissions = [...ids];
            }
        },

        async resetFilters() {
            this.filters = { ...this._defaultFilters };
            this.statsFilters = { dateFrom: '', dateTo: '' };   // ✅ seulement les dates
            await this.refreshActive(1);
        },

        async goToPage(page) {
            if (page < 1 || page > this.totalPages || page === this.currentPage) return;
            const table = Alpine.store('tables')?.get?.('users-table');
            if (table) { table.page = page; return table.reload(); }
            return this.query({ page, pageSize: this.itemsPerPage, sort: { key: this.filters.sortBy, dir: this.filters.sortDir } });
        },

        async editUser(user) {
            await Form.edit({
                fields: this._userFields(user),
                title: `Modifier - ${user.name.toUpperCase()}`,
                confirmText: 'Enregistrer', cancelText: 'Fermer', persistent: true,
                onSubmit: async (data, { close, setErrors }) => {
                    const payload = {};
                    if (data.name !== user.name) payload.name = data.name;
                    if (data.username !== user.username) payload.username = data.username;
                    if (data.password) payload.password = data.password;   // ✅ plus de comparaison avec le hash
                    if (data.email !== user.email) payload.email = data.email;
                    if (data.is_active !== !!user.is_active) payload.is_active = data.is_active;
                    if (data.type !== user.role_slug) payload.type = data.type;

                    if (Object.keys(payload).length === 0) {
                        Toaster.warning("Aucun changement n'est détecté!");
                        return;
                    }
                    const result = await this._fetchJson('edit', '/dashboard/users/edit', {
                        body: { ...payload, id: user.id },
                    });
                    if (!result) return;
                    if (result.success) {
                        Toaster.success(result.message);
                        const index = this.list.findIndex(u => u.id === user.id);
                        if (index !== -1) {
                            this.list[index] = {
                                ...this.list[index],
                                ...payload,
                                is_active: data.is_active ?? this.list[index].is_active,
                                email_verified_at: Object.prototype.hasOwnProperty.call(result.meta ?? {}, 'email_verified_at')
                                    ? result.meta.email_verified_at
                                    : this.list[index].email_verified_at,
                                role_slug: result.meta?.type ?? this.list[index].role_slug,
                                type: result.meta?.type ?? this.list[index].type,
                            };
                        }
                        close();
                    } else if (result.errors) {
                        setErrors(result.errors);
                    }
                },
            });
        },
        async removeOne(user) {
            const ok = await this.confirmToast("Supprimer définitivement '" + user.name + "'?");
            if (!ok) return;
            this.loading = true;
            const id = user.id;
            const result = await this._fetchJson('remove', '/dashboard/users/remove', {
                method: 'DELETE', body: { id },
            });
            this.loading = false;
            if (!result) return;
            if (result.success) {
                Toaster.success && Toaster.success(result.message || 'Opération effectuée.');
                this.list = this.list.filter(u => u.id !== id);
                this.selectedUsers = this.selectedUsers.filter(x => x !== id);
            }
        },
        async forceLogout(user) {
            const ok = await Toaster.confirm(
                `Déconnecter « ${user.name} » de tous ses appareils ?`,
                { type: 'warning', title: 'Forcer la déconnexion', confirmText: 'Déconnecter', cancelText: 'Annuler' }
            );
            if (!ok) return;

            const result = await this._fetchJson('forceLogout', '/dashboard/users/force-logout', {
                body: { id: user.id },
            });

            if (result?.success) {
                Toaster.success(result.message);
                const i = this.list.findIndex(u => u.id === user.id);
                if (i !== -1) this.list[i] = { ...this.list[i], is_online: false };
            }
        },
        _notificationFields() {
            return [
                { name: 'title', label: 'Le titre de la notification', type: 'text', placeholder: 'Changement de type...', required: true, errorText: 'Le titre est obligatoire.' },
                { name: 'content', label: 'Le corps de la notification', type: 'textarea', placeholder: 'Votre nouveau type...', required: true, errorText: 'Le corps est obligatoire.' },
                {
                    name: 'type', label: 'Le type', type: 'select', required: true, errorText: 'Veuillez choisir un type.',
                    options: [
                        { value: 'success', label: 'Succès' }, { value: 'alert', label: 'Alerte' },
                        { value: 'info', label: 'Information' }, { value: 'danger', label: 'Erreur' },
                        { value: 'warning', label: 'Avertissement' }, { value: 'default', label: 'Standard' },
                        { value: 'pending', label: 'En attente' }, { value: 'system', label: 'Système' },
                    ],
                },
                { name: 'url', label: 'Lien externe', type: 'text', placeholder: 'http..', required: false },
            ];
        },

        /**
         * target : objet utilisateur | 'selection' | 'all'
         */
        async notify(target, selectedUsers) {
            const allowedTypes = ['success', 'alert', 'info', 'danger', 'warning', 'default', 'pending', 'system'];
            let ids = null;
            let endpoint = '/dashboard/users/notify';
            let title;

            if (target === 'all') {
                const ok = await this.confirmToast(
                    `Envoyer cette notification à TOUTE la liste de (${this.totalItems} utilisateur(s)) ?`,
                    'Notifier tous'
                );
                if (!ok) return;
                endpoint = '/dashboard/users/notify-all';
                title = 'Notifier tous les utilisateurs';
            } else if (target === 'selection') {
                if (!selectedUsers.length) {
                    Toaster.warning('Aucun utilisateur sélectionné.');
                    return;
                }
                ids = [...selectedUsers];
                title = `Notifier la sélection (${ids.length})`;
            } else {
                ids = [target.id];               // un seul compte => tableau d'un élément
                title = 'Notifier ' + target.name;
            }

            await Toaster.prompt(this._notificationFields(), {
                title, confirmText: 'Envoyer', cancelText: 'Fermer', persistent: true,
                onSubmit: async (notification, { close, setErrors }) => {
                    if (!notification.title?.trim() || !notification.content?.trim()) {
                        Toaster.warning('Tous les champs sont obligatoires!');
                        return false;
                    }
                    if (!allowedTypes.includes(notification.type)) {
                        Toaster.warning('Le type doit être l\'une des valeurs données');
                        return false;
                    }

                    const payload = { ...notification };
                    if (!payload.url) delete payload.url;
                    if (ids) payload.ids = ids;   // notify-all : uniquement les données de la notification

                    const result = await this._fetchJson('notify', endpoint, { body: payload });
                    if (!result) return;

                    if (result.success) {
                        Toaster.success(result.message);
                        if (target === 'selection') this.clearSelection();
                        close();
                    } else if (result.errors) {
                        setErrors(result.errors);
                    }
                },
            });
        },
        getBrowserInfo(userAgent) {
            if (!userAgent) return { name: 'Inconnu', icon: '💻' };
            const ua = userAgent.toLowerCase();
            if (ua.includes('edg/')) return { name: 'Edge', icon: '🌊' };
            if (ua.includes('opr/') || ua.includes('opera')) return { name: 'Opera', icon: '🎭' };
            if (ua.includes('firefox')) return { name: 'Firefox', icon: '🦊' };
            if (ua.includes('chrome') || ua.includes('crios')) return { name: 'Chrome', icon: '🌐' };
            if (ua.includes('safari')) return { name: 'Safari', icon: '🧭' };
            return { name: 'Inconnu', icon: '💻' };
        },
        async confirmToast(message, title) {
            return await Toaster.confirm(message ?? 'Confirmation requise', { type: 'danger', title: title ?? 'Confirmation requise', confirmText: 'Confirmer', cancelText: 'Annuler', });
        },
        onSearchInput() {
            clearTimeout(this._searchDebounce);

            this._searchDebounce = setTimeout(async () => {
                const input = document.getElementById('usersSearch');

                const wasFocused = document.activeElement === input;
                const cursorPosition = input?.selectionStart;

                await this.load();

                if (wasFocused) {
                    requestAnimationFrame(() => {
                        const newInput = document.getElementById('usersSearch');

                        if (newInput) {
                            newInput.focus();

                            if (cursorPosition !== null) {
                                newInput.setSelectionRange(
                                    cursorPosition,
                                    cursorPosition
                                );
                            }
                        }
                    });
                }
            }, 600);
        },
        // Un filtre externe a changé : revenir en page 1 puis relancer UN appel query().
        refilter() {
            const table = Alpine.store('tables').get('users-table');
            if (!table) return;
            table.page = 1;
            return table.reload();
        },

        // Vos handlers existants gardent leur nom ; ils se terminent par refilter().
        applyDateFilter() { return this.refilter(); },
        applyGroupFilter(id) { this.filters.groupId = id; return this.refilter(); },
        sortByRole(role) { this.filters.role = role; return this.refilter(); },
        sortByStatus(status) { this.filters.status = status; return this.refilter(); },
        sortByOnline(is_online) { this.filters.is_online = is_online; return this.refilter(); },
        // Les autres écrans du store qui appelaient load() (après suppression, changement de statut...) :
        load() {
            const table = Alpine.store('tables').get('users-table');
            return table ? table.reload() : undefined;
        },
        async setSort(field) {
            if (this.filters.sortBy === field) {
                this.filters.sortDir = this.filters.sortDir === 'asc' ? 'desc' : 'asc';

            } else {
                this.filters.sortBy = field;
                this.filters.sortDir = 'asc';

            } await this.load(1);
        },
        async setPerPage(value) {
            this.itemsPerPage = parseInt(value, 10) || 10;
            await this.load(1);

        },
        formatDate(dateString) {
            return new Date(dateString).toLocaleDateString('fr-FR', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit', });
        },
    });

});