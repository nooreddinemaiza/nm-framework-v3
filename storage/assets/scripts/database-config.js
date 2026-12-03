/**
 * Store Alpine « database » : connexion à la base de données.
 * Dépend de settings-client.js.
 *
 * Endpoints (à adapter à vos routes) :
 *   POST /dashboard/settings/database       teste, prépare la nouvelle base puis enregistre
 *   POST /dashboard/settings/database/test  teste sans enregistrer
 *
 * Le mot de passe n'est jamais renvoyé par le serveur (indicateur has_password
 * uniquement). Vide = « conserver », tant que TOUTE la destination (pilote,
 * hôte, port, base, utilisateur) est inchangée : sinon il doit être ressaisi,
 * pour ne pas envoyer l'ancien mot de passe vers une autre cible.
 *
 * Parcours en deux temps quand la destination change :
 *   1. « form »   : saisie des paramètres ;
 *   2. « choice » : que faire des données (transférer / réinitialiser / reprendre).
 */
document.addEventListener('alpine:init', () => {
    const ENDPOINT = '/dashboard/settings/database';
    const client = () => window.SettingsClient;
    const DEFAULT_PORTS = { mysql: '3306', pgsql: '5432' };

    Alpine.store('database', {
        drivers: { mysql: 'MySQL', pgsql: 'PostgreSQL', sqlite: 'SQLite' },

        form: {
            driver: 'mysql',
            host: '127.0.0.1',
            port: '3306',
            database: '',
            username: '',
            password: '',
            admin_password: '',
        },
        /** Connexion actuellement enregistrée (sert à détecter un changement de destination). */
        stored: { driver: '', host: '', port: '', database: '', username: '' },
        errors: {},
        state: { configured: false, driver: '', hasPassword: false, reachable: null },
        loading: { save: false, test: false },
        testResult: null,

        /** 'form' | 'choice' */
        step: 'form',
        /** 'transfer' | 'fresh' | 'keep' */
        strategy: 'transfer',
        reseed: false,

        // --- Dérivés -------------------------------------------------------
        get status() {
            if (!this.state.configured) return 'unconfigured';
            return this.state.reachable === false ? 'unreachable' : 'online';
        },
        get driverLabel() {
            return this.drivers[this.state.driver] ?? '—';
        },
        get isSqlite() {
            return this.form.driver === 'sqlite';
        },
        /** La destination diffère-t-elle de la connexion enregistrée ? (SQLite : seul le pilote compte.) */
        get targetChanged() {
            const f = this.form;
            const s = this.stored;
            if (f.driver !== s.driver) return true;
            if (f.driver === 'sqlite') return false;
            return f.host.trim() !== s.host
                || String(f.port).trim() !== s.port
                || f.database.trim() !== s.database
                || f.username.trim() !== s.username;
        },
        get needsChoice() {
            return this.state.configured && this.targetChanged;
        },
        get keepsPassword() {
            return this.state.configured && this.state.hasPassword && !this.targetChanged;
        },
        get submitLabel() {
            if (this.step === 'choice') return 'Appliquer';
            return this.needsChoice ? 'Continuer' : 'Enregistrer';
        },

        // --- Cycle de vie --------------------------------------------------
        hydrate(initial) {
            for (const key of ['driver', 'host', 'port', 'database', 'username']) {
                if (initial[key] !== undefined && initial[key] !== null && initial[key] !== '') {
                    this.form[key] = String(initial[key]);
                }
            }
            this.remember();
            this.state = {
                configured: !!initial.configured,
                driver: initial.configured ? this.form.driver : '',
                hasPassword: !!initial.has_password,
                reachable: initial.reachable ?? null,
            };
        },

        remember() {
            const f = this.form;
            this.stored = {
                driver: f.driver,
                host: f.host.trim(),
                port: String(f.port).trim(),
                database: f.database.trim(),
                username: f.username.trim(),
            };
        },

        /** Passer d'un pilote à l'autre remplace le port par défaut, sans écraser un port personnalisé. */
        onDriverChange() {
            const port = String(this.form.port).trim();
            if (port === '' || Object.values(DEFAULT_PORTS).includes(port)) {
                this.form.port = DEFAULT_PORTS[this.form.driver] ?? '';
            }
            this.onEdit();
        },

        /** Toute modification des champs invalide le résultat du test et ramène à la saisie. */
        onEdit() {
            this.testResult = null;
            this.step = 'form';
        },

        backToForm() {
            this.step = 'form';
            delete this.errors.strategy;
        },

        validate(final = false) {
            const f = this.form;
            const e = {};
            this.errors = {};

            if (final && !f.admin_password) {
                e.admin_password = ['Votre mot de passe est requis pour confirmer.'];
            }

            if (!this.isSqlite) {
                const need = (key, message) => {
                    if (!String(f[key] ?? '').trim()) e[key] = [message];
                };
                need('host', "L'adresse de la base de données est requise.");
                need('port', 'Le port est requis.');
                if (f.port && !/^\d{1,5}$/.test(String(f.port).trim())) e.port = ['Le port doit être un nombre.'];
                need('database', 'Le nom de la base de données est requis.');
                need('username', "Le nom d'utilisateur est requis.");
                if (!f.password && !this.keepsPassword) e.password = ['Le mot de passe est requis.'];
            }

            this.errors = e;
            return Object.keys(e).length === 0;
        },

        payload() {
            const f = this.form;
            const p = this.isSqlite
                ? { use_database: 'true', driver: 'sqlite' }
                : {
                    use_database: 'true',
                    driver: f.driver,
                    host: f.host.trim(),
                    port: String(f.port).trim(),
                    database: f.database.trim(),
                    username: f.username.trim(),
                };
            if (!this.isSqlite && f.password) p.password = f.password;

            if (this.needsChoice) {
                p.strategy = this.strategy;
                p.reseed = this.strategy === 'transfer' && this.reseed ? 'true' : 'false';
            }
            return p;
        },

        confirmMessage() {
            if (!this.needsChoice) {
                return "Modifier la connexion affecte toute l'application. Continuer ?";
            }
            return {
                transfer: "Les migrations seront exécutées sur la nouvelle base, puis les comptes, rôles et données initiales y seront copiés. L'ancienne base n'est pas modifiée. Continuer ?",
                fresh: "La nouvelle base sera initialisée (migrations et seeders) SANS vos comptes : vous devrez recréer l'administrateur et serez déconnecté. L'ancienne base n'est pas modifiée. Continuer ?",
                keep: "La nouvelle base sera utilisée telle quelle ; elle doit déjà contenir le schéma de l'application. Continuer ?",
            }[this.strategy];
        },

        async test() {
            if (this.loading.test || !this.validate()) return;
            this.loading.test = true;
            this.testResult = null;
            try {
                const result = await client().request(`${ENDPOINT}/test`, { body: this.payload() });
                if (result.aborted) return;
                if (!result.success) {
                    client().fail(result, this);
                    this.testResult = { ok: false, message: 'La connexion a échoué.' };
                    return;
                }
                this.testResult = { ok: true, message: result.message ?? 'Connexion réussie.' };
            } finally {
                this.loading.test = false;
            }
        },

        async save() {
            // Étape finale = pas de passage vers l'écran de choix à venir.
            const final = !(this.needsChoice && this.step === 'form');
            if (this.loading.save || !this.validate(final)) return;

            if (!final) {
                this.step = 'choice';
                return;
            }

            const ok = await client().confirm(this.confirmMessage(), {
                type: 'warning',
                confirmText: this.needsChoice ? 'Appliquer' : 'Enregistrer',
            });
            if (!ok) return;

            this.loading.save = true;
            try {
                const body = { ...this.payload(), admin_password: this.form.admin_password };
                const result = await client().request(ENDPOINT, { body });
                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }

                this.form.admin_password = ''; // ne jamais le garder en mémoire

                if (result.redirect) {
                    client().notify('info', result.message);
                    setTimeout(() => window.location.assign(result.redirect), 1500);
                    return;
                }
                const f = this.form;
                this.state = {
                    configured: true,
                    driver: f.driver,
                    hasPassword: this.isSqlite ? false : (!!f.password || this.keepsPassword),
                    reachable: true, // l'enregistrement n'aboutit qu'après un test de connexion réussi
                };
                this.remember();
                f.password = '';
                this.errors = {};
                this.testResult = null;
                this.step = 'form';
                client().notify('info', result.message ?? 'La connexion à la base de données a été enregistrée.');
            } finally {
                this.loading.save = false;
            }
        },
    });
});