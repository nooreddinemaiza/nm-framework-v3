document.addEventListener('alpine:init', () => {
    const table = (id) => Alpine.store('tables').get(id);
    Alpine.store('groupManagement', {
        _abortControllers: {},
        _lastRequestAt: {},
        _minInterval: 400,
        membersOpen: false,
        deleteOpen: false,
        notificationOpen: false,
        permissionsOpen: false,
        detailsOpen: false,
        imageOpen: false,
        imageSaving: false,
        imageFile: null,
        imagePreview: '',
        permissionsLoading: false,
        permissionsSaving: false,
        permissionSearch: '',
        selectedPermissions: [],
        initialPermissions: [],
        groupPermissionGrantableIds: [],
        reservedPermissionIds: [],
        permissionGroup: null,
        submitting: false,
        loading: false,
        list: [],
        members: [],
        memberPage: 1,
        memberPages: 1,
        memberTotal: 0,
        userResults: [],
        userSearch: '',
        userSearchMessage: '',
        roleFilter: 'all',
        adminSearch: '',
        adminCandidates: [],
        deleteMembersMode: 'keep',
        notification: { title: '', message: '' },
        activeGroup: null,
        deleteId: null,
        deleteName: '',
        currentPage: 1,
        totalPages: 1,
        totalItems: 0,
        itemsPerPage: 10,
        filters: { q: '' },
        capabilities: {},
        appRoles: [],
        currentUserId: null,
        csrfToken: '',
        publicRegistrationGroups: [],
        publicRegistrationGroupId: 0,
        publicRegistrationSaving: false,
        _listRequest: null,
        _memberRequest: null,
        _userRequest: null,
        form: { id: null, name: '', description: '', is_private: false, owner_id: 'none', owner_label: '' },
        initialize(element) {
            this.list = JSON.parse(element.dataset.groups || '[]');
            this.filters = { q: '', ...JSON.parse(element.dataset.filters || '{}') };
            this.capabilities = JSON.parse(element.dataset.capabilities || '{}');
            this.groupPermissionGrantableIds = JSON.parse(element.dataset.permissionGrantableIds || '[]').map(Number);
            this.reservedPermissionIds = JSON.parse(element.dataset.reservedPermissionIds || '[]').map(Number);
            this.appRoles = JSON.parse(element.dataset.appRoles || '[]');
            this.currentUserId = Number(element.dataset.currentUserId || 0);
            this.csrfToken = element.dataset.csrf || '';
            this.publicRegistrationGroups = JSON.parse(element.dataset.publicRegistrationGroups || '[]');
            this.publicRegistrationGroupId = Number(element.dataset.publicRegistrationGroupId || 0);
            const pagination = JSON.parse(element.dataset.pagination || '{}');
            this.currentPage = Number(pagination.current_page || 1);
            this.totalPages = Number(pagination.last_page || 1);
            this.totalItems = Number(pagination.total || 0);
            this.itemsPerPage = Number(pagination.per_page || 25);
        },
        // ---------- Helpers ----------
        initials(name) {
            return String(name || '?').trim().split(/\s+/).slice(0, 2)
                .map((part) => part.charAt(0).toUpperCase()).join('') || '?';
        },
        isOwner(group) {
            return !!group && Number(group.owner_id || 0) === Number(this.currentUserId);
        },
        canTransfer() {
            return !!this.capabilities.superAdmin || this.isOwner(this.activeGroup);
        },
        _applyGroupPatch(id, patch) {
            const index = this.list.findIndex((item) => Number(item.id) === Number(id));
            if (index !== -1) this.list[index] = { ...this.list[index], ...patch };
            if (this.activeGroup && Number(this.activeGroup.id) === Number(id)) {
                this.activeGroup = { ...this.activeGroup, ...patch };
            }
        },
        // ---------- Modal « Voir » ----------
        async openDetails(group) {
            this.activeGroup = group;
            this.members = [];
            this.memberTotal = 0;
            this.memberPage = 1;
            this.roleFilter = 'all';
            this.detailsOpen = true;
            await this.loadMembers(1); // alimente memberTotal
        },
        // ---------- Image du groupe ----------
        openImage(group) {
            this.activeGroup = group;
            this._revokePreview();
            this.imageFile = null;
            this.imagePreview = group.image_url || '';
            this.imageOpen = true;
        },
        _revokePreview() {
            if (this.imagePreview && this.imagePreview.startsWith('blob:')) {
                URL.revokeObjectURL(this.imagePreview);
            }
        },
        onImageSelected(event) {
            const file = event.target.files?.[0];
            if (!file) return;
            if (!['image/jpeg', 'image/png', 'image/gif', 'image/webp'].includes(file.type)) {
                Toaster.warning('Format non supporté. Utilisez JPG, PNG, GIF ou WebP.');
                event.target.value = '';
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                Toaster.warning('L’image ne doit pas dépasser 5 Mo.');
                event.target.value = '';
                return;
            }
            this._revokePreview();
            this.imageFile = file;
            this.imagePreview = URL.createObjectURL(file);
        },
        async saveImage() {
            if (!this.activeGroup || !this.imageFile || this.imageSaving) return;
            this.imageSaving = true;
            try {
                const form = new FormData();
                form.append('avatar', this.imageFile);
                form.append('group_id', String(this.activeGroup.id));
                // csrf_token retiré : api-client envoie x-csrf-token
                const result = await api.post('/dashboard/groups/image', form);

                if (!result?.success) {
                    this.showError(result?.errors || result?.error || 'Impossible d’enregistrer l’image.');
                    return;
                }
                this._applyGroupPatch(this.activeGroup.id, { image: result.image, image_url: result.image_url });
                this._revokePreview();
                this.imageFile = null;
                this.imagePreview = result.image_url || '';
                Toaster.success(result.message || 'Image enregistrée.');
                this.imageOpen = false;
            } catch (error) {
                if (error.code !== 'SESSION_EXPIRED' && !error.notified) this.showError(error.message);
            } finally {
                this.imageSaving = false;
            }
        },
        async removeImage() {
            if (!this.activeGroup || this.imageSaving || !this.activeGroup.image) return;
            if (window.Toaster?.confirm) {
                const confirmed = await Toaster.confirm('Retirer l’image de ce groupe ?', {
                    type: 'warning', title: 'Retirer l’image',
                    confirmText: 'Retirer', cancelText: 'Annuler',
                });
                if (!confirmed) return;
            }
            this.imageSaving = true;
            try {
                const result = await this.requestJson('/dashboard/groups/image-delete', {
                    csrf_token: this.csrfToken,
                    group_id: Number(this.activeGroup.id),
                });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de retirer l’image.');
                    return;
                }
                this._applyGroupPatch(this.activeGroup.id, { image: null, image_url: null });
                this._revokePreview();
                this.imageFile = null;
                this.imagePreview = '';
                Toaster.success(result.message || 'Image retirée.');
                this.imageOpen = false;
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.imageSaving = false;
            }
        },
        // ---------- Transfert de propriété ----------
        async transferOwnership(member) {
            if (!this.activeGroup || this.submitting || !this.canTransfer()) return;
            if (window.Toaster?.confirm) {
                const confirmed = await Toaster.confirm(
                    `Transférer la propriété de ce groupe à ${member.name} ? Vous resterez membre du groupe.`,
                    {
                        type: 'warning', title: 'Transférer la propriété',
                        confirmText: 'Transférer', cancelText: 'Annuler',
                    }
                );
                if (!confirmed) return;
            }
            this.submitting = true;
            try {
                const result = await this.requestJson('/dashboard/groups/transfer', {
                    csrf_token: this.csrfToken,
                    group_id: Number(this.activeGroup.id),
                    user_id: Number(member.id),
                });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de transférer la propriété.');
                    return;
                }
                // L'ancien propriétaire devient simple membre : il peut perdre l'accès au groupe.
                Toaster.success(result.message || 'Propriété transférée.');
                await this.load(this.currentPage);
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },
        async searchAdminCandidates() {
            if (!this.activeGroup && !this.form.id) return;
            const groupId = Number(this.form.id || this.activeGroup?.id);
            if (!groupId) return;
            const query = this.adminSearch.trim();
            if (query.length < 2) {
                this.adminCandidates = [];
                return;
            }
            try {
                const result = await api.get('/dashboard/groups/admin-candidates', {
                    params: { group_id: groupId, q: query },
                });
                if (!result?.success) {
                    this.showError(result?.errors || result?.error || 'Impossible de rechercher les administrateurs.');
                    return;
                }
                this.adminCandidates = result.data || [];
            } catch (error) {
                if (error.code !== 'SESSION_EXPIRED' && !error.notified) this.showError(error.message || 'Erreur de connexion.');
            }
        },
        /**
         * target : objet utilisateur | 'selection' | 'all'
         */
        async openNotification(target) {
            const allowedTypes = ['success', 'alert', 'info', 'danger', 'warning', 'default', 'pending', 'system'];
            let title;
            group_id = target.id;
            title = 'Notifier le groupe: ' + target.name;

            const data = await Toaster.prompt([
                { name: 'title', label: 'Le titre de la notification', type: 'text', placeholder: 'Changement de type...', required: true, errorText: 'Le titre est obligatoire.' },
                { name: 'message', label: 'Le corps de la notification', type: 'textarea', placeholder: 'Votre nouveau type...', required: true, errorText: 'Le corps est obligatoire.' },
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
            ], {
                title, confirmText: 'Envoyer', cancelText: 'Fermer', persistent: true,
                onSubmit: async (notification, { close, setErrors }) => {

                    if (!notification.title?.trim() || !notification.message?.trim()) {
                        Toaster.warning('Tous les champs sont obligatoires!');
                        return false;
                    }
                    if (!allowedTypes.includes(notification.type)) {
                        Toaster.warning('Le type doit être l\'une des valeurs données');
                        return false;
                    }

                    const payload = { ...notification };
                    if (!payload.url) delete payload.url;
                    if (group_id) payload.group_id = group_id;   // notify-all : uniquement les données de la notification
                    payload.csrf_token = this.csrfToken;
                    const result = await this.requestJson('/dashboard/groups/notification', payload);

                    if (!result) return;

                    if (result.success) {
                        Toaster.success(result.message);
                        if (target === 'selection') this.clearSelection();
                        close();
                    } else if (result.errors) {
                        if (typeof result.errors === 'string') {
                            Toaster.warning(result.errors);
                        } else
                            setErrors(result.errors);
                    }
                },
            });

        },
        permsAllSelected(ids) {
            return ids.length > 0 && ids.every((id) => this.selectedPermissions.includes(Number(id)));
        },
        permsSomeSelected(ids) {
            const selectedCount = ids.filter((id) => this.selectedPermissions.includes(Number(id))).length;
            return selectedCount > 0 && selectedCount < ids.length;
        },
        setPermissions(ids, selected) {
            const permissionIds = ids.map(Number);
            this.selectedPermissions = selected
                ? [...new Set([
                    ...this.selectedPermissions,
                    ...permissionIds.filter((id) => !this.isReservedPermission(id)),
                ])]
                : this.selectedPermissions.filter((id) => !permissionIds.includes(id));
        },
        setGrantablePermissions(ids, selected) {
            this.setPermissions(
                selected ? ids.filter((id) => this.canGrantPermission(id)) : ids,
                selected
            );
        },
        isInitialPermission(id) {
            return this.initialPermissions.includes(Number(id));
        },
        resetPermissions() {
            this.selectedPermissions = [...this.initialPermissions];
        },
        permissionsMatchInitial() {
            return this.selectedPermissions.length === this.initialPermissions.length
                && this.initialPermissions.every((id) => this.selectedPermissions.includes(id));
        },
        permissionMatches(groupName, name, description = '') {
            const query = this.permissionSearch.trim().toLocaleLowerCase();
            if (!query) return true;
            return [groupName, name, description]
                .some((value) => String(value ?? '').toLocaleLowerCase().includes(query));
        },
        permissionGroupMatches(groupName, permissions) {
            const query = this.permissionSearch.trim().toLocaleLowerCase();
            return !query
                || String(groupName).toLocaleLowerCase().includes(query)
                || permissions.some((permission) => this.permissionMatches(
                    '',
                    permission.name,
                    permission.description
                ));
        },
        canGrantPermission(id) {
            return this.groupPermissionGrantableIds.includes(Number(id));
        },
        isReservedPermission(id) {
            return this.reservedPermissionIds.includes(Number(id));
        },
        async openPermissions(group) {
            this.permissionGroup = group;
            this.selectedPermissions = [];
            this.initialPermissions = [];
            this.permissionSearch = '';
            this.permissionsOpen = true;
            this.permissionsLoading = true;
            try {
                const result = await this.requestJson('/dashboard/groups/permissions', {
                    csrf_token: this.csrfToken,
                    group_id: Number(group.id),
                });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de charger les permissions du groupe.');
                    return;
                }
                const ids = (result.permission_ids || []).map(Number);
                this.selectedPermissions = [...ids];
                this.initialPermissions = [...ids];
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.permissionsLoading = false;
            }
        },
        async savePermissions() {
            if (!this.permissionGroup || this.permissionsSaving) return;
            const added = this.selectedPermissions.filter((id) => !this.initialPermissions.includes(id));
            const removed = this.initialPermissions.filter((id) => !this.selectedPermissions.includes(id));
            if (added.length === 0 && removed.length === 0) {
                Toaster.warning("Aucun changement n'est détecté.");
                return;
            }

            this.permissionsSaving = true;
            try {
                const result = await this.requestJson('/dashboard/groups/permissions-edit', {
                    csrf_token: this.csrfToken,
                    group_id: Number(this.permissionGroup.id),
                    added,
                    removed,
                });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de modifier les permissions du groupe.');
                    return;
                }

                this.initialPermissions = [...this.selectedPermissions];
                Toaster.success(result.message || 'Permissions du groupe mises à jour.');
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.permissionsSaving = false;
            }
        },
        async leaveGroup(member) {
            if (!member.can_leave || this.submitting) return;
            if (window.Toaster?.confirm) {
                const confirmed = await Toaster.confirm('Quitter ce groupe ?', {
                    type: 'warning',
                    title: 'Quitter le groupe',
                    confirmText: 'Quitter',
                    cancelText: 'Annuler',
                });
                if (!confirmed) return;
            }
            this.submitting = true;
            try {
                const result = await this.requestJson('/dashboard/groups/leave', {
                    csrf_token: this.csrfToken,
                    group_id: Number(this.activeGroup.id),
                });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de quitter le groupe.');
                    return;
                }
                Toaster.success(result.message || 'Vous avez quitté le groupe.');
                await this.load(this.currentPage);
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },
        confirmDelete(group) {
            this.deleteId = Number(group.id);
            this.deleteName = group.name || '';
            this.deleteMembersMode = 'keep';
            this.deleteOpen = true;
        },
        async save() {
            const formElement = document.getElementById('group-editor-form');
            if (!formElement || !formElement.reportValidity() || this.submitting) return;
            this.submitting = true;
            const payload = {
                csrf_token: this.csrfToken,
                name: this.form.name.trim(),
                description: this.form.description.trim(),
                is_private: Boolean(this.form.is_private),
            };
            if (this.form.id !== null) {
                payload.id = this.form.id;
                if (this.capabilities.setAdmin) payload.owner_id = this.form.owner_id;
            }
            try {
                const result = await this.requestJson('/dashboard/groups/save', payload);
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible d’enregistrer le groupe.');
                    return;
                }
                Toaster.success(result.message || 'Groupe enregistré.');
                this.closeEditor();
                await this.load(this.currentPage);
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },
        _groupFields(group) {
            return [
                { name: 'name', value: group?.name ?? '', label: 'Titre', type: 'text', placeholder: 'Admins...', required: true, errorText: 'Le titre est obligatoire.' },
                { name: 'description', value: group?.description ?? '', label: 'Description', type: 'textarea', },
                {
                    type: 'row',
                    fields: [
                        { name: 'is_private', value: group?.is_private ?? '', label: 'Groupe privé', type: 'checkbox', },
                        { name: 'is_joinable', value: group?.is_joinable ?? '', label: 'Groupe joignable', type: 'checkbox', },
                    ]
                },
                { name: 'is_leaveable', value: group?.is_leaveable ?? true, label: 'Groupe fluide', type: 'checkbox', hint: 'Un membre peut quitter un groupe de son propre gré ; dans le cas contraire, il doit être retiré manuellement.' },
            ];
        },
        async new() {
            let endpoint = '/dashboard/groups/add';
            await Form.new({
                fields: this._groupFields(),
                title: 'Nouveau Groupe', type: 'new',
                confirmText: 'Ajouter', cancelText: 'Fermer', persistent: true,
                onSubmit: async (group, { close, setErrors }) => {
                    if (!group.name?.trim()) {
                        Toaster.warning('Veuillez remplire les champs obligatoire!');
                        return false;
                    }
                    const payload = { ...group };
                    const result = await this._fetchJson('new', endpoint, { body: payload });
                    if (!result) return;

                    if (result.success) {
                        Toaster.success(result.message);
                        await this.load(this.currentPage);
                        close();
                    } else if (result.errors) {
                        setErrors(result.errors);
                    }
                },
            });
        },
        async edit(gr) {
            const allowedStatus = ['active', 'inactive',];
            let endpoint = '/dashboard/groups/edit';

            await Form.edit({
                fields: this._groupFields(gr),
                title: `Modifier - ${gr.name.toUpperCase()}`,
                confirmText: 'Enregistrer', cancelText: 'Fermer', persistent: true,
                onSubmit: async (group, { close, setErrors }) => {
                    const payload = {};

                    if (!group.name?.trim()) {
                        Toaster.warning('Veuillez remplire les champs obligatoire!');
                        return false;
                    }
                    if (group.name.trim() !== gr.name) payload.name = group.name;
                    if (group.description.trim() !== gr.description) payload.description = group.description;
                    if (group.is_private !== gr.is_private) payload.is_private = group.is_private;
                    if (group.is_joinable !== gr.is_joinable) payload.is_joinable = group.is_joinable;
                    if (group.is_leaveable !== gr.is_leaveable) payload.is_leaveable = group.is_leaveable;

                    if (Object.keys(payload).length === 0) {
                        Toaster.warning("Aucun changement n'est détecté!");
                        return;
                    }
                    payload.id = gr.id;
                    const result = await this._fetchJson('edit', endpoint, { body: payload });
                    if (!result) return;

                    if (result.success) {
                        Toaster.success(result.message);

                        const index = this.list.findIndex(u => u.id === gr.id);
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
        async _fetchJson(key, url, { method = 'POST', body = null, throttle = false } = {}) {
            if (this._abortControllers[key]) {
                this._abortControllers[key].abort();

            } if (throttle) {
                const now = Date.now();
                const elapsed = now - (this._lastRequestAt[key] || 0);
                if (elapsed < this._minInterval) {
                    await new Promise(resolve => setTimeout(resolve, this._minInterval - elapsed));

                }
            } const controller = new AbortController();
            this._abortControllers[key] = controller;
            this._lastRequestAt[key] = Date.now();
            const payload = { csrf_token: getCsrfToken(), ...(body || {}) };
            try {
                const result = await api.request(method, url, { body: body || undefined, signal: controller.signal });
                if (result && result.success === false) {
                    if (result.errors) Toaster.warning(result.errors);
                    if (result.error) Toaster.warning(result.error);
                }
                return result;
            } catch (error) {
                if (error.code === 'ABORTED') return;
                if (error.code === 'SESSION_EXPIRED' && typeof sessionExpired === 'function') sessionExpired();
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
        async deleteGroup() {
            if (!this.deleteId || this.submitting) return;
            this.submitting = true;
            try {
                const result = await this.requestJson('/dashboard/groups/delete', {
                    csrf_token: this.csrfToken,
                    id: this.deleteId,
                    delete_members: this.deleteMembersMode === 'accounts',
                });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de supprimer le groupe.');
                    return;
                }
                this.deleteOpen = false;
                Toaster.success(result.message || 'Groupe supprimé définitivement.');
                await this.load(this.currentPage);
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },
        async openMembers(group) {
            this.activeGroup = group;
            this.members = [];
            this.userResults = [];
            this.userSearch = '';
            this.userSearchMessage = '';
            this.roleFilter = 'all';
            this.membersOpen = true;
            this.memberPage = 1;
            await this.loadMembers(1);
        },
        async loadMembers(page = this.memberPage) {
            if (!this.activeGroup) return;
            if (this._memberRequest) this._memberRequest.abort();
            const controller = new AbortController();
            this._memberRequest = controller;
            try {
                const result = await api.get('/dashboard/groups/members', {
                    params: {
                        group_id: this.activeGroup.id,
                        page,
                        role: this.roleFilter,
                    },
                    signal: controller.signal,
                });
                if (!result?.success) {
                    this.showError(result?.errors || result?.error || 'Impossible de charger les membres.');
                    return;
                }
                this.members = result.data || [];
                this.memberPage = Number(result.meta?.current_page || 1);
                this.memberPages = Number(result.meta?.last_page || 1);
                this.memberTotal = Number(result.meta?.total || 0);
            } catch (error) {
                if (error.code !== 'ABORTED' && error.code !== 'SESSION_EXPIRED') {
                    if (!error.notified) this.showError(error.message || 'Erreur de connexion.');
                }
            } finally {
                if (this._memberRequest === controller) this._memberRequest = null;
            }
        },
        async searchUsers() {
            if (this._userRequest) this._userRequest.abort();
            const query = this.userSearch.trim();
            if (query.length < 2 || !this.activeGroup) {
                this.userResults = [];
                this.userSearchMessage = query.length ? 'Saisissez au moins 2 caractères.' : '';
                return;
            }
            const controller = new AbortController();
            this._userRequest = controller;
            this.userSearchMessage = 'Recherche…';
            try {
                const result = await api.get('/dashboard/groups/users', {
                    params: { group_id: this.activeGroup.id, q: query, role: this.roleFilter },
                    signal: controller.signal,
                });
                if (!result?.success) {
                    this.showError(result?.errors || result?.error || 'Impossible de rechercher les utilisateurs.');
                    return;
                }
                this.userResults = result.data || [];
                this.userSearchMessage = this.userResults.length
                    ? `${this.userResults.length} utilisateur(s) trouvé(s)`
                    : 'Aucun utilisateur disponible.';
            } catch (error) {
                if (error.code !== 'ABORTED' && error.code !== 'SESSION_EXPIRED') {
                    this.userSearchMessage = error.message || 'Erreur de connexion.';
                }
            } finally {
                if (this._userRequest === controller) this._userRequest = null;
            }
        },
        async changeMembership(person, action) {
            if (!this.activeGroup || this.submitting) return;
            if ((action === 'setAdmin' || action === 'removeMember') && window.Toaster?.confirm) {
                const confirmed = await Toaster.confirm(
                    action === 'setAdmin'
                        ? `Promouvoir ${person.name} au rang d’administrateur de ce groupe ?`
                        : `Retirer ${person.name} de ce groupe ? Son compte et ses autres appartenances seront conservés.`,
                    {
                        type: 'warning',
                        title: action === 'setAdmin' ? 'Confirmer la promotion' : 'Retirer du groupe ?',
                        confirmText: action === 'setAdmin' ? 'Promouvoir' : 'Retirer',
                        cancelText: 'Annuler',
                    }
                );
                if (!confirmed) return;
            }
            this.submitting = true;
            try {
                const result = await this.requestJson('/dashboard/groups/membership', {
                    csrf_token: this.csrfToken,
                    group_id: Number(this.activeGroup.id),
                    user_id: Number(person.id),
                    action,
                });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de modifier l’adhésion.');
                    return;
                }
                Toaster.success(result.message || 'Adhésion mise à jour.');
                this.userResults = this.userResults.filter((candidate) => Number(candidate.id) !== Number(person.id));
                await this.loadMembers();
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },
        async requestJson(url, payload) {
            try {
                return await api.post(url, payload);
            } catch (error) {
                if (error.code === 'SESSION_EXPIRED') {
                    return { success: false, sessionExpired: true };
                }
                throw error;
            }
        },
        async savePublicRegistrationGroup() {
            if (this.publicRegistrationSaving) return;
            this.publicRegistrationSaving = true;
            try {
                const result = await this.requestJson('/dashboard/groups/public-registration-group', {
                    csrf_token: this.csrfToken,
                    group_id: Number(this.publicRegistrationGroupId),
                });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible d’enregistrer le groupe d’inscription.');
                    return;
                }
                Toaster.success(result.message || 'Groupe d’inscription enregistré.');
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.publicRegistrationSaving = false;
            }
        },
        showError(errors) {
            Toaster.warning(Toaster.format(errors) || 'Une erreur est survenue.');
        },
        // Appelée par <x-table> (store-query-method="query") : page, taille et tri viennent du composant.
        async query(ctx) {
            if (this._listRequest) this._listRequest.abort();
            const controller = new AbortController();
            this._listRequest = controller;
            this.loading = true;
            const params = {
                page: ctx?.page || 1,
                perPage: ctx?.pageSize || this.itemsPerPage,
                q: this.filters.q || '',
            };
            if (ctx?.sort?.key) {
                params.sort_by = ctx.sort.key;
                params.sort_dir = ctx.sort.dir || 'asc';
            }
            try {
                const result = await api.get('/dashboard/groups', { params, signal: controller.signal });
                if (!result?.success) {
                    this.list = [];
                    this.totalItems = 0;
                    this.showError(result?.errors || result?.error || 'Impossible de charger les groupes.');
                    return;
                }
                this.list = result.data || [];
                this.totalItems = Number(result.meta?.total || 0);
                this.itemsPerPage = Number(result.meta?.per_page || this.itemsPerPage);
            } catch (error) {
                if (error.code !== 'ABORTED' && error.code !== 'SESSION_EXPIRED') {
                    if (!error.notified) this.showError(error.message || 'Erreur de connexion.');
                }
            } finally {
                if (this._listRequest === controller) {
                    this._listRequest = null;
                    this.loading = false;
                }
            }
        },
        // Recharge la page courante du tableau (les appels existants `this.load(this.currentPage)` continuent de marcher).
        reload() { return table('groups-table')?.reload(); },
        load() { return this.reload(); },
        applyFilters() {
            const t = table('groups-table');
            if (!t) return;
            t.page = 1;
            return t.reload();
        },
        resetFilters() {
            this.filters = { q: '' };
            return this.applyFilters();
        },

        formatDate(dateString) {
            return new Date(dateString).toLocaleDateString('fr-FR', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit', });
        },
    });
});