/**
 * Demandes d'adhésion aux groupes
 * Routes :
 *  - GET  /dashboard/groups/public       → liste des groupes rejoignables
 *  - POST /dashboard/groups/requests/create → { group_id, message? }
 *  - POST /dashboard/groups/requests/cancel → { request_id }
 */
document.addEventListener('alpine:init', () => {

    Alpine.store('groupJoin', {
        // --- État ---
        groups: [],           // liste des groupes rejoignables
        isOpen: false,
        loading: null,        // id du groupe en cours d'envoi de demande
        canceling: null,      // id du groupe dont la demande est en cours d'annulation
        error: null,          // erreur globale
        // Map<groupId, { requestId: number, status: 'pending' }> (optionnel)
        pendingByGroup: {},

        // --- Ouverture / chargement ---
        async open() {
            this.error = null;
            await this.load();
            this.isOpen = true;
        },

        async load() {
            const result = await this.request(`/dashboard/groups/public`);
            if (!result?.success) {
                if (result) {
                    Toaster.warning(this.flatten(result.errors) || 'Impossible de charger les groupes.');
                }
                return;
            }

            this.groups = Array.isArray(result.data) ? result.data : [];

            // On ne garde côté client que les groupes sur lesquels l'utilisateur
            // peut effectivement agir ; le back filtre déjà sur is_joinable,
            // mais on protège contre les vieilles données en cache.
            this.groups = this.groups.filter((g) => g && g.is_joinable !== false);
        },

        /** Recharge la liste et ferme le modal si vide. */
        async refresh() {
            await this.load();
            if (this.groups.length === 0) {
                this.isOpen = false;
            }
        },

        // --- Envoi d'une demande ---
        async join(group) {
            if (!group || !group.id) return;

            // Anti-double-clic
            if (this.loading === group.id || this.pendingByGroup[group.id]) return;

            this.loading = group.id;
            this.error = null;

            try {
                // Pour les groupes privés, on invite l'utilisateur à saisir un message.
                // Pour les groupes publics joinables, pas besoin de message.
                let message = null;
                if (group.is_private) {
                    message = await this.promptMessage(group);
                    if (message === null) return; // annulé
                }

                const result = await this.request(`/dashboard/groups/requests/create`, {
                    method: 'POST',
                    body: { group_id: group.id, ...(message ? { message } : {}) },
                });

                if (!result) return;

                if (!result.success) {
                    const err = this.flatten(result.errors) || 'Impossible d\'envoyer la demande.';
                    this.error = err;
                    Toaster.warning(err);
                    return;
                }

                // Succès : on mémorise la demande en attente si le back renvoie l'id
                const requestId = result.data?.request_id ?? result.request_id ?? null;
                if (requestId != null) {
                    this.pendingByGroup[group.id] = { requestId, status: 'pending' };
                } else {
                    // Fallback : on retire simplement le groupe de la liste
                    this.groups = this.groups.filter((g) => g.id !== group.id);
                }

                Toaster.success(result.message || 'Votre demande a été envoyée aux administrateurs du groupe.');
            } finally {
                this.loading = null;
            }
        },

        // --- Annulation d'une demande ---
        async cancel(group) {
            if (!group || !group.id) return;
            const pending = this.pendingByGroup[group.id];
            if (!pending || !pending.requestId) {
                Toaster.warning('Aucune demande à annuler pour ce groupe.');
                return;
            }
            if (this.canceling === group.id) return;

            this.canceling = group.id;
            this.error = null;

            try {
                const result = await this.request(`/dashboard/groups/requests/cancel`, {
                    method: 'POST',
                    body: { request_id: pending.requestId },
                });
                if (!result) return;

                if (!result.success) {
                    const err = this.flatten(result.errors) || 'Impossible d\'annuler la demande.';
                    this.error = err;
                    Toaster.warning(err);
                    return;
                }

                delete this.pendingByGroup[group.id];
                Toaster.success(result.message || 'Demande annulée.');
            } finally {
                this.canceling = null;
            }
        },

        // --- Helpers ---
        /** Renvoie true si une demande est en attente pour ce groupe. */
        isPending(group) {
            return !!(group && this.pendingByGroup[group.id]);
        },

        /** Ouvre une boîte de dialogue pour le message (groupes privés). Résout null si annulé. */
        promptMessage(group) {
            return new Promise((resolve) => {
                const message = window.prompt(
                    `Message aux administrateurs de « ${group.name} » (facultatif) :`,
                    ''
                );
                resolve(message === null ? null : message.trim() || null);
            });
        },

        flatten(errors) {
            return Toaster.format(errors);
        },

        async request(url, options = {}) {
            try {
                const data = await api.request(options.method || 'GET', url, {
                    body: options.body || undefined,
                });
                return { ...(data || {}), status: 200 };
            } catch (error) {
                if (error.code === 'SESSION_EXPIRED' && typeof sessionExpired === 'function') sessionExpired();
                if (error.code !== 'ABORTED' && !error.notified) Toaster.warning(error.message || 'Erreur de connexion.');
                return null;
            }
        },
    });
});