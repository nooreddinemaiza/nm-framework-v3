(() => {
    'use strict';

    const registerStore = () => {
        Alpine.store('publicRegistrationSettings', {
            groups: [],
            groupId: 0,
            enabled: false,
            canManageRegistration: false,
            search: '',
            saving: false,

            initialize(element) {
                this.groups = JSON.parse(element.dataset.groups || '[]');
                this.groupId = Number(element.dataset.groupId || 0);
                this.enabled = element.dataset.enabled === '1';
                this.canManageRegistration = element.dataset.canManageRegistration === '1';
            },

            get matchingGroups() {
                const query = this.search.trim().toLocaleLowerCase();
                if (!query) return this.groups;

                return this.groups.filter((group) => (
                    String(group.name || '').toLocaleLowerCase().includes(query)
                    || String(group.id).includes(query)
                ));
            },

            get selectableGroups() {
                if (!this.groupId || this.matchingGroups.some((group) => Number(group.id) === this.groupId)) {
                    return this.matchingGroups;
                }

                const selected = this.groups.find((group) => Number(group.id) === this.groupId);
                return selected ? [selected, ...this.matchingGroups] : this.matchingGroups;
            },

            async save() {
                if (this.saving) return;
                this.saving = true;

                const payload = { group_id: Number(this.groupId) };
                if (this.canManageRegistration) payload.enabled = this.enabled ? 1 : 0;

                try {
                    const result = await window.api.post('/dashboard/public-registration', payload, { toast: false });
                    if (!result?.success) {
                        throw new Error(result?.message || 'Impossible d’enregistrer les paramètres d’inscription.');
                    }

                    this.groupId = Number(result.data?.group_id ?? this.groupId);
                    if (typeof result.data?.enabled === 'boolean') this.enabled = result.data.enabled;
                    window.Toaster?.success(result.message || 'Paramètres d’inscription enregistrés.');
                } catch (error) {
                    if (error.code === 'SESSION_EXPIRED') return;

                    const details = error.data?.errors;
                    const message = details
                        ? (window.Toaster?.format(details) || error.message)
                        : error.message;
                    window.Toaster?.warning(message || 'Impossible d’enregistrer les paramètres d’inscription.');
                } finally {
                    this.saving = false;
                }
            },
        });
    };

    document.addEventListener('alpine:init', registerStore, { once: true });
    if (window.Alpine) registerStore();
})();
