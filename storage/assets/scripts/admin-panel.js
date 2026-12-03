/**
 * Panneau d'administration générique (Alpine store « adminPanel »).
 * Le serveur décrit chaque ressource (colonnes, champs, droits) via GET /meta :
 * ce script ne contient aucune connaissance d'un modèle en particulier.
 */
document.addEventListener('alpine:init', () => {
    Alpine.store('adminPanel', {
        // --- Contexte ---------------------------------------------------------------------------
        base: '',
        csrf: '',
        resources: [],
        current: null,
        meta: null,
        // --- Rechercher / remplacer ---
        frOpen: false,
        fr: { field: '', find: '', replace: '', case_sensitive: false, scope: 'selection', report: null },
        frBusy: false,

        // --- Fusion ---
        mergeOpen: false,
        merge: { target: null, report: null },
        mergeBusy: false,
        // --- Liste ------------------------------------------------------------------------------
        rows: [],
        pagination: { total: 0, per_page: 15, current_page: 1, last_page: 1, from: null, to: null },
        loading: false,
        query: { search: '', sort: '', trashed: '', scope: '', filters: {}, page: 1, per_page: 15 },
        selected: [],
        hiddenCols: [],

        // --- Filtres avancés ----------------------------------------------------------------------
        filtersOpen: false,
        filterList: [],
        filterDraft: { key: '', op: '', value: '', value2: '' },
        operatorLabels: {
            eq: 'est égal à', ne: 'est différent de', gt: '>', gte: '≥', lt: '<', lte: '≤',
            like: 'contient', not_like: 'ne contient pas', in: 'parmi (a, b, c)', not_in: 'hors de (a, b, c)',
            between: 'entre', null: 'est vide',
        },

        // --- Modification groupée / relations / conflit -------------------------------------------
        bulkField: '',
        bulkValue: '',
        relState: {},
        editingVersion: '',
        conflict: null,
        stopLoading: false,
        // --- Export / import / historique ---------------------------------------------------------
        exportOpen: false,
        exportOpts: { format: 'csv', excel: true, labels: true },
        exportBusy: false,
        importOpen: false,
        importState: { name: '', content: '', atomic: true, report: null, message: '' },
        importBusy: false,
        historyOpen: false,
        historyRows: [],
        historyMeta: { total: 0, per_page: 10, current_page: 1, last_page: 1, from: null, to: null },
        historyLabels: {},
        historyTitle: '',
        historyId: null,
        historyLoading: false,

        // --- Formulaire -------------------------------------------------------------------------
        formOpen: false,
        editingId: null,
        form: {},
        formErrors: {},
        formMessage: '',
        saving: false,

        // --- Confirmation générique -------------------------------------------------------------
        confirmOpen: false,
        confirmState: { title: '', text: '', label: 'Confirmer', danger: true, run: null },
        confirming: false,

        // --- Statistiques -----------------------------------------------------------------------
        statsOpen: false,
        stats: null,
        statsLoading: false,
        statsTab: 'overview', // overview | timeline | quality
        statsOpts: { by: '', limit: 10, period: 'day', from: '', to: '', metric: '', trashed: '', growth_days: 30, duplicates: '' },

        // --- Purge / seed -----------------------------------------------------------------------
        purgeOpen: false,
        purge: { action: 'older_than', days: 90, keep: 1000, confirm: '' },
        purgeResult: '',
        purgeBusy: false,
        seedOpen: false,
        seed: { count: 10 },
        seedBusy: false,

        // --- Notification -----------------------------------------------------------------------
        toast: null,
        toastTimer: null,

        // =====================================================================================
        // Initialisation
        // =====================================================================================

        async initialize(el) {
            try {
                this.resources = JSON.parse(el.dataset.resources || '[]');
            } catch (e) {
                this.resources = [];
            }
            // this.csrf = el.dataset.csrf || '';  ← supprimé : le client gère le CSRF
            this.base = (el.dataset.base || '').replace(/\/+$/, '');

            const wanted = el.dataset.initial || '';
            const first = this.resources.find((r) => r.slug === wanted) || this.resources[0];

            if (first) {
                await this.select(first.slug);
            }
        },

        // =====================================================================================
        // Réseau
        // =====================================================================================

        appendParams(params, data, prefix = '') {
            Object.entries(data).forEach(([key, value]) => {
                if (value === null || value === undefined || value === '') {
                    return;
                }
                const name = prefix ? `${prefix}[${key}]` : key;
                if (typeof value === 'object') {
                    this.appendParams(params, value, name);
                } else {
                    params.append(name, String(value));
                }
            });
        },

        /**
         * Wrapper local : uniformise l'appel au client api-client.
         *
         * - Transmet responseType ('json' | 'blob' | 'text') pour gérer l'export.
         * - Normalise en { ok, status, body } pour compat avec le reste du store.
         * - Le client gère : CSRF, retry, session expired (dédup 2s), abort, timeout.
         */
        async request(method, path, payload = null, { responseType = 'json' } = {}) {
            const full = `${this.base}/${String(path).replace(/^\/+/, '')}`;
            const hasBody = method !== 'GET' && method !== 'HEAD';

            try {
                const data = await api.request(method, full, {
                    params: method === 'GET' ? (payload || {}) : undefined,
                    body: hasBody ? (payload || {}) : undefined,
                    responseType,
                });

                // Cas spécial export : le corps est un Blob, pas de contrat { success, data }.
                if (responseType === 'blob') {
                    return { ok: true, status: 200, body: data, headers: null };
                }
                return { ok: true, status: 200, body: data };

            } catch (e) {
                // SESSION_EXPIRED : déjà notifiée par le client (dédup). On pose juste un flag.
                if (e.code === 'SESSION_EXPIRED') {
                    this.stopLoading = true;
                }
                // ABORTED : requête remplacée par une plus récente. On renvoie un échec silencieux.
                if (e.code === 'ABORTED') {
                    return { ok: false, status: 0, body: { message: '', errors: {}, aborted: true } };
                }

                const status = e.status || 0;
                const body = e.data || { message: e.message || 'Erreur réseau.', errors: {} };
                return { ok: false, status, body, notified: Boolean(e.notified) };
            }
        },

        notifyRequestError(res, fallback, type = 'warning') {
            if (!res.notified) Toaster[type](Toaster.format(res.body) || fallback);
        },

        notify(message, type = 'success') {
            this.toast = { message, type };
            clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(() => (this.toast = null), 4500);
        },

        // =====================================================================================
        // Ressource courante
        // =====================================================================================

        async select(slug) {
            this.current = slug;
            this.meta = null;
            this.rows = [];
            this.selected = [];
            this.query = { search: '', sort: '', trashed: '', scope: '', filters: {}, page: 1, per_page: 15 };
            this.filterList = [];
            this.filterDraft = { key: '', op: '', value: '', value2: '' };
            this.bulkField = '';
            this.bulkValue = '';

            const res = await this.request('GET', 'meta', { resource: slug });
            if (!res.ok) {
                this.notifyRequestError(res, 'Ressource indisponible.');
                return;
            }

            this.meta = res.body.meta;
            this.loadColumns();
            await this.load();
        },

        async load() {
            if (!this.current) return;
            this.loading = true;

            const res = await this.request('GET', 'list', { resource: this.current, ...this.query });
            this.loading = false;

            if (!res.ok) {
                // Plus besoin de tester res.body.sessionExpired : le client l'a déjà signalé.
                this.notifyRequestError(res, 'Chargement impossible.');
                return;
            }

            this.rows = res.body.data || [];
            this.pagination = res.body.meta || this.pagination;
            const ids = this.rows.map((r) => r[this.meta.primary_key]);
            this.selected = this.selected.filter((id) => ids.includes(id));
        },

        applyFilters() {
            this.query.page = 1;
            return this.load();
        },

        goTo(page) {
            const target = Math.max(1, Math.min(page, this.pagination.last_page || 1));
            if (target !== this.query.page) {
                this.query.page = target;
                this.load();
            }
        },

        sortBy(key) {
            this.query.sort = this.query.sort === key ? `-${key}` : key;
            this.query.page = 1;
            this.load();
        },

        sortIcon(key) {
            if (this.query.sort === key) return 'fa-arrow-up';
            if (this.query.sort === `-${key}`) return 'fa-arrow-down';
            return 'fa-sort opacity-30';
        },

        // =====================================================================================
        // Droits et affichage
        // =====================================================================================

        can(action) {
            return !!(this.meta && this.meta.abilities && this.meta.abilities[action]);
        },

        get canTrash() {
            return !!(this.meta && this.meta.soft_deletes && (this.can('restore') || this.can('forceDelete')));
        },

        get canBulk() {
            return this.can('delete') || this.can('bulkUpdate') || (this.meta?.soft_deletes && (this.can('restore') || this.can('forceDelete')));
        },

        get pk() {
            return this.meta ? this.meta.primary_key : 'id';
        },

        field(name) {
            return this.meta ? this.meta.fields.find((f) => f.name === name) : null;
        },

        fmtDate(value, withTime) {
            const date = new Date(String(value).replace(' ', 'T'));
            if (Number.isNaN(date.getTime())) {
                return String(value);
            }
            return withTime ? date.toLocaleString('fr-FR') : date.toLocaleDateString('fr-FR');
        },
        display(row, col) {
            const value = row[col.key];
            if (value === null || value === undefined || value === '') {
                return '—';
            }
            switch (col.type) {
                case 'boolean':
                    return Number(value) ? 'Oui' : 'Non';
                case 'select': {
                    const option = (this.field(col.key)?.options || []).find((o) => o.value === String(value));
                    return option ? option.label : String(value);
                }
                case 'relation':
                    return row._labels?.[col.key] ?? String(value);
                case 'datetime':
                    return this.fmtDate(value, true);
                case 'date':
                    return this.fmtDate(value, false);
                default:
                    return String(value);
            }
        },

        // =====================================================================================
        // Sélection
        // =====================================================================================

        isSelected(id) {
            return this.selected.includes(id);
        },

        toggleRow(id) {
            this.selected = this.isSelected(id) ? this.selected.filter((x) => x !== id) : [...this.selected, id];
        },

        get allSelected() {
            return this.rows.length > 0 && this.rows.every((r) => this.isSelected(r[this.pk]));
        },

        toggleAll() {
            this.selected = this.allSelected ? [] : this.rows.map((r) => r[this.pk]);
        },

        // =====================================================================================
        // Formulaire création / édition
        // =====================================================================================

        get visibleFields() {
            if (!this.meta) return [];
            return this.meta.fields.filter((f) => this.editingId === null || !f.only_on_create);
        },

        toInput(type, value) {
            if (value === null || value === undefined) return '';
            const text = String(value);
            if (type === 'datetime') return text.replace(' ', 'T').slice(0, 16);
            if (type === 'date') return text.slice(0, 10);
            return text;
        },

        openCreate() {
            const form = {};
            this.meta.fields.forEach((f) => {
                if (f.type === 'boolean') form[f.name] = !!f.default;
                else form[f.name] = f.default === null || f.default === undefined ? '' : f.default;
            });
            this.editingId = null;
            this.editingVersion = '';
            this.conflict = null;
            this.form = form;
            this.formErrors = {};
            this.formMessage = '';
            this.prepareRelations(null);
            this.formOpen = true;
        },

        openEdit(row) {
            const form = {};
            this.meta.fields.forEach((f) => {
                const value = row[f.name];
                if (f.type === 'boolean') form[f.name] = Number(value) === 1 || value === true;
                else if (f.type === 'password') form[f.name] = '';
                else if (f.type === 'json') {
                    form[f.name] = value && typeof value === 'object' ? JSON.stringify(value, null, 2) : this.toInput('text', value);
                } else form[f.name] = this.toInput(f.type, value);
            });
            this.editingId = row[this.pk];
            this.editingVersion = row._version ?? '';
            this.conflict = null;
            this.form = form;
            this.formErrors = {};
            this.formMessage = '';
            this.prepareRelations(row);
            this.formOpen = true;
        },

        payload() {
            const data = {};
            this.visibleFields.forEach((f) => {
                let value = this.form[f.name];
                if (f.type === 'boolean') value = !!value;
                else if (f.type === 'datetime' && value) value = String(value).replace('T', ' ');
                data[f.name] = value === undefined || value === null ? '' : value;
            });
            if (this.editingId !== null && this.meta.optimistic_lock) {
                data._version = this.editingVersion;
            }
            return data;
        },

        async submit() {
            if (this.saving) return;
            this.saving = true;
            this.formErrors = {};
            this.formMessage = '';

            const res = await this.request('POST', 'save', {
                resource: this.current,
                id: this.editingId,
                data: this.payload(),
            });
            this.saving = false;

            if (!res.ok) {
                this.formErrors = res.body.errors || {};
                this.formMessage = res.body.message || 'Enregistrement impossible.';
                this.conflict = res.status === 409 ? { current: res.body.current ?? null } : null;
                return;
            }

            this.conflict = null;
            this.formOpen = false;
            Toaster.success(res.body.message || 'Enregistré.');
            await this.load();
        },

        // =====================================================================================
        // Confirmation + actions sur les lignes
        // =====================================================================================

        async ask({ title, text, label = 'Confirmer', danger = true, run }) {
            if (!run) { Toaster.warning('Aucune action est associée!'); return; }

            const confirmed = await Toaster.confirm(text, {
                type: danger == true ? 'danger' : 'warning', title: title ?? 'Confirmation',
                confirmText: label ?? 'Confirmer', cancelText: 'Annuler',
            });
            if (!confirmed) return;
            await run();
        },
        async act(path, payload, fallback) {
            const res = await this.request('POST', path, { resource: this.current, ...payload });
            if (!res.ok) {
                this.notifyRequestError(res, fallback, 'error');
                return false;
            }
            Toaster.success(res.body.message || 'Terminé.');
            await this.load();
            return true;
        },

        confirmDelete(row) {
            const soft = this.meta.soft_deletes;
            this.ask({
                title: soft ? 'Placer dans la corbeille ?' : 'Supprimer définitivement ?',
                text: `« ${row._title} » sera ${soft ? 'placé dans la corbeille (restaurable)' : 'supprimé définitivement'}.`,
                label: soft ? 'Mettre à la corbeille' : 'Supprimer',
                run: () => this.act('delete', { id: row[this.pk] }, 'Suppression impossible.'),
            });
        },

        confirmRestore(row) {
            this.ask({
                title: 'Restaurer ?',
                text: `« ${row._title} » sera de nouveau visible.`,
                label: 'Restaurer',
                danger: false,
                run: () => this.act('restore', { id: row[this.pk] }, 'Restauration impossible.'),
            });
        },

        confirmForceDelete(row) {
            this.ask({
                title: 'Supprimer définitivement ?',
                text: `« ${row._title} » sera effacé pour toujours. Cette action est irréversible.`,
                label: 'Supprimer définitivement',
                run: () => this.act('force-delete', { id: row[this.pk] }, 'Suppression définitive impossible.'),
            });
        },

        async confirmBulk(action) {
            const count = this.selected.length;
            if (count === 0) return;
            const labels = {
                delete: ['Supprimer la sélection ?', this.meta.soft_deletes ? 'placés dans la corbeille' : 'supprimés définitivement', 'Supprimer', true],
                restore: ['Restaurer la sélection ?', 'restaurés', 'Restaurer', false],
                force_delete: ['Supprimer définitivement la sélection ?', 'effacés pour toujours (irréversible)', 'Supprimer définitivement', true],
            };
            const entry = labels[action];
            if (!entry) {
                Toaster.warning('Action groupée inconnue.');
                return;
            }
            const [title, outcome, label, danger] = entry;


            this.ask({
                title,
                text: `${count} ligne(s) seront ${outcome}.`,
                label,
                danger,
                run: async () => {
                    const ok = await this.act('bulk', { action, ids: [...this.selected] }, 'Action groupée impossible.');
                    if (ok) this.selected = [];
                },
            });
        },
        // =====================================================================================
        // Rechercher / remplacer
        // =====================================================================================

        get frFields() {
            if (!this.meta) return [];
            return this.meta.fields.filter((f) => ['text', 'textarea', 'email'].includes(f.type) && !f.only_on_create);
        },

        openFindReplace() {
            this.fr = {
                field: this.frFields[0]?.name || '', find: '', replace: '', case_sensitive: false,
                scope: this.selected.length ? 'selection' : 'list', report: null
            };
            this.frOpen = true;
        },

        async runFindReplace(dryRun) {
            if (this.frBusy || !this.fr.field || !this.fr.find) return;
            this.frBusy = true;

            const payload = {
                resource: this.current, field: this.fr.field, find: this.fr.find, replace: this.fr.replace,
                case_sensitive: this.fr.case_sensitive, dry_run: dryRun,
            };
            if (this.fr.scope === 'selection') {
                payload.ids = [...this.selected];
            } else {
                Object.assign(payload, {
                    search: this.query.search, scope: this.query.scope,
                    trashed: this.query.trashed, filters: this.query.filters
                });
            }

            const res = await this.request('POST', 'find-replace', payload);
            this.frBusy = false;
            this.fr.report = res.ok ? res.body : { message: res.body.message || 'Remplacement impossible.', samples: [], failed: [] };

            if (!res.ok) { this.notifyRequestError(res, this.fr.report.message, 'error'); return; }
            if (!dryRun) {
                Toaster.success(res.body.message);
                this.frOpen = false;
                await this.load();
            }
        },

        // =====================================================================================
        // Fusion de doublons
        // =====================================================================================

        openMerge() {
            if (this.selected.length < 2) { Toaster.warning('Sélectionnez au moins 2 lignes à fusionner.'); return; }
            this.merge = { target: this.selected[0], report: null };
            this.mergeOpen = true;
        },

        async runMerge(dryRun) {
            if (this.mergeBusy || this.merge.target === null) return;
            this.mergeBusy = true;
            const res = await this.request('POST', 'merge', {
                resource: this.current, target: this.merge.target,
                ids: this.selected.filter((id) => id !== this.merge.target), dry_run: dryRun,
            });
            this.mergeBusy = false;

            this.merge.report = { message: res.body.message || (res.ok ? 'Terminé.' : 'Fusion impossible.'), filled: res.body.filled || [] };
            if (!res.ok) { this.notifyRequestError(res, this.merge.report.message, 'error'); return; }
            if (!dryRun) {
                Toaster.success(res.body.message);
                this.mergeOpen = false;
                this.selected = [];
                await this.load();
            }
        },

        // =====================================================================================
        // Retour arrière (depuis la fenêtre d'historique)
        // =====================================================================================

        canRevert(entry) {
            return this.can('revert') && ['updated', 'deleted'].includes(entry.action);
        },

        revertEntry(entry) {
            this.ask({
                title: 'Annuler cette opération ?',
                text: entry.action === 'deleted'
                    ? `« ${this.historyTitle} » sera restauré depuis la corbeille.`
                    : 'Les champs modifiés retrouveront leur valeur précédente.',
                label: 'Annuler l\'opération',
                danger: false,
                run: async () => {
                    const res = await this.request('POST', 'revert', { resource: this.current, id: this.historyId, entry: entry.id });
                    if (!res.ok) { this.notifyRequestError(res, 'Retour arrière impossible.', 'error'); return; }
                    Toaster.success(res.body.message);
                    await this.load();
                    await this.loadHistory(1);
                },
            });
        },
        // =====================================================================================
        // Colonnes affichées (mémorisées dans localStorage)
        // =====================================================================================

        get visibleColumns() {
            return (this.meta?.columns || []).filter((c) => !this.hiddenCols.includes(c.key));
        },

        loadColumns() {
            try {
                const raw = localStorage.getItem(this.meta.column_storage_key);
                const saved = raw ? JSON.parse(raw) : [];
                this.hiddenCols = Array.isArray(saved) ? saved.filter((k) => this.meta.columns.some((c) => c.key === k)) : [];
            } catch (e) {
                this.hiddenCols = [];
            }
        },

        toggleColumn(key) {
            const hidden = this.hiddenCols.includes(key);
            if (!hidden && this.visibleColumns.length <= 1) return;
            this.hiddenCols = hidden ? this.hiddenCols.filter((k) => k !== key) : [...this.hiddenCols, key];
            try {
                localStorage.setItem(this.meta.column_storage_key, JSON.stringify(this.hiddenCols));
            } catch (e) { /* stockage indisponible : choix non mémorisé */ }
        },

        // =====================================================================================
        // Scopes (onglets) et filtres avancés
        // =====================================================================================

        setScope(name) {
            this.query.scope = this.query.scope === name ? '' : name;
            return this.applyFilters();
        },

        get filterDescriptor() {
            return (this.meta?.filters || []).find((f) => f.key === this.filterDraft.key) || null;
        },

        onFilterKey() {
            const d = this.filterDescriptor;
            this.filterDraft = { key: this.filterDraft.key, op: d ? d.operators[0] : '', value: '', value2: '' };
        },

        addFilter() {
            const d = this.filterDraft;
            if (!d.key || !d.op) return;
            if (d.op !== 'null' && (d.value === '' || (d.op === 'between' && d.value2 === ''))) {
                Toaster.warning('Renseignez la valeur du filtre.');
                return;
            }
            this.filterList = [...this.filterList, { ...d }];
            this.filterDraft = { key: '', op: '', value: '', value2: '' };
            this.syncFilters();
        },

        removeFilter(index) {
            this.filterList = this.filterList.filter((_, i) => i !== index);
            this.syncFilters();
        },

        clearFilters() {
            this.filterList = [];
            this.query.scope = '';
            this.syncFilters();
        },

        syncFilters() {
            const out = {};
            this.filterList.forEach((f) => {
                let value;
                if (f.op === 'null') value = true;
                else if (f.op === 'in' || f.op === 'not_in') value = String(f.value).split(',').map((v) => v.trim()).filter(Boolean);
                else if (f.op === 'between') value = [f.value, f.value2];
                else value = f.value;
                out[f.key] = { ...(out[f.key] || {}), [f.op]: value };
            });
            this.query.filters = out;
            return this.applyFilters();
        },

        filterSummary(f) {
            const d = (this.meta?.filters || []).find((x) => x.key === f.key);
            const shown = (v) => {
                if (d?.type === 'boolean') return Number(v) ? 'Oui' : 'Non';
                const option = (d?.options || []).find((o) => o.value === String(v));
                return option ? option.label : v;
            };
            const op = this.operatorLabels[f.op] || f.op;
            if (f.op === 'null') return `${d?.label || f.key} ${op}`;
            if (f.op === 'between') return `${d?.label || f.key} ${op} ${f.value} et ${f.value2}`;
            return `${d?.label || f.key} ${op} ${f.op === 'in' || f.op === 'not_in' ? f.value : shown(f.value)}`;
        },

        get activeFilterCount() {
            return this.filterList.length + (this.query.scope ? 1 : 0);
        },

        // =====================================================================================
        // Actions sur une ligne : dupliquer, basculer, ajuster
        // =====================================================================================

        isToggleable(col) {
            return this.can('toggle') && !!this.field(col.key)?.toggleable;
        },

        isAdjustable(col) {
            return this.can('adjust') && !!this.field(col.key)?.adjust_step;
        },

        confirmDuplicate(row) {
            this.ask({
                title: 'Dupliquer ?',
                text: `Une copie de « ${row._title} » sera créée.`,
                label: 'Dupliquer',
                danger: false,
                run: () => this.act('duplicate', { id: row[this.pk] }, 'Duplication impossible.'),
            });
        },

        toggleField(row, col) {
            return this.act('toggle', { id: row[this.pk], field: col.key }, 'Modification impossible.');
        },

        adjustField(row, col, direction) {
            return this.act('adjust', { id: row[this.pk], field: col.key, direction }, 'Ajustement impossible.');
        },

        // =====================================================================================
        // Modification groupée d'un champ
        // =====================================================================================

        get bulkFields() {
            if (!this.meta) return [];
            return this.meta.fields.filter((f) => !['password', 'json', 'textarea'].includes(f.type) && !f.only_on_create);
        },

        get bulkFieldDef() {
            return this.bulkFields.find((f) => f.name === this.bulkField) || null;
        },

        onBulkField() {
            this.bulkValue = this.bulkFieldDef?.type === 'boolean' ? '1' : '';
        },

        confirmBulkUpdate() {
            const def = this.bulkFieldDef;
            const count = this.selected.length;
            if (!def || count === 0) return;
            const value = def.type === 'boolean' ? this.bulkValue === '1' : this.bulkValue;
            const option = (def.options || []).find((o) => o.value === String(value));
            const shown = def.type === 'boolean' ? (value ? 'Oui' : 'Non') : (option ? option.label : (value === '' ? 'vide' : value));

            this.ask({
                title: 'Modifier la sélection ?',
                text: `« ${def.label} » prendra la valeur « ${shown} » pour ${count} ligne(s).`,
                label: 'Modifier',
                danger: false,
                run: async () => {
                    const ok = await this.act('bulk-update', { ids: [...this.selected], field: def.name, value }, 'Modification groupée impossible.');
                    if (ok) {
                        this.selected = [];
                        this.bulkField = '';
                        this.bulkValue = '';
                    }
                },
            });
        },

        // =====================================================================================
        // Champs relation (recherche à distance) et conflit d'édition
        // =====================================================================================

        prepareRelations(row) {
            this.relState = {};
            this.meta.fields.filter((f) => f.type === 'relation').forEach((f) => {
                const value = row ? row[f.name] : null;
                const has = value !== null && value !== undefined && value !== '';
                this.relState[f.name] = {
                    term: '',
                    options: has ? [{ value: String(value), label: row._labels?.[f.name] ?? String(value) }] : [],
                };
                this.searchRelation(f);
            });
        },

        async searchRelation(f) {
            const state = this.relState[f.name];
            if (!state) return;
            const res = await this.request('GET', 'relation-options', { resource: this.current, field: f.name, search: state.term });
            if (!res.ok) return;

            let options = res.body.data || [];
            const current = String(this.form[f.name] ?? '');
            if (current !== '' && !options.some((o) => o.value === current)) {
                const kept = state.options.find((o) => o.value === current);
                if (kept) options = [kept, ...options];
            }
            state.options = options;
        },

        overwriteConflict() {
            if (!this.conflict?.current) return;
            this.editingVersion = this.conflict.current._version ?? '';
            this.conflict = null;
            this.submit();
        },

        reloadConflict() {
            const current = this.conflict?.current;
            this.conflict = null;
            if (current) {
                this.openEdit(current);
            } else {
                this.formOpen = false;
            }
            this.load();
        },

        // =====================================================================================
        // Export
        // =====================================================================================

        downloadBlob(blob, filename) {
            const href = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = href;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(href), 10000);
        },

        openExport() {
            this.exportOpts = { format: 'csv', excel: true, labels: true };
            this.exportOpen = true;
        },

        async runExport() {
            if (this.exportBusy) return;
            this.exportBusy = true;

            const params = {
                resource: this.current,
                format: this.exportOpts.format,
                excel: this.exportOpts.format === 'csv' && this.exportOpts.excel ? 1 : 0,
                labels: this.exportOpts.labels ? 1 : 0,
                columns: this.visibleColumns.map((c) => c.key).join(','),
                search: this.query.search,
                sort: this.query.sort,
                trashed: this.query.trashed,
                scope: this.query.scope,
                filters: this.query.filters,
            };

            try {
                // fullResponse:true → { data, status, headers } ; responseType:blob → data est un Blob
                const result = await api.get(`${this.base}/export`, {
                    params,
                    responseType: 'blob',
                    fullResponse: true,
                });

                // Si le serveur a renvoyé une erreur JSON malgré tout (ex. 403), le client a déjà levé
                // une ApiError → on n'arrive ici que sur 2xx. Il reste à vérifier le Content-Type.
                const type = result.headers.get('Content-Type') || '';
                if (type.includes('application/json') && this.exportOpts.format !== 'json') {
                    // Erreur encapsulée dans un 200 avec corps JSON (rare mais possible)
                    const text = await result.data.text();   // data est un Blob
                    let message = 'Export impossible.';
                    try { message = JSON.parse(text).message || message; } catch (_) { }
                    Toaster.error(message);
                    return;
                }

                const disposition = result.headers.get('Content-Disposition') || '';
                const name = (disposition.match(/filename="([^"]+)"/) || [])[1]
                    || `${this.current}.${this.exportOpts.format}`;
                this.downloadBlob(result.data, name);
                this.exportOpen = false;
                Toaster.success('Export terminé.');

            } catch (e) {
                if (e.code === 'ABORTED') return;
                // e.data contient le corps JSON d'erreur, e.status le code HTTP
                if (!e.notified) Toaster.error(Toaster.format(e.data) || 'Export impossible.');
            } finally {
                this.exportBusy = false;
            }
        },

        // =====================================================================================
        // Import CSV
        // =====================================================================================

        openImport() {
            this.importState = { name: '', content: '', atomic: true, report: null, message: '' };
            this.importOpen = true;
        },

        pickImportFile(event) {
            const file = event.target.files?.[0];
            if (!file) return;
            if (file.size > 5 * 1024 * 1024) {
                Toaster.warning('Fichier trop volumineux (5 Mo maximum).');
                event.target.value = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = () => {
                this.importState.content = String(reader.result || '').replace(/^\uFEFF/, '');
                this.importState.name = file.name;
                this.importState.report = null;
                this.importState.message = '';
            };
            reader.onerror = () => Toaster.error('Fichier illisible.');
            reader.readAsText(file, 'utf-8');
        },

        async downloadTemplate() {
            const res = await this.request('GET', 'import-template', { resource: this.current });
            if (!res.ok) {
                this.notifyRequestError(res, 'Modèle indisponible.', 'error');
                return;
            }
            this.downloadBlob(new Blob([res.body.content], { type: 'text/csv;charset=utf-8' }), res.body.filename);
        },

        async runImport(dryRun) {
            if (this.importBusy || !this.importState.content) return;
            this.importBusy = true;
            const res = await this.request('POST', 'import', {
                resource: this.current,
                content: this.importState.content,
                dry_run: dryRun,
                atomic: this.importState.atomic,
            });
            this.importBusy = false;

            this.importState.message = res.body.message || (res.ok ? 'Terminé.' : 'Import impossible.');
            this.importState.report = res.ok ? (res.body.report || null) : null;

            if (!res.ok) {
                this.notifyRequestError(res, this.importState.message, 'error');
                return;
            }
            if (!dryRun) {
                Toaster.success(this.importState.message);
                await this.load();
            }
        },

        // =====================================================================================
        // Historique d'audit
        // =====================================================================================

        async openHistory(row) {
            this.historyId = row[this.pk];
            this.historyTitle = row._title;
            this.historyRows = [];
            this.historyOpen = true;
            await this.loadHistory(1);
        },

        async loadHistory(page) {
            this.historyLoading = true;
            const res = await this.request('GET', 'history', { resource: this.current, id: this.historyId, page, per_page: 10 });
            this.historyLoading = false;

            if (!res.ok) {
                this.notifyRequestError(res, 'Historique indisponible.');
                return;
            }
            this.historyRows = res.body.data || [];
            this.historyMeta = res.body.meta || this.historyMeta;
            this.historyLabels = res.body.labels || {};
        },

        historyAction(action) {
            return {
                created: 'Création', updated: 'Modification', deleted: 'Suppression',
                force_deleted: 'Suppression définitive', restored: 'Restauration', purged: 'Purge',
            }[action] || action;
        },

        historyLines(entry) {
            const show = (v) => (v === null || v === undefined || v === '' ? '—' : (typeof v === 'object' ? JSON.stringify(v) : String(v)));
            const data = entry.data || {};
            if (data.fields) {
                return Object.entries(data.fields).map(([name, c]) => `${this.historyLabels[name] || name} : ${show(c.from)} → ${show(c.to)}`);
            }
            if (data.snapshot) {
                return [`${Object.keys(data.snapshot).length} champ(s) enregistrés à la création.`];
            }
            return [];
        },

        // =====================================================================================
        // Statistiques
        // =====================================================================================

        get groupableFields() {
            return this.meta?.stats?.groupable || [];
        },

        get numericFields() {
            return this.meta?.stats?.numeric || [];
        },

        get duplicableFields() {
            return this.meta?.stats?.duplicable || [];
        },

        get statsCanTrashed() {
            return !!this.meta?.stats?.can_trashed;
        },

        fmtNumber(value) {
            if (value === null || value === undefined || value === '') return '—';
            const n = Number(value);
            return Number.isNaN(n) ? String(value) : n.toLocaleString('fr-FR', { maximumFractionDigits: 2 });
        },

        async openStats() {
            this.statsOpts = { by: '', limit: 10, period: 'day', from: '', to: '', metric: '', trashed: '', growth_days: 30, duplicates: '' };
            this.statsTab = 'overview';
            this.stats = null;
            this.statsOpen = true;
            await this.loadStats();
        },

        setStatsTab(tab) {
            this.statsTab = tab;
            if (tab === 'quality' && !this.stats?.quality) {
                return this.loadStats();
            }
        },

        onStatsPeriod() {
            // Une plage saisie pour un autre regroupement peut être trop longue : on repart des valeurs par défaut.
            this.statsOpts.from = '';
            this.statsOpts.to = '';
            return this.loadStats();
        },

        async loadStats() {
            this.statsLoading = true;
            const o = this.statsOpts;
            const quality = this.statsTab === 'quality';
            const res = await this.request('GET', 'stats', {
                resource: this.current,
                by: o.by,
                limit: o.limit,
                period: o.period,
                from: o.from,
                to: o.to,
                metric: o.metric,
                trashed: o.trashed,
                growth_days: o.growth_days,
                quality: quality ? 1 : '',
                duplicates: quality ? o.duplicates : '',
            });
            this.statsLoading = false;

            if (!res.ok) {
                this.stats = null;
                this.notifyRequestError(res, 'Statistiques indisponibles.');
                return;
            }
            this.stats = res.body;
            if (this.stats.distribution && !o.by) {
                o.by = this.stats.distribution.field;
            }
        },

        get overviewCards() {
            const o = this.stats?.overview;
            if (!o) return [];
            const cards = [{ label: 'Total', value: this.fmtNumber(o.total) }];
            if (o.soft_deletes) cards.push({ label: 'Corbeille', value: this.fmtNumber(o.trashed) });
            if (o.created_today !== undefined) {
                cards.push(
                    { label: "Aujourd'hui", value: this.fmtNumber(o.created_today) },
                    { label: '7 jours', value: this.fmtNumber(o.created_7_days) },
                    { label: '30 jours', value: this.fmtNumber(o.created_30_days) },
                );
                const g = this.stats.growth;
                if (g) {
                    cards.push({
                        label: `Croissance ${g.days} j`,
                        value: g.rate !== null ? `${g.rate > 0 ? '+' : ''}${g.rate} %` : '—',
                        hint: `${g.current} contre ${g.previous} avant`,
                        trend: g.change,
                    });
                }
                cards.push(
                    { label: 'Première création', value: o.first_created ? this.fmtDate(o.first_created, false) : '—' },
                    { label: 'Dernière création', value: o.last_created ? this.fmtDate(o.last_created, false) : '—' },
                );
            }
            return cards;
        },

        distributionLabel(row) {
            if (row.label) return row.label;
            const value = row.value;
            if (value === null || value === undefined || value === '') return '—';
            const field = this.field(this.stats?.distribution?.field);
            if (field && field.type === 'boolean') return Number(value) ? 'Oui' : 'Non';
            const option = (field?.options || []).find((o) => o.value === String(value));
            return option ? option.label : String(value);
        },

        /** Affiche dans la liste les lignes correspondant à une valeur (répartition, doublons). */
        drill(key, value) {
            const descriptor = (this.meta?.filters || []).find((f) => f.key === key);
            if (!descriptor) {
                Toaster.warning('Filtre indisponible pour ce champ.');
                return;
            }
            const isNull = value === null || value === undefined || value === '';
            const entry = { key, op: isNull ? 'null' : 'eq', value: isNull ? '' : String(value), value2: '' };
            this.filterList = [...this.filterList.filter((f) => f.key !== key), entry];

            if (this.canTrash && ['with', 'only'].includes(this.statsOpts.trashed)) {
                this.query.trashed = this.statsOpts.trashed;
            }
            this.statsOpen = false;
            this.filtersOpen = true;
            return this.syncFilters();
        },

        get timelineRows() {
            return this.stats?.timeline?.rows || [];
        },

        get timelineMax() {
            return Math.max(0, ...this.timelineRows.map((r) => Number(r.value) || 0));
        },

        get timelineMetricLabel() {
            const metric = this.stats?.timeline?.metric;
            return metric ? `Somme de « ${this.field(metric)?.label || metric} »` : 'Lignes créées';
        },

        barHeight(value) {
            const max = Math.max(1, this.timelineMax);
            return Math.max(2, Math.round(((Number(value) || 0) / max) * 100));
        },

        qualityTone(percent) {
            if (percent >= 95) return 'bg-emerald-500';
            if (percent >= 70) return 'bg-amber-500';
            return 'bg-red-500';
        },

        csvCell(value) {
            if (value === null || value === undefined) return '';
            const text = String(value);
            const safe = typeof value === 'string' && /^[=+\-@\t\r]/.test(text) && Number.isNaN(Number(text)) ? `'${text}` : text;
            return /[";\r\n]/.test(safe) ? `"${safe.replace(/"/g, '""')}"` : safe;
        },

        /** Exporte ce qui est affiché dans la fenêtre de statistiques (CSV Excel : « ; » + BOM). */
        exportStats() {
            const s = this.stats;
            if (!s) return;
            const rows = [['Section', 'Libellé', 'Valeur', 'Complément']];

            this.overviewCards.forEach((c) => rows.push(['Vue d\'ensemble', c.label, c.value, c.hint || '']));
            (s.numeric || []).forEach((n) => {
                rows.push(['Chiffres clés — ' + n.label, 'Minimum', n.min, ''], ['Chiffres clés — ' + n.label, 'Maximum', n.max, ''],
                    ['Chiffres clés — ' + n.label, 'Moyenne', n.avg === null ? '' : Math.round(n.avg * 100) / 100, ''],
                    ['Chiffres clés — ' + n.label, 'Somme', n.sum, '']);
            });
            if (s.distribution) {
                const label = this.field(s.distribution.field)?.label || s.distribution.field;
                s.distribution.rows.forEach((r) => rows.push(['Répartition — ' + label, this.distributionLabel(r), r.total, r.percent + ' %']));
            }
            if (s.timeline) {
                s.timeline.rows.forEach((r) => rows.push(['Évolution — ' + this.timelineMetricLabel, r.period, r.value, '']));
            }
            if (s.quality) {
                s.quality.rows.forEach((r) => rows.push(['Qualité des données', r.label, r.filled, r.percent + ' % renseigné']));
            }
            if (s.duplicates) {
                const label = this.field(s.duplicates.field)?.label || s.duplicates.field;
                s.duplicates.rows.forEach((r) => rows.push(['Doublons — ' + label, r.value, r.total, '']));
            }

            const csv = '\uFEFF' + rows.map((r) => r.map((c) => this.csvCell(c)).join(';')).join('\r\n') + '\r\n';
            const stamp = new Date().toISOString().slice(0, 10);
            this.downloadBlob(new Blob([csv], { type: 'text/csv;charset=utf-8' }), `statistiques-${this.current}-${stamp}.csv`);
        },

        // =====================================================================================
        // Purge
        // =====================================================================================

        openPurge() {
            this.purge = { action: this.meta.soft_deletes ? 'trashed' : 'older_than', days: 90, keep: 1000, confirm: '' };
            this.purgeResult = '';
            this.purgeOpen = true;
        },

        async runPurge(dryRun) {
            if (this.purgeBusy) return;
            this.purgeBusy = true;
            const res = await this.request('POST', 'purge', {
                resource: this.current,
                action: this.purge.action,
                days: this.purge.days,
                keep: this.purge.keep,
                dry_run: dryRun,
                confirm: this.purge.confirm,
            });
            this.purgeBusy = false;

            this.purgeResult = res.body.message || (res.ok ? 'Terminé.' : 'Purge impossible.');
            if (res.ok && !dryRun) {
                this.purge.confirm = '';
                Toaster.success(this.purgeResult);
                await this.load();
            }
            if (!res.ok) {
                this.notifyRequestError(res, this.purgeResult, 'error');
            }
        },

        // =====================================================================================
        // Seed
        // =====================================================================================

        openSeed() {
            this.seed = { count: Math.min(10, this.meta.seed_limit) };
            this.seedOpen = true;
        },

        async runSeed() {
            if (this.seedBusy) return;
            this.seedBusy = true;
            const res = await this.request('POST', 'seed', { resource: this.current, count: this.seed.count });
            this.seedBusy = false;

            if (!res.ok) {
                this.notifyRequestError(res, 'Génération impossible.', 'error');
                return;
            }
            this.seedOpen = false;
            Toaster.success(res.body.message || 'Lignes générées.');
            await this.load();
        },
    });
});