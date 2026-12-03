/**
 * Petit client partagé par les stores de réglages du tableau de bord.
 * Délègue désormais à window.api (api-client.js) : CSRF header, retry 419,
 * sessionExpired, timeout et abort sont gérés par le client.
 *
 * Contrat conservé : { success, message?, errors?, state?, sessionExpired?, aborted? }
 */
window.SettingsClient = {
    csrf() {
        if (typeof getCsrfToken === 'function') return getCsrfToken();
        return document.querySelector('meta[name="csrf_token"]')?.content ?? '';
    },

    notify(type, message) {
        const toaster = window.Toaster;
        if (toaster && typeof toaster[type] === 'function') toaster[type](message);
    },

    async confirm(message, options = {}) {
        if (!window.Toaster?.confirm) return window.confirm(message);
        return Toaster.confirm(message, {
            type: 'danger',
            title: 'Confirmation requise',
            confirmText: 'Confirmer',
            cancelText: 'Annuler',
            ...options,
        });
    },

    normalizeErrors(errors) {
        if (!errors) return {};
        if (typeof errors === 'string') return { general: [errors] };
        const format = (value) => window.Toaster?.format
            ? window.Toaster.format(value)
            : String(value);
        if (Array.isArray(errors)) return { general: errors.map(format).filter(Boolean) };

        const out = {};
        for (const [key, value] of Object.entries(errors)) {
            const message = format(value);
            if (message) out[key] = [message];
        }
        return out;
    },

    fail(result, store) {
        const { general, ...fields } = this.normalizeErrors(result.errors);
        store.errors = fields;

        const message = general?.join(' ')
            ?? (Object.keys(fields).length ? null : (result.message ?? "L'opération a échoué."));
        if (message && !result.notified && !result.sessionExpired) this.notify('warning', message);
    },

    /**
     * Requête vers un endpoint de réglages.
     * Les endpoints répondent { success, message?, errors?, state? } même en 200 ;
     * les échecs HTTP (4xx/5xx) sont convertis en { success:false, errors } pour
     * préserver le contrat historique des stores.
     */
    async request(url, { method = 'POST', body, params, signal } = {}) {
        try {
            const data = await api.request(method, url, { body, params, signal });
            // Le serveur peut signaler sessionExpired dans un corps 200.
            if (data && data.sessionExpired && typeof sessionExpired === 'function') {
                sessionExpired();
            }
            return data ?? { success: false, errors: { general: ['Réponse vide.'] } };
        } catch (error) {
            if (error.code === 'ABORTED') return { success: false, aborted: true };
            if (error.code === 'SESSION_EXPIRED') {
                // api-client a déjà appelé window.sessionExpired()
                return { success: false, sessionExpired: true, notified: true, errors: { general: [error.message] } };
            }
            if (error.data?.errors || error.data?.error) {
                return { success: false, errors: error.data.errors ?? error.data.error, message: error.message, notified: Boolean(error.notified) };
            }
            return {
                success: false,
                errors: { general: [error.message || 'Erreur de connexion. Veuillez réessayer.'] },
                notified: Boolean(error.notified),
            };
        }
    },
};