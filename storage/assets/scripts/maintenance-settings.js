/**
 * Store Alpine « maintenance » : mode maintenance, migrations, seeders,
 * procédures MySQL, diagnostic et réinstallation (totale ou partielle).
 * Dépend de settings-client.js.
 *
 *   POST /dashboard/settings/maintenance/mode         { enabled, message, title, duration, retry, allowed }
 *   POST /dashboard/settings/maintenance/migrate
 *   POST /dashboard/settings/maintenance/seed
 *   POST /dashboard/settings/maintenance/procedures
 *   POST /dashboard/settings/maintenance/diagnostics
 *   POST /dashboard/settings/maintenance/reset        { step, password, confirmation, independent_services }
 */
document.addEventListener('alpine:init', () => {
    const ENDPOINT = '/dashboard/settings/maintenance';
    const client = () => window.SettingsClient;

    const DEFAULT_RETRY = 60;

    Alpine.store('maintenance', {
        mode: { enabled: false, message: '', title: '', duration: 0, retry: DEFAULT_RETRY, allowed: '' },
        /** Mode actuellement enregistré (le formulaire peut en différer). */
        state: { enabled: false },
        /** Durées proposées, en minutes (0 = indéterminée). */
        durations: [
            { value: 0, label: 'Indéterminée' },
            { value: 15, label: '15 min' },
            { value: 30, label: '30 min' },
            { value: 60, label: '1 h' },
            { value: 120, label: '2 h' },
            { value: 360, label: '6 h' },
            { value: 1440, label: '24 h' },
        ],
        steps: [],
        checks: [],
        install: { installed: false, db_driver: '', db_enabled: false },
        phrase: 'REINSTALLER',

        redo: { step: '', password: '', confirmation: '', independent_services: false },
        errors: {},
        loading: { mode: false, migrate: false, seed: false, procedures: false, diagnostics: false, redo: false },
        /** Résultat de la dernière action de base de données. */
        lastRun: null,

        // --- Dérivés -------------------------------------------------------
        get selectedStep() {
            return this.steps.find((s) => s.key === this.redo.step) ?? null;
        },
        get needsPhrase() {
            return !!this.selectedStep && this.selectedStep.risk !== 'safe';
        },
        get isMysql() {
            return this.install.db_driver === 'mysql';
        },
        get failedChecks() {
            return this.checks.filter((c) => c.ok === false).length;
        },

        riskLabel(risk) {
            return { safe: 'Aucune perte de données', truncate: 'Tables vidées', destructive: 'Tables supprimées' }[risk] ?? '';
        },
        stepLabel(key) {
            return this.steps.find((s) => s.key === key)?.label ?? key;
        },

        // --- Cycle de vie --------------------------------------------------
        hydrate(initial) {
            const m = initial.maintenance ?? {};
            const allowed = Array.isArray(m.allowed) ? m.allowed.join(', ') : String(m.allowed ?? '');
            const duration = Number.parseInt(m.duration ?? 0, 10);
            const retry = Number.parseInt(m.retry ?? DEFAULT_RETRY, 10);

            this.mode = {
                enabled: !!m.enabled,
                message: String(m.message ?? ''),
                title: String(m.title ?? ''),
                // Valeur absente de la liste (ex. durée restante) : repli sur « indéterminée ».
                duration: this.durations.some((d) => d.value === duration) ? duration : 0,
                retry: Number.isFinite(retry) && retry > 0 ? retry : DEFAULT_RETRY,
                allowed,
            };
            this.state = { enabled: this.mode.enabled };
            this.steps = Array.isArray(initial.steps) ? initial.steps : [];
            this.checks = Array.isArray(initial.checks) ? initial.checks : [];
            this.install = { ...this.install, ...(initial.install ?? {}) };
            if (initial.confirm_phrase) this.phrase = String(initial.confirm_phrase);
        },

        // --- Mode maintenance ---------------------------------------------
        async saveMode() {
            if (this.loading.mode) return;
            this.errors = {};

            if (this.mode.enabled && !this.state.enabled) {
                const ok = await client().confirm(
                    'Activer le mode maintenance ? Les visiteurs verront le message de maintenance.',
                    { type: 'warning', confirmText: 'Activer' },
                );
                if (!ok) return;
            }

            this.loading.mode = true;
            try {
                const result = await client().request(`${ENDPOINT}/mode`, {
                    body: {
                        enabled: this.mode.enabled ? 'true' : 'false',
                        message: this.mode.message.trim(),
                        title: this.mode.title.trim(),
                        duration: Number(this.mode.duration) || 0,
                        retry: Number(this.mode.retry) || DEFAULT_RETRY,
                        allowed: this.mode.allowed.trim(),
                    },
                });
                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }
                this.state.enabled = this.mode.enabled;
                client().notify('info', result.message ?? 'Le mode maintenance a été mis à jour.');
            } finally {
                this.loading.mode = false;
            }
        },

        // --- Actions de base de données -----------------------------------
        async run(key, title, confirmMessage) {
            if (this.loading[key]) return;

            if (confirmMessage) {
                const ok = await client().confirm(confirmMessage, { type: 'warning', confirmText: 'Lancer' });
                if (!ok) return;
            }

            this.loading[key] = true;
            try {
                const result = await client().request(`${ENDPOINT}/${key}`, { body: {} });
                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    this.lastRun = { ok: false, title, message: this.firstError(result), items: [] };
                    return;
                }
                this.lastRun = { ok: true, title, message: result.message ?? '', items: result.items ?? [] };
                client().notify('info', result.message ?? `${title} : terminé.`);
            } finally {
                this.loading[key] = false;
            }
        },

        migrate() {
            return this.run('migrate', 'Migrations');
        },
        seed() {
            return this.run(
                'seed',
                'Seeders',
                "Relancer les seeders ? Ils ne sont pas forcément idempotents : des données de référence peuvent être dupliquées ou écrasées.",
            );
        },
        procedures() {
            return this.run('procedures', 'Procédures de maintenance');
        },

        firstError(result) {
            const errors = client().normalizeErrors(result.errors);
            return Object.values(errors).flat()[0] ?? result.message ?? "L'opération a échoué.";
        },

        // --- Diagnostic ----------------------------------------------------
        async refreshDiagnostics() {
            if (this.loading.diagnostics) return;
            this.loading.diagnostics = true;
            try {
                const result = await client().request(`${ENDPOINT}/diagnostics`, { body: {} });
                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }
                this.checks = Array.isArray(result.checks) ? result.checks : this.checks;
            } finally {
                this.loading.diagnostics = false;
            }
        },

        // --- Réinstallation -----------------------------------------------
        async redoInstall() {
            if (this.loading.redo) return;

            const step = this.selectedStep;
            const e = {};
            if (!step) e.step = ['Choisissez une étape.'];
            if (!this.redo.password) e.password = ['Votre mot de passe est requis.'];
            if (step && this.needsPhrase && this.redo.confirmation.trim() !== this.phrase) {
                e.confirmation = [`Saisissez exactement « ${this.phrase} ».`];
            }
            this.errors = e;
            if (Object.keys(e).length) return;

            const confirmMsg = step.risk === 'destructive' || step.risk === 'truncate'
                ? `Supprimer les services installables ? Les services sous services/ seront supprimés.`
                : '';

            const ok = await client().confirm(
                `Rejouer l'installation à partir de « ${step.label} » ? Étapes concernées : ${step.effective.map((k) => this.stepLabel(k)).join(', ')}. ${this.riskLabel(step.risk)}. ${confirmMsg}`,
                { type: 'danger', confirmText: 'Réinitialiser' },
            );
            if (!ok) return;

            this.loading.redo = true;
            try {
                const result = await client().request(`${ENDPOINT}/reset`, {
                    body: {
                        step: step.key,
                        password: this.redo.password,
                        confirmation: this.redo.confirmation.trim(),
                        independent_services: this.redo.independent_services ? 'remove' : 'keep',
                    },
                });
                this.redo.password = '';
                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }
                client().notify('info', result.message ?? "L'installation a été réinitialisée.");
                window.location.assign(result.redirect ?? '/install');
            } finally {
                this.loading.redo = false;
            }
        },
    });
});