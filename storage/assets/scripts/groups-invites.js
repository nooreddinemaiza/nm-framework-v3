/**
 * Store Alpine unique « groupInvitations » :
 * liens d'invitation + demandes d'adhésion, un groupe ou tous les groupes,
 * pagination serveur, création, révocation, suppression unitaire et multiple.
 *
 * Dépend de : window.Toaster (success / warning / confirm), getCsrfToken(), sessionExpired() (facultatif).
 *
 * API publique :
 *   $store.groupInvitations.open(group = null, tab = 'requests')   // group = {id, name} ou null (= tous)
 *   $store.groupInvitations.openFor(group)                          // alias de compatibilité
 *   $store.groupInvitations.bind(group)                             // usage embarqué (onglet « Mes groupes »)
 */
(() => {
    const BASE = '/dashboard/groups';
    const URLS = {
        requests: `${BASE}/join-requests`,
        invitations: `${BASE}/invitations-list`,
        counts: `${BASE}/invitations/counts`,
        roles: `${BASE}/invitations/roles`,
        create: `${BASE}/invitations/create`,
        revoke: `${BASE}/invitations/revoke`,
        review: `${BASE}/requests/review`,
        deleteRequest: `${BASE}/join-requests/delete`,
        deleteInvitation: `${BASE}/invitations/delete`,
        bulkRequests: `${BASE}/join-requests/bulk-delete`,
        bulkInvitations: `${BASE}/invitations/bulk-delete`,
    };

    const STATUS = {
        // Invitations
        active: {
            label: 'Actif',
            badge: 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
            icon_class: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400',
            icon: 'fa-link',
        },
        expired: {
            label: 'Expiré',
            badge: 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300',
            icon_class: 'bg-slate-100 text-slate-500 dark:bg-slate-700 dark:text-slate-400',
            icon: 'fa-clock',
        },
        revoked: {
            label: 'Révoqué',
            badge: 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-200 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/30',
            icon_class: 'bg-red-50 text-red-600 dark:bg-red-500/10 dark:text-red-400',
            icon: 'fa-ban',
        },
        exhausted: {
            label: 'Épuisé',
            badge: 'bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30',
            icon_class: 'bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400',
            icon: 'fa-user-check',
        },
        // Demandes
        pending: {
            label: 'En attente',
            badge: 'bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30',
        },
        approved: {
            label: 'Approuvée',
            badge: 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
        },
        rejected: {
            label: 'Refusée',
            badge: 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-200 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/30',
        },
        cancelled: {
            label: 'Annulée',
            badge: 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300',
        },
    };

    const STATUS_OPTIONS = {
        requests: [
            { value: 'all', label: 'Tous les statuts' },
            { value: 'pending', label: 'En attente' },
            { value: 'approved', label: 'Approuvées' },
            { value: 'rejected', label: 'Refusées' },
            { value: 'cancelled', label: 'Annulées' },
        ],
        invitations: [
            { value: 'all', label: 'Tous les statuts' },
            { value: 'active', label: 'Actifs' },
            { value: 'revoked', label: 'Révoqués' },
            { value: 'expired', label: 'Expirés' },
            { value: 'exhausted', label: 'Épuisés' },
        ],
    };

    const TTL_PRESETS = [
        { label: '1 heure', value: 60 },
        { label: '24 heures', value: 1440 },
        { label: '7 jours', value: 10080 },
        { label: '30 jours', value: 43200 },
    ];
    const DEFAULT_TTL = 10080;
    const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    const defaultStatus = (tab) => (tab === 'requests' ? 'pending' : 'active');
    const blankForm = () => ({
        group_id: '', label: '', ttl_minutes: DEFAULT_TTL, max_uses: '', emails: '',
        account_type: 'create_account', registration_role: 'member',
    });

    const parseDate = (value) => {
        if (!value) return null;
        const date = new Date(String(value).replace(' ', 'T'));
        return Number.isNaN(date.getTime()) ? null : date;
    };

    const confirmAction = async (text, options) => {
        if (window.Toaster?.confirm) return window.Toaster.confirm(text, options);
        return window.confirm(text);
    };

    const register = () => {
        if (!window.Alpine || Alpine.store('groupInvitations')) return;

        Alpine.store('groupInvitations', {
            // ── Contexte ──
            isOpen: false,
            tab: 'requests',                 // 'requests' | 'invitations'
            scope: 'all',                    // 'all' | 'group'
            group: null,                     // { id, name } quand scope === 'group'
            availableGroups: [],
            availableRoles: [],
            ttlPresets: TTL_PRESETS,
            _token: 0,
            _boundId: null,

            // ── Liste ──
            filters: { q: '', status: 'pending', group_id: 'all' },
            page: 1,
            perPage: 10,
            lastPage: 1,
            total: 0,
            requests: [],
            invitations: [],
            counts: { requests: 0, invitations: 0 },
            selected: [],
            expandedId: null,
            loading: false,
            busyId: null,                    // id de ligne en cours ('r12', 'i5') ou 'bulk'

            // ── Création ──
            formOpen: false,
            form: blankForm(),
            creating: false,
            createdLink: null,
            createdExpiry: null,
            createdQrCode: null,
            qrDownloaded: false,
            copied: false,

            // ── Getters ──
            get statusOptions() {
                return STATUS_OPTIONS[this.tab];
            },
            get currentRows() {
                return this.tab === 'requests' ? this.requests : this.invitations;
            },
            get allSelected() {
                const rows = this.currentRows;
                return rows.length > 0 && rows.every((r) => this.selected.includes(Number(r.id)));
            },
            get title() {
                return this.scope === 'group' && this.group ? this.group.name : 'Tous les groupes';
            },

            // ── Ouverture / liaison ──
            /** Ouvre la modale. `group` = {id, name} pour un seul groupe, null pour tous. */
            open(group = null, tab = 'requests') {
                this.reset(group, tab);
                this.isOpen = true;
                this.refresh();
                this.loadCreationRoles();
            },
            openFor(group = null, tab = 'requests') {
                this.open(group, tab);
            },
            /** Usage embarqué (onglet) : ne recharge que si le groupe change. */
            bind(group, force = false) {
                if (!group) return;
                if (!force && this._boundId === group.id) return;
                this._boundId = group.id;
                this.reset(group, 'invitations');
                // Évite de modifier l'état dans l'effet Alpine appelant.
                setTimeout(() => {
                    this.refresh();
                    this.loadCreationRoles();
                }, 0);
            },
            reset(group, tab) {
                this.tab = tab;
                this.scope = group ? 'group' : 'all';
                this.group = group ? { id: Number(group.id), name: group.name, ...group } : null;
                this.filters = { q: '', status: defaultStatus(tab), group_id: group ? String(group.id) : 'all' };
                this.page = 1;
                this.lastPage = 1;
                this.total = 0;
                this.requests = [];
                this.invitations = [];
                this.selected = [];
                this.expandedId = null;
                this.formOpen = false;
                this.form = blankForm();
                this.createdLink = null;
                this.createdExpiry = null;
                this.createdQrCode = null;
                this.qrDownloaded = false;
            },
            close() {
                this.isOpen = false;
                this.requests = [];
                this.invitations = [];
                this.selected = [];
                this.createdLink = null;
                this.createdQrCode = null;
                this.qrDownloaded = false;
                this.formOpen = false;
            },
            refresh() {
                return Promise.all([this.load(), this.loadCounts()]);
            },

            // ── Navigation / filtres ──
            switchTab(tab) {
                if (this.tab === tab) return;
                this.tab = tab;
                this.filters.status = defaultStatus(tab);
                this.filters.q = '';
                this.page = 1;
                this.selected = [];
                this.expandedId = null;
                this.formOpen = false;
                this.load();
            },
            setGroup(groupId) {
                const all = groupId === 'all' || groupId === '' || groupId == null;
                this.filters.group_id = all ? 'all' : String(groupId);
                this.scope = all ? 'all' : 'group';
                this.group = all
                    ? null
                    : (this.availableGroups.find((g) => Number(g.id) === Number(groupId)) || { id: Number(groupId), name: '' });
                this.page = 1;
                this.selected = [];
                this.refresh();
            },
            applyFilters() {
                this.page = 1;
                this.selected = [];
                this.load();
            },
            goTo(page) {
                const p = Math.max(1, Math.min(page, this.lastPage));
                if (p === this.page) return;
                this.page = p;
                this.selected = [];
                this.load();
            },

            // ── Chargements ──
            async load() {
                const kind = this.tab;
                const token = ++this._token;
                this.loading = true;

                const params = new URLSearchParams({
                    page: String(this.page),
                    per_page: String(this.perPage),
                    q: this.filters.q || '',
                    status: this.filters.status || 'all',
                    group_id: this.filters.group_id || 'all',
                });
                const result = await this.request(`${URLS[kind]}?${params}`);
                if (token !== this._token) return;       // réponse obsolète
                this.loading = false;

                if (!result?.success) {
                    if (result) Toaster.warning(this.flatten(result.errors) || 'Impossible de charger les données.');
                    return;
                }
                this[kind] = (result.data || []).map((row) => ({ ...row, emails: row.emails || [] }));
                const meta = result.meta || {};
                this.page = Number(meta.current_page || 1);
                this.lastPage = Number(meta.last_page || 1);
                this.total = Number(meta.total || 0);
                this.perPage = Number(meta.per_page || this.perPage);
                if (Array.isArray(result.groups) && result.groups.length) this.availableGroups = result.groups;
            },
            async loadCounts() {
                const result = await this.request(`${URLS.counts}?group_id=${encodeURIComponent(this.filters.group_id || 'all')}`, { silent: true });
                if (!result?.success) return;
                this.counts = { requests: Number(result.requests || 0), invitations: Number(result.invitations || 0) };
                if (Array.isArray(result.groups) && result.groups.length) this.availableGroups = result.groups;
            },
            async loadCreationRoles() {
                const result = await this.request(URLS.roles, { silent: true });
                if (result?.success && Array.isArray(result.data)) this.availableRoles = result.data;
            },

            // ── Sélection ──
            isSelected(id) {
                return this.selected.includes(Number(id));
            },
            toggleRow(id) {
                id = Number(id);
                this.selected = this.isSelected(id) ? this.selected.filter((x) => x !== id) : [...this.selected, id];
            },
            toggleAll() {
                this.selected = this.allSelected ? [] : this.currentRows.map((r) => Number(r.id));
            },

            // ── Création de lien ──
            toggleForm() {
                this.formOpen = !this.formOpen;
                if (this.formOpen && this.scope === 'all' && !this.form.group_id && this.availableGroups.length === 1) {
                    this.form.group_id = String(this.availableGroups[0].id);
                }
            },
            parseEmails() {
                const list = this.form.emails
                    .split(/[\s,;]+/)
                    .map((e) => e.trim().toLowerCase())
                    .filter(Boolean);
                return [...new Set(list)];
            },
            async create() {
                if (this.creating) return;

                const groupId = this.scope === 'group' ? Number(this.group?.id) : Number(this.form.group_id);
                if (!groupId) {
                    Toaster.warning('Choisissez le groupe concerné par ce lien.');
                    return;
                }
                const emails = this.form.account_type === 'existing' ? this.parseEmails() : [];
                const invalid = emails.filter((e) => !EMAIL_RE.test(e));
                if (invalid.length) {
                    Toaster.warning(`Adresse(s) invalide(s) : ${invalid.slice(0, 3).join(', ')}${invalid.length > 3 ? '…' : ''}`);
                    return;
                }
                const maxUses = String(this.form.max_uses ?? '').trim();
                if (maxUses !== '' && !(Number(maxUses) >= 1)) {
                    Toaster.warning('Le nombre d’utilisations doit être supérieur ou égal à 1.');
                    return;
                }
                if (this.form.account_type === 'create_account' && maxUses === '') {
                    Toaster.warning('Une invitation de création de compte doit avoir un nombre maximal d’utilisations.');
                    return;
                }
                const body = {
                    group_id: groupId,
                    account_type: this.form.account_type,
                    registration_role: this.form.account_type === 'create_account' ? this.form.registration_role : '',
                    ttl_minutes: Number(this.form.ttl_minutes) || DEFAULT_TTL,
                    emails: this.form.account_type === 'existing' ? emails : [],
                };
                if (maxUses !== '') body.max_uses = Number(maxUses);
                if (this.form.label.trim() !== '') body.label = this.form.label.trim();

                this.creating = true;
                const result = await this.request(URLS.create, { method: 'POST', body });
                this.creating = false;
                if (!result?.success) {
                    if (result) Toaster.warning(this.flatten(result.errors) || 'Impossible de créer le lien.');
                    return;
                }

                this.createdLink = result.link;
                this.createdExpiry = result.expires_at;
                this.createdQrCode = result.qr_code || null;
                this.qrDownloaded = false;
                this.formOpen = false;
                this.form = blankForm();
                this.copy(result.link, true);

                // On bascule sur les liens actifs pour voir le nouveau lien.
                this.tab = 'invitations';
                this.filters.status = 'active';
                this.filters.q = '';
                this.page = 1;
                this.selected = [];
                this.refresh();
            },
            duplicate(link) {
                this.tab = 'invitations';
                this.form = {
                    group_id: String(link.group_id ?? this.group?.id ?? ''),
                    label: link.label || '',
                    ttl_minutes: DEFAULT_TTL,
                    max_uses: link.max_uses ?? '',
                    emails: (link.emails || []).join('\n'),
                    account_type: link.registration_role ? 'create_account' : 'existing',
                    registration_role: link.registration_role || '',
                };
                this.formOpen = true;
            },
            async copy(text, silent = false) {
                if (!text) return;
                let ok = false;
                try {
                    await navigator.clipboard.writeText(text);
                    ok = true;
                } catch (_) {
                    const area = document.createElement('textarea');
                    area.value = text;
                    area.setAttribute('readonly', '');
                    area.style.position = 'fixed';
                    area.style.opacity = '0';
                    document.body.appendChild(area);
                    area.select();
                    try { ok = document.execCommand('copy'); } catch (_) { ok = false; }
                    area.remove();
                }
                if (ok) {
                    this.copied = true;
                    setTimeout(() => { this.copied = false; }, 2000);
                    if (!silent) Toaster.success('Lien copié.');
                } else if (!silent) {
                    Toaster.warning('Copie impossible : sélectionnez le lien manuellement.');
                }
            },
            downloadQrCode() {
                if (!this.createdQrCode || this.qrDownloaded) return;

                const link = document.createElement('a');
                link.href = this.createdQrCode;
                link.download = 'invitation-qr.svg';
                link.click();
                this.qrDownloaded = true;
                this.createdQrCode = null;
            },
            toggleDetails(link) {
                this.expandedId = this.expandedId === link.id ? null : link.id;
            },

            // ── Actions unitaires ──
            async revoke(link) {
                if (!link || this.busyId !== null) return;
                const name = link.label || `n° ${link.id}`;
                const ok = await confirmAction(
                    `Révoquer le lien « ${name} » ? Il cessera immédiatement de fonctionner. Les personnes déjà entrées dans le groupe restent membres.`,
                    { type: 'warning', title: 'Révoquer le lien', confirmText: 'Révoquer', cancelText: 'Annuler' }
                );
                if (!ok) return;
                await this.act('i' + link.id, URLS.revoke, { invitation_id: link.id }, 'Invitation révoquée.');
            },
            async review(req, action) {
                if (!req || this.busyId !== null) return;
                if (action === 'reject') {
                    const ok = await confirmAction(
                        `Refuser la demande de « ${req.name || 'cet utilisateur'} » ?`,
                        { type: 'warning', title: 'Refuser la demande', confirmText: 'Refuser', cancelText: 'Annuler' }
                    );
                    if (!ok) return;
                }
                await this.act('r' + req.id, URLS.review, { request_id: req.id, action },
                    action === 'approve' ? 'Demande acceptée.' : 'Demande refusée.');
            },
            async deleteOne(kind, row) {
                if (!row || this.busyId !== null) return;
                const isReq = kind === 'request';
                const ok = await confirmAction(
                    `Supprimer définitivement ${isReq ? 'cette demande' : 'cette invitation'} ?`,
                    { type: 'warning', title: 'Confirmer la suppression', confirmText: 'Supprimer', cancelText: 'Annuler' }
                );
                if (!ok) return;
                await this.act(
                    (isReq ? 'r' : 'i') + row.id,
                    isReq ? URLS.deleteRequest : URLS.deleteInvitation,
                    isReq ? { request_id: row.id } : { invitation_id: row.id },
                    'Supprimé.'
                );
            },
            async bulkDelete() {
                if (this.busyId !== null || !this.selected.length) return;
                const isReq = this.tab === 'requests';
                const ok = await confirmAction(
                    `Supprimer définitivement ${this.selected.length} ${isReq ? 'demande(s)' : 'invitation(s)'} ?`,
                    { type: 'warning', title: 'Suppression multiple', confirmText: 'Supprimer', cancelText: 'Annuler' }
                );
                if (!ok) return;
                const done = await this.act(
                    'bulk',
                    isReq ? URLS.bulkRequests : URLS.bulkInvitations,
                    { ids: this.selected.map(Number) },
                    `${this.selected.length} élément(s) supprimé(s).`
                );
                if (done) this.selected = [];
            },
            /** POST + message + rechargement. Retourne true en cas de succès. */
            async act(busyId, url, body, fallbackMessage) {
                this.busyId = busyId;
                const result = await this.request(url, { method: 'POST', body });
                this.busyId = null;
                if (!result?.success) {
                    if (result) Toaster.warning(this.flatten(result.errors) || 'Action impossible.');
                    this.refresh();       // l'élément a pu être traité entre-temps
                    return false;
                }
                Toaster.success(result.message || fallbackMessage);
                // Page devenue vide après suppression : on recule d'une page.
                if (this.currentRows.length === 1 && this.page > 1) this.page -= 1;
                await this.refresh();
                return true;
            },

            // ── Présentation ──
            statusMeta(status) {
                return STATUS[status] || STATUS.expired;
            },
            statusLabel(status) {
                return (STATUS[status] || {}).label || status;
            },
            usagePercent(link) {
                if (!link.max_uses) return 0;
                return Math.min(100, Math.round((link.uses_count / link.max_uses) * 100));
            },
            formatDate(value) {
                const date = parseDate(value);
                return date
                    ? date.toLocaleString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
                    : '—';
            },
            /** « dans 3 j » / « il y a 2 h » ; `past` force la formulation passée. */
            relative(value, past = false) {
                const date = parseDate(value);
                if (!date) return '—';
                const diff = date.getTime() - Date.now();
                const abs = Math.abs(diff);
                const units = [[86400000, 'j'], [3600000, 'h'], [60000, 'min']];
                let label = null;
                for (const [ms, unit] of units) {
                    if (abs >= ms) { label = `${Math.floor(abs / ms)} ${unit}`; break; }
                }
                if (label === null) return past || diff <= 0 ? 'à l’instant' : 'dans moins d’une minute';
                return diff < 0 || past ? `il y a ${label}` : `dans ${label}`;
            },

            // ── Réseau ──
            token() {
                return (typeof getCsrfToken === 'function' ? getCsrfToken() : '')
                    || document.querySelector('[data-csrf]')?.dataset.csrf
                    || document.querySelector('meta[name="csrf-token"]')?.content
                    || '';
            },
            flatten(errors) {
                return Toaster.format(errors);
            },
            async request(url, options = {}) {
                try {
                    const data = await api.request(options.method || 'GET', url, {
                        body: options.body || undefined,
                        toast: options.silent ? false : undefined,
                    });
                    return { ...(data || {}), status: 200 };
                } catch (error) {
                    if (error.code === 'SESSION_EXPIRED' && typeof sessionExpired === 'function') sessionExpired();
                    if (!options.silent && error.code !== 'ABORTED' && !error.notified) {
                        Toaster.warning(error.message || 'Erreur de connexion.');
                    }
                    return null;
                }
            },
        });
    };

    if (window.Alpine) register();
    else document.addEventListener('alpine:init', register);
})();