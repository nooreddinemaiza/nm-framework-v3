document.addEventListener('alpine:init', () => {
    Alpine.store('realtimeChannelRules', {
        list: [],
        channels: [],
        editorOpen: false,
        submitting: false,
        form: {},
        _channelsRequest: null,
        _listRequest: null,

        initialize(element) {
            this.list = JSON.parse(element.dataset.rules || '[]');
            this.resetForm();
        },
        resetForm() {
            this.form = {
                id: null, name: '', pattern: '', channel: '', motif: '',
                action: 'subscribe', effect: 'allow',
                subject_type: 'any', subject_value: '', subject_param: '',
                auto_subscribe: false, enabled: true,
            };
        },
        async openNew() {
            this.resetForm();
            await this.getChannels();
            this.editorOpen = true;
        },
        async openEdit(rule) {
            await this.getChannels();
            const [prefix, ...rest] = (rule.pattern || '').split('.');
            this.form = {
                id: Number(rule.id),
                name: rule.name || '',
                pattern: rule.pattern || '',
                channel: prefix || '',
                motif: rest.join('.') || '',
                action: rule.action || 'subscribe',
                effect: rule.effect || 'allow',
                subject_type: rule.subject_type || 'any',
                subject_value: rule.subject_value || '',
                subject_param: rule.subject_param || '',
                auto_subscribe: Number(rule.auto_subscribe) === 1,
                enabled: Number(rule.enabled) === 1,
            };
            this.editorOpen = true;
        },
        async getChannels() {
            if (this._channelsRequest) this._channelsRequest.abort();
            const controller = new AbortController();
            this._channelsRequest = controller;
            try {
                const result = await api.get('/dashboard/realtime/channels/slugs', { signal: controller.signal });
                if (!result.success) {
                    this.showError(result.errors || 'Impossible de charger les canaux.');
                    return;
                }
                this.channels = result.data || [];
            } catch (error) {
                if (error.code === 'ABORTED') return;
                if (error.code === 'SESSION_EXPIRED') return;
                this.showError(error.message || 'Erreur de connexion.');
            } finally {
                if (this._channelsRequest === controller) this._channelsRequest = null;
            }
        },
        async save() {
            const formElement = document.getElementById('channel-rule-editor-form');
            if (!formElement || !formElement.reportValidity() || this.submitting) return;
            if (!this.form.motif.trim()) {
                this.showError('Veuillez remplir le motif du canal.');
                return;
            }
            if (!this.channels.some(item => item.slug === this.form.channel)) {
                this.showError('Veuillez sélectionner un canal valide depuis la liste.');
                return;
            }
            this.submitting = true;
            try {
                const payload = {
                    name: this.form.name.trim(),
                    channel: this.form.channel,
                    motif: this.form.motif,
                    action: this.form.action,
                    effect: this.form.effect,
                    subject_type: this.form.subject_type,
                    subject_value: this.form.subject_value.trim(),
                    subject_param: this.form.subject_param.trim(),
                    auto_subscribe: this.form.auto_subscribe,
                    enabled: this.form.enabled,
                };
                if (this.form.id !== null) payload.id = this.form.id;

                const result = await api.post('/dashboard/realtime/channel-rules/save', payload);
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible d’enregistrer la règle.');
                    return;
                }
                this.editorOpen = false;
                Toaster.success(result.message || 'Règle enregistrée.');
                await this.load();
            } catch (error) {
                if (error.code === 'ABORTED' || error.code === 'SESSION_EXPIRED') return;
                this.showError(error.data?.errors ?? error.message);
            } finally {
                this.submitting = false;
            }
        },
        async load() {
            if (this._listRequest) this._listRequest.abort();
            const controller = new AbortController();
            this._listRequest = controller;
            try {
                const result = await api.get('/dashboard/realtime/channel-rules', { signal: controller.signal });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de charger les règles.');
                    return;
                }
                this.list = result.data || [];
            } catch (error) {
                if (error.code === 'ABORTED' || error.code === 'SESSION_EXPIRED') return;
                this.showError(error.data?.errors ?? error.message);
            } finally {
                if (this._listRequest === controller) this._listRequest = null;
            }
        },
        async remove(rule) {
            const confirmed = await Toaster.confirm(
                `Supprimer définitivement la règle « ${rule.name} » ?`,
                { type: 'danger', title: 'Suppression définitive', confirmText: 'Supprimer', cancelText: 'Annuler' }
            );
            if (!confirmed || this.submitting) return;
            this.submitting = true;
            try {
                const result = await api.post('/dashboard/realtime/channel-rules/delete', { id: Number(rule.id) });
                if (!result.success) {
                    this.showError(result.errors || result.error || 'Impossible de supprimer la règle.');
                    return;
                }
                Toaster.success(result.message || 'Règle supprimée.');
                await this.load();
            } catch (error) {
                if (error.code === 'ABORTED' || error.code === 'SESSION_EXPIRED') return;
                this.showError(error.data?.errors ?? error.message);
            } finally {
                this.submitting = false;
            }
        },
        showError(errorsOrError) {
            const errors = errorsOrError?.data?.errors ?? errorsOrError;
            const message = Array.isArray(errors)
                ? errors.map((item) => typeof item === 'string' ? item : Object.values(item || {}).join(' ')).join(' ')
                : (errors && typeof errors === 'object')
                    ? Object.values(errors).join(' ')
                    : String(errors);
            Toaster.warning(message || 'Une erreur est survenue.');
        },
    });
});