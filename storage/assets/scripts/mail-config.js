/**
 * Store Alpine « mail » : réglages du service de messagerie.
 * Dépend de settings-client.js.
 *
 * Endpoints (à adapter à vos routes) :
 *   POST /dashboard/settings/mail          enregistre (use_mail=false => désactive)
 *   POST /dashboard/settings/mail/disable  désactive
 *   POST /dashboard/settings/mail/test     envoie un e-mail de test { email }
 *
 * Les secrets ne sont jamais renvoyés par le serveur : on ne reçoit que des
 * indicateurs (has_*). Un champ secret laissé vide signifie « conserver ».
 */
document.addEventListener('alpine:init', () => {
    const ENDPOINT = '/dashboard/settings/mail';
    const client = () => window.SettingsClient;
    const OAUTH_DRIVERS = ['smtp-gmail-oauth2', 'smtp-outlook-oauth2'];

    Alpine.store('mail', {
        drivers: {
            'smtp-custom': 'SMTP personnalisé',
            'smtp-gmail': 'Gmail',
            'smtp-gmail-oauth2': 'Gmail OAuth2',
            'smtp-outlook-oauth2': 'Outlook OAuth2',
        },

        form: {
            enabled: false,
            driver: 'smtp-custom',
            host: '',
            port: '587',
            encryption: 'tls',
            auth: 'plain',
            mail_username: '',
            mail_password: '',
            client_id: '',
            client_secret: '',
            refresh_token: '',
            tenant_id: '',
        },
        errors: {},
        state: {
            enabled: false,
            configured: false,
            verified: false,
            driver: '',
            secrets: { password: false, client_secret: false, refresh_token: false },
        },
        loading: { save: false, disable: false, test: false },
        testEmail: '',

        // --- Dérivés -------------------------------------------------------
        get status() {
            if (!this.state.enabled) return 'disabled';
            return this.state.verified ? 'verified' : 'unverified';
        },
        get driverLabel() {
            return this.drivers[this.state.driver] ?? '—';
        },
        get isSmtpCustom() {
            return this.form.driver === 'smtp-custom';
        },
        get isOauth() {
            return OAUTH_DRIVERS.includes(this.form.driver);
        },
        get isOutlook() {
            return this.form.driver === 'smtp-outlook-oauth2';
        },
        get usesPassword() {
            return this.form.driver === 'smtp-custom' || this.form.driver === 'smtp-gmail';
        },

        /** Un secret stocké n'est réutilisable que pour le pilote déjà enregistré. */
        keepsSecret(name) {
            return this.state.configured
                && this.state.driver === this.form.driver
                && !!this.state.secrets[name];
        },

        // --- Cycle de vie --------------------------------------------------
        hydrate(initial) {
            this.form.enabled = !!initial.use_mail;
            for (const key of ['driver', 'host', 'port', 'encryption', 'auth', 'mail_username', 'client_id', 'tenant_id']) {
                if (initial[key] !== undefined && initial[key] !== null && initial[key] !== '') {
                    this.form[key] = String(initial[key]);
                }
            }
            this.state = {
                enabled: !!initial.use_mail,
                configured: !!initial.configured,
                verified: !!initial.verified,
                driver: initial.configured ? this.form.driver : '',
                secrets: {
                    password: !!initial.has_password,
                    client_secret: !!initial.has_client_secret,
                    refresh_token: !!initial.has_refresh_token,
                },
            };
        },

        validate() {
            const f = this.form;
            const e = {};
            this.errors = {};
            if (!f.enabled) return true;

            const need = (key, message) => {
                if (!String(f[key] ?? '').trim()) e[key] = [message];
            };
            const needSecret = (key, name, message) => {
                if (!String(f[key] ?? '') && !this.keepsSecret(name)) e[key] = [message];
            };

            need('mail_username', "L'utilisateur / adresse est requis.");

            if (this.isSmtpCustom) {
                need('host', "Le nom d'hôte est requis.");
                need('port', 'Le numéro de port est requis.');
                if (f.port && !/^\d{1,5}$/.test(String(f.port).trim())) e.port = ['Le port doit être un nombre.'];
                if (f.auth !== 'none') needSecret('mail_password', 'password', 'Le mot de passe est requis.');
            } else if (f.driver === 'smtp-gmail') {
                needSecret('mail_password', 'password', 'Le mot de passe d’application est requis.');
            } else if (this.isOauth) {
                need('client_id', 'Le Client ID est requis.');
                needSecret('client_secret', 'client_secret', 'Le Client secret est requis.');
                needSecret('refresh_token', 'refresh_token', 'Le Refresh token est requis.');
                if (this.isOutlook) need('tenant_id', 'Le Tenant ID est requis.');
            }

            this.errors = e;
            return Object.keys(e).length === 0;
        },

        /** Ne transmet que les champs du pilote choisi ; les secrets vides sont omis (= conserver). */
        payload() {
            const f = this.form;
            if (!f.enabled) return { use_mail: 'false' };

            const p = { use_mail: 'true', driver: f.driver, mail_username: f.mail_username.trim() };
            const secret = (key) => { if (f[key]) p[key] = f[key]; };

            if (f.driver === 'smtp-custom') {
                Object.assign(p, {
                    host: f.host.trim(),
                    port: String(f.port).trim(),
                    encryption: f.encryption,
                    auth: f.auth,
                });
                secret('mail_password');
            } else if (f.driver === 'smtp-gmail') {
                secret('mail_password');
            } else {
                p.client_id = f.client_id.trim();
                secret('client_secret');
                secret('refresh_token');
                if (this.isOutlook) p.tenant_id = f.tenant_id.trim();
            }
            return p;
        },

        async save() {
            if (this.loading.save || !this.validate()) return;
            this.loading.save = true;
            try {
                const result = await client().request(ENDPOINT, { body: this.payload() });
                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }

                const f = this.form;
                const keep = (name, key) => !!f[key] || this.keepsSecret(name);
                this.state = {
                    enabled: f.enabled,
                    configured: f.enabled || this.state.configured,
                    // Les réglages ont changé : la vérification n'est plus valable tant qu'un test n'a pas réussi.
                    verified: !!result.state?.verified,
                    driver: f.enabled ? f.driver : this.state.driver,
                    secrets: f.enabled && f.driver !== this.state.driver
                        ? { password: !!f.mail_password, client_secret: !!f.client_secret, refresh_token: !!f.refresh_token }
                        : {
                            password: keep('password', 'mail_password'),
                            client_secret: keep('client_secret', 'client_secret'),
                            refresh_token: keep('refresh_token', 'refresh_token'),
                        },
                };
                Object.assign(f, { mail_password: '', client_secret: '', refresh_token: '' });
                this.errors = {};
                client().notify('info', result.message ?? 'Les réglages de messagerie ont été enregistrés.');
            } finally {
                this.loading.save = false;
            }
        },

        async disable() {
            if (this.loading.disable) return;
            const ok = await client().confirm(
                "Désactiver la messagerie ? Les e-mails (réinitialisation de mot de passe, notifications…) ne seront plus envoyés.",
                { type: 'warning', confirmText: 'Désactiver' },
            );
            if (!ok) return;

            this.loading.disable = true;
            try {
                const result = await client().request(`${ENDPOINT}/disable`);
                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }
                this.form.enabled = false;
                this.state.enabled = false;
                this.state.verified = false;
                this.errors = {};
                client().notify('info', result.message ?? 'La messagerie a été désactivée.');
            } finally {
                this.loading.disable = false;
            }
        },

        async sendTest() {
            const email = this.testEmail.trim();
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                this.errors = { ...this.errors, test_email: ["Saisissez une adresse e-mail valide."] };
                return;
            }
            const { test_email, ...rest } = this.errors;
            this.errors = rest;

            if (this.loading.test) return;
            this.loading.test = true;
            try {
                const result = await client().request(`${ENDPOINT}/test`, { body: { email } });
                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }
                this.state.verified = true;
                client().notify('info', result.message ?? `Un e-mail de test a été envoyé à ${email}.`);
            } finally {
                this.loading.test = false;
            }
        },
    });
});