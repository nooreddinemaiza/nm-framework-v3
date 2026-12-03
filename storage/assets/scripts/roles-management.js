document.addEventListener('alpine:init', () => {
    Alpine.store('roleManagement', {
        list: [],
        csrfToken: '',
        loading: false,
        submitting: false,
        editorOpen: false,
        permissionsOpen: false,
        permissionsLoading: false,
        permissionsSaving: false,
        deleteOpen: false,
        permissionSearch: '',
        selectedPermissions: [],
        initialPermissions: [],
        permissionRole: null,
        permissionLocked: false,
        reservedPermissionIds: [],
        deleteRole: null,
        replacementRoleId: '',
        form: {},
        initialize(element) {
            this.list = JSON.parse(element.dataset.roles || '[]');
            this.csrfToken = element.dataset.csrf || '';
            this.reservedPermissionIds = JSON.parse(element.dataset.reservedPermissionIds || '[]').map(Number);
            this.resetForm();
        },
        resetForm() {
            this.form = { id: null, name: '', slug: '', description: '', level: 0, protected: false };
        },
        openNew() {
            this.resetForm();
            this.editorOpen = true;
        },
        openEdit(role) {
            this.form = {
                id: Number(role.id),
                name: role.name || '',
                slug: role.slug || '',
                description: role.description || '',
                level: Number(role.level || 0),
                protected: Boolean(role.protected),
            };
            this.editorOpen = true;
        },
        closeEditor() {
            this.editorOpen = false;
        },
        confirmDelete(role) {
            if (role.protected) return;
            this.deleteRole = role;
            this.replacementRoleId = '';
            this.deleteOpen = true;
        },
        async save() {
            const formElement = document.getElementById('role-editor-form');
            if (!formElement || !formElement.reportValidity() || this.submitting) return;
            this.submitting = true;
            try {
                const payload = {
                    csrf_token: this.csrfToken,
                    name: this.form.name.trim(),
                    slug: this.form.slug.trim(),
                    description: this.form.description.trim(),
                    level: Number(this.form.level),
                };
                if (this.form.id !== null) payload.id = this.form.id;
                const result = await this.requestJson('/dashboard/roles/save', payload);
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible d’enregistrer le rôle.');
                    return;
                }
                this.editorOpen = false;
                Toaster.success(result.message || 'Rôle enregistré.');
                await this.load();
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },
        async load() {
            if (this.loading) return;
            this.loading = true;
            try {
                const response = await fetch('/dashboard/roles', {
                    headers: { 'Accept': 'application/json' },
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    if (result.sessionExpired) sessionExpired();
                    this.showError(result.errors || result.error || 'Impossible de charger les rôles.');
                    return;
                }
                this.list = result.data || [];
            } catch (error) {
                if (!error.notified) this.showError(error.message || 'Erreur de connexion.');
            } finally {
                this.loading = false;
            }
        },
        async openPermissions(role) {
            this.permissionRole = role;
            this.permissionLocked = Boolean(role.permissions_locked);
            this.selectedPermissions = [];
            this.initialPermissions = [];
            this.permissionSearch = '';
            this.permissionsOpen = true;
            this.permissionsLoading = true;
            try {
                const result = await this.requestJson('/dashboard/roles/permissions', {
                    csrf_token: this.csrfToken,
                    id: Number(role.id),
                });
                if (!result.success) {
                    this.permissionsOpen = false;
                    this.showError(result.errors || result.error || 'Impossible de charger les permissions du rôle.');
                    return;
                }
                this.permissionLocked = Boolean(result.locked);
                this.selectedPermissions = (result.permission_ids || []).map(Number);
                this.initialPermissions = [...this.selectedPermissions];
            } catch (error) {
                this.permissionsOpen = false;
                if (!error.notified) this.showError(error.message);
            } finally {
                this.permissionsLoading = false;
            }
        },
        permsAllSelected(ids) {
            return ids.length > 0 && ids.every((id) => this.selectedPermissions.includes(Number(id)));
        },
        permsSomeSelected(ids) {
            const selected = ids.filter((id) => this.selectedPermissions.includes(Number(id))).length;
            return selected > 0 && selected < ids.length;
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
        isReservedPermission(id) {
            return this.reservedPermissionIds.includes(Number(id));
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
            return !query || [groupName, name, description]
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
        async savePermissions() {
            if (!this.permissionRole || this.permissionLocked || this.permissionsSaving) return;
            const added = this.selectedPermissions.filter((id) => !this.initialPermissions.includes(id));
            const removed = this.initialPermissions.filter((id) => !this.selectedPermissions.includes(id));
            if (added.length === 0 && removed.length === 0) {
                Toaster.warning("Aucun changement n'est détecté.");
                return;
            }

            this.permissionsSaving = true;
            try {
                const result = await this.requestJson('/dashboard/roles/permissions-edit', {
                    csrf_token: this.csrfToken,
                    id: Number(this.permissionRole.id),
                    added,
                    removed,
                });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de modifier les permissions du rôle.');
                    return;
                }
                this.initialPermissions = [...this.selectedPermissions];
                Toaster.success(result.message || 'Permissions du rôle mises à jour.');
                await this.load();
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.permissionsSaving = false;
            }
        },
        async deleteSelectedRole() {
            if (!this.deleteRole || this.submitting) return;
            if (this.deleteRole.user_count > 0 && !this.replacementRoleId) {
                this.showError('Sélectionnez le rôle auquel réaffecter les utilisateurs.');
                return;
            }

            const confirmed = window.Toaster?.confirm
                ? await Toaster.confirm(
                    this.deleteRole.user_count > 0
                        ? `Le rôle « ${this.deleteRole.name} » sera supprimé. Ses ${this.deleteRole.user_count} utilisateur(s) seront réaffectés au rôle sélectionné.`
                        : `Le rôle « ${this.deleteRole.name} » sera supprimé définitivement.`,
                    {
                        type: 'warning',
                        title: 'Supprimer le rôle ?',
                        confirmText: 'Supprimer',
                        cancelText: 'Annuler',
                    }
                )
                : window.confirm(`Supprimer le rôle « ${this.deleteRole.name} » définitivement ?`);
            if (!confirmed) return;

            this.submitting = true;
            try {
                const payload = {
                    csrf_token: this.csrfToken,
                    id: Number(this.deleteRole.id),
                };
                if (this.replacementRoleId) payload.replacement_role_id = Number(this.replacementRoleId);
                const result = await this.requestJson('/dashboard/roles/delete', payload);
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de supprimer le rôle.');
                    return;
                }
                this.deleteOpen = false;
                Toaster.success(result.message || 'Rôle supprimé.');
                await this.load();
            } catch (error) {
                if (!error.notified) this.showError(error.message);
            } finally {
                this.submitting = false;
            }
        },
        replacementRoles() {
            return this.list.filter((role) =>
                Number(role.id) !== Number(this.deleteRole?.id) && role.slug !== 'super-admin'
            );
        },
        async requestJson(url, payload) {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
            });
            let result;
            try {
                result = await api.post(url, payload);
            } catch (error) {
                if (error.code === 'SESSION_EXPIRED' && typeof sessionExpired === 'function') sessionExpired();
                throw error;
            }
            return result;
        },
        showError(errors) {
            Toaster.warning(Toaster.format(errors) || 'Une erreur est survenue.');
        },
    });
});
