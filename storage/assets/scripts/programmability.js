document.addEventListener('alpine:init', () => {
    Alpine.data('programmabilityDashboard', () => ({
        procedures: [],
        events: [],
        schedulerStatus: 'UNKNOWN',
        supported: false,
        csrf: '',
        base: '',
        loading: false,
        busy: false,
        error: '',
        message: '',
        resultText: '',
        procedureEditorOpen: false,
        eventEditorOpen: false,
        procedureForm: { mode: 'create', name: '', signature: '', body: '' },
        eventForm: { mode: 'create', name: '', schedule: '', body: '', enabled: true },

        initialize(element) {
            this.procedures = JSON.parse(element.dataset.procedures || '[]');
            this.events = JSON.parse(element.dataset.events || '[]');
            this.schedulerStatus = element.dataset.schedulerStatus || 'UNKNOWN';
            this.supported = element.dataset.supported === 'true';
            this.csrf = element.dataset.csrf || '';
            this.base = element.dataset.base || '';
        },

        inputType(dataType) {
            return /^(tinyint|smallint|mediumint|int|integer|bigint|decimal|numeric|float|double|real)(\b|[ (])/i.test(dataType)
                ? 'number'
                : 'text';
        },

        schedule(event) {
            if (event.execute_at) return 'Une fois : ' + event.execute_at;
            if (event.interval_value && event.interval_field) {
                return 'Répétition : chaque ' + event.interval_value + ' ' + event.interval_field;
            }
            return 'Planification non précisée';
        },

        eventStatusLabel(status) {
            return ({
                ENABLED: 'Activé',
                DISABLED: 'Désactivé',
                SLAVESIDE_DISABLED: 'Désactivé sur réplica',
            })[status] || status;
        },

        schedulerStatusLabel() {
            return ({
                ON: 'En marche',
                OFF: 'À l’arrêt',
                DISABLED: 'Désactivé par le serveur',
                UNKNOWN: 'Inconnu',
            })[this.schedulerStatus] || this.schedulerStatus;
        },

        async refresh() {
            this.loading = true;
            this.error = '';
            try {
                const response = await fetch(this.base + '/data', {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                const body = await response.json();
                if (!response.ok || !body.success) throw new Error(body.message || 'Impossible de charger les objets SQL.');
                this.procedures = body.procedures;
                this.events = body.events;
                this.schedulerStatus = body.schedulerStatus;
            } catch (error) {
                this.error = error.message || 'Impossible de charger les objets SQL.';
            } finally {
                this.loading = false;
            }
        },

        async runProcedure(formEvent, procedure) {
            const bindings = {};
            for (const [name, value] of new FormData(formEvent.currentTarget).entries()) {
                bindings[name] = value;
            }
            const response = await this.perform('run-procedure', procedure.name, { bindings });
            if (response?.success) {
                this.resultText = JSON.stringify(response.result || [], null, 2);
            }
        },

        beginProcedureCreate() {
            this.closeEditors();
            this.procedureForm = { mode: 'create', name: '', signature: '', body: '' };
            this.procedureEditorOpen = true;
        },

        beginProcedureEdit(procedure) {
            if (!procedure.can_edit) return;
            this.closeEditors();
            this.procedureForm = {
                mode: 'edit',
                name: procedure.name,
                signature: procedure.signature || '',
                body: procedure.body || '',
            };
            this.procedureEditorOpen = true;
        },

        async saveProcedure() {
            const form = { ...this.procedureForm };
            const action = form.mode === 'create' ? 'create-procedure' : 'update-procedure';
            const response = await this.perform(action, form.name, {
                signature: form.signature,
                body: form.body,
            });
            if (response?.success) this.closeEditors();
        },

        beginEventCreate() {
            this.closeEditors();
            this.eventForm = { mode: 'create', name: '', schedule: '', body: '', enabled: true };
            this.eventEditorOpen = true;
        },

        beginEventEdit(event) {
            if (!event.can_edit) return;
            this.closeEditors();
            this.eventForm = {
                mode: 'edit',
                name: event.name,
                schedule: event.schedule || '',
                body: event.body || '',
                enabled: event.status === 'ENABLED',
            };
            this.eventEditorOpen = true;
        },

        async saveEvent() {
            const form = { ...this.eventForm };
            const action = form.mode === 'create' ? 'create-event' : 'update-event';
            const response = await this.perform(action, form.name, {
                schedule: form.schedule,
                body: form.body,
                enabled: form.enabled,
            });
            if (response?.success) this.closeEditors();
        },

        closeEditors() {
            this.procedureEditorOpen = false;
            this.eventEditorOpen = false;
        },

        async dropProcedure(name) {
            if (window.confirm('Supprimer définitivement la procédure « ' + name + ' » ?')) {
                await this.perform('drop-procedure', name);
            }
        },

        async setEvent(event, enabled) {
            await this.perform(enabled ? 'enable-event' : 'disable-event', event.name);
        },

        async dropEvent(name) {
            if (window.confirm('Supprimer définitivement l’événement « ' + name + ' » ?')) {
                await this.perform('drop-event', name);
            }
        },

        async perform(action, name, extra = {}) {
            this.busy = true;
            this.error = '';
            this.message = '';
            if (action !== 'run-procedure') this.resultText = '';
            try {
                const response = await fetch(this.base + '/action', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrf,
                    },
                    body: JSON.stringify({ action, name, ...extra }),
                });
                const body = await response.json();
                if (!response.ok || !body.success) throw new Error(body.message || 'L’opération a échoué.');
                this.procedures = body.procedures;
                this.events = body.events;
                this.schedulerStatus = body.schedulerStatus;
                this.message = body.message || 'Opération effectuée.';
                return body;
            } catch (error) {
                this.error = error.message || 'L’opération a échoué.';
                return null;
            } finally {
                this.busy = false;
            }
        },
    }));
});
