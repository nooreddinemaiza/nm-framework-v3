/**
 * Store Alpine « application » : variables de l'application et de la session.
 * Dépend de settings-client.js.
 */
document.addEventListener('alpine:init', () => {
    const ENDPOINT = '/dashboard/settings/application';
    const client = () => window.SettingsClient;
    const SAME_SITE = ['Lax', 'Strict', 'None'];
    const MIN_SECONDS = 60;
    const MAX_LIFETIME = 2592000;

    Alpine.store('application', {
        environments: { local: 'Local', staging: 'Préproduction', production: 'Production' },

        form: {
            name: '',
            slogan: '',
            url: '',
            timezone: 'UTC',
            environment: 'local',
            debug: false,
            cache: false,
            session_lifetime: '3600',
            session_idle_timeout: '1800',
            session_same_site: 'Lax',
            session_secure_cookie: false,
            session_domain: '',
            public_views_version: 'v2',
            public_registration_enabled: false,
        },
        /** Valeurs enregistrées : servent à détecter les changements sensibles. */
        stored: { url: '', environment: '' },
        errors: {},
        warnings: [],
        loading: { save: false },

        // --- Dérivés -------------------------------------------------------
        get environmentLabel() {
            return this.environments[this.stored.environment] ?? '—';
        },
        get riskyDebug() {
            return this.form.debug && this.form.environment === 'production';
        },
        get insecureCookie() {
            return this.form.url.trim().startsWith('https://') && !this.form.session_secure_cookie;
        },

        human(value) {
            const s = parseInt(value, 10);
            if (!Number.isFinite(s) || s <= 0) return '';
            if (s % 86400 === 0) return `${s / 86400} j`;
            if (s % 3600 === 0) return `${s / 3600} h`;
            if (s % 60 === 0) return `${s / 60} min`;
            return `${s} s`;
        },

        // --- Cycle de vie --------------------------------------------------
        hydrate(initial) {
            for (const key of Object.keys(this.form)) {
                if (initial[key] === undefined || initial[key] === null) continue;
                this.form[key] = typeof this.form[key] === 'boolean' ? !!initial[key] : String(initial[key]);
            }
            this.stored = { url: this.form.url, environment: this.form.environment };
        },

        validate() {
            const f = this.form;
            const e = {};
            const need = (key, message) => {
                if (!String(f[key] ?? '').trim()) e[key] = [message];
            };

            need('name', "Le nom de l'application est requis.");
            if (f.name.trim() && f.name.trim().length < 3) e.name = ['Le nom doit contenir au moins 3 caractères.'];
            need('slogan', 'Le slogan est requis.');
            need('url', "L'URL est requise.");
            if (f.url.trim() && !/^https?:\/\/[^\s/]+/i.test(f.url.trim())) e.url = ["L'URL doit commencer par http:// ou https://."];
            need('timezone', 'Le fuseau horaire est requis.');

            const life = String(f.session_lifetime).trim();
            const idle = String(f.session_idle_timeout).trim();
            if (!/^\d+$/.test(life) || +life < MIN_SECONDS || +life > MAX_LIFETIME) {
                e.session_lifetime = [`La durée doit être comprise entre ${MIN_SECONDS} et ${MAX_LIFETIME} secondes.`];
            }
            if (!/^\d+$/.test(idle) || +idle < MIN_SECONDS) {
                e.session_idle_timeout = [`L'inactivité doit être d'au moins ${MIN_SECONDS} secondes.`];
            } else if (!e.session_lifetime && +idle > +life) {
                e.session_idle_timeout = ["L'inactivité ne peut pas dépasser la durée de la session."];
            }
            if (!SAME_SITE.includes(f.session_same_site)) e.session_same_site = ['Valeur invalide.'];
            if (f.session_same_site === 'None' && !f.session_secure_cookie) {
                e.session_secure_cookie = ['SameSite=None exige un cookie sécurisé (HTTPS).'];
            }
            this.errors = e;
            return Object.keys(e).length === 0;
        },

        payload() {
            const f = this.form;
            return {
                name: f.name.trim(),
                slogan: f.slogan.trim(),
                url: f.url.trim().replace(/\/+$/, ''),
                timezone: f.timezone,
                environment: f.environment,
                debug: f.debug ? 'true' : 'false',
                cache: f.cache ? 'true' : 'false',
                session_lifetime: String(f.session_lifetime).trim(),
                session_idle_timeout: String(f.session_idle_timeout).trim(),
                session_same_site: f.session_same_site,
                session_secure_cookie: f.session_secure_cookie ? 'true' : 'false',
                session_domain: f.session_domain.trim(),
                public_views_version: f.public_views_version,
                public_registration_enabled: f.public_registration_enabled ? 'true' : 'false',
            };
        },

        async save() {
            if (this.loading.save || !this.validate()) return;

            const p = this.payload();
            const sensitive = [];
            if (p.url !== this.stored.url) sensitive.push("l'URL de l'application");
            if (p.environment !== this.stored.environment) sensitive.push("l'environnement");
            if (sensitive.length) {
                const ok = await client().confirm(
                    `Vous modifiez ${sensitive.join(' et ')}. Cela peut déconnecter les utilisateurs et affecter les liens, cookies et le WebSocket. Continuer ?`,
                    { type: 'warning', confirmText: 'Enregistrer' },
                );
                if (!ok) return;
            }

            this.loading.save = true;
            try {
                const result = await client().request(ENDPOINT, { body: p });
                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }

                this.stored = { url: p.url, environment: p.environment };
                this.form.url = p.url;
                this.errors = {};
                this.warnings = Array.isArray(result.warnings) ? result.warnings : [];
                client().notify('info', result.message ?? "Les variables de l'application ont été enregistrées.");
            } finally {
                this.loading.save = false;
            }
        },
    });
});