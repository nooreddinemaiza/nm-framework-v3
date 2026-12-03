/**
 * Les groupes d'un utilisateur
 */
document.addEventListener('alpine:init', () => {
    const TYPE_STYLES = {
        success: ['bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400', 'fa-check'],
        alert: ['bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400', 'fa-triangle-exclamation'],
        info: ['bg-indigo-50 text-indigo-600 dark:bg-indigo-500/10 dark:text-indigo-400', 'fa-circle-info'],
        danger: ['bg-red-50 text-red-600 dark:bg-red-500/10 dark:text-red-400', 'fa-circle-xmark'],
        warning: ['bg-orange-50 text-orange-600 dark:bg-orange-500/10 dark:text-orange-400', 'fa-triangle-exclamation'],
        default: ['bg-slate-100 text-slate-600 dark:bg-slate-500/10 dark:text-slate-400', 'fa-bell'],
        pending: ['bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400', 'fa-clock'],
        system: ['bg-violet-50 text-violet-600 dark:bg-violet-500/10 dark:text-violet-400', 'fa-gear'],
    };
    const blankNotifForm = () => ({ title: '', message: '', type: 'info', url: '' });

    Alpine.store('myGroups', {
        // Groupes
        groups: [],
        filter: '',
        csrfToken: '',
        currentUserId: 0,
        selectedId: null,
        tab: 'overview',
        leavingId: null,
        realtimeOn: false,

        // Messagerie
        messages: [],
        loadingMessages: false,
        loadingOlder: false,
        hasMore: false,
        beforeId: null,
        finished: false,
        body: '',
        image: null,
        sending: false,
        starting: false,
        newBelow: false,

        // Notifications
        notifs: [],
        notifLoading: false,
        notifPage: 1,
        notifLast: 1,
        composeOpen: false,
        notifSending: false,
        notifForm: blankNotifForm(),

        // Membres
        members: [],
        membersLoading: false,
        membersPage: 1,
        membersLast: 1,
        membersTotal: 0,
        memberQuery: '',
        memberBusyId: null,
        viewMember: null,
        _membersToken: 0,

        _ready: false,
        _offs: [],
        _seen: new Set(),
        _chatToken: 0,
        transferringId: null,
        get selected() {
            return this.groups.find((g) => g.id === this.selectedId) || null;
        },
        get filteredGroups() {
            const q = this.filter.trim().toLocaleLowerCase();
            return q ? this.groups.filter((g) => String(g.name).toLocaleLowerCase().includes(q)) : this.groups;
        },
        get totalUnread() {
            return this.groups.reduce((sum, g) => sum + Number(g.unread_messages || 0), 0);
        },

        initialize(el) {
            if (this._ready) return;
            this._ready = true;
            this.groups = JSON.parse(el.dataset.groups || '[]');
            this.csrfToken = el.dataset.csrf || '';
            this.currentUserId = Number(el.dataset.userId || 0);

            const realtime = Alpine.store('realtime');
            if (realtime?.on) {
                this._offs.push(realtime.on('message', (data) => this.onRealtimeMessage(data)));
                this._offs.push(realtime.on('notification', () => {
                    if (this.selected && this.tab === 'notifications') this.loadNotifications(1);
                }));
            }
            const status = (event) => { this.realtimeOn = Boolean(event.detail?.connected); };
            window.addEventListener('app:realtime-status', status);
            this._offs.push(() => window.removeEventListener('app:realtime-status', status));
            this.realtimeOn = Boolean(realtime?.connected);
        },

        destroy() {
            this._offs.forEach((off) => off?.());
            this._offs = [];
            this._ready = false;
        },

        // ── Navigation ──
        select(id) {
            if (this.selectedId === id) return;
            this.selectedId = id;
            this.resetChat();
            this.notifs = [];
            this._membersToken++;
            this.members = [];
            this.membersPage = 1;
            this.membersLast = 1;
            this.membersTotal = 0;
            this.memberQuery = '';
            this.viewMember = null;
            this.composeOpen = false;
            this.notifForm = blankNotifForm();
            const group = this.selected;
            this.setTab(group?.conversation_id ? 'chat' : 'overview');
        },
        close() {
            if (this.viewMember) {
                this.viewMember = null; // Échap ferme d'abord la boîte « Voir »
                return;
            }
            this.selectedId = null;
            this.resetChat();
        },
        setTab(tab) {
            this.tab = tab;
            if (tab === 'chat') this.openChat();
            if (tab === 'notifications') this.loadNotifications(1);
            if (tab === 'members') this.loadMembers(1);
        },

        // ── Messagerie ──
        resetChat() {
            this._chatToken++;
            this.messages = [];
            this.hasMore = false;
            this.beforeId = null;
            this.finished = false;
            this.body = '';
            this.image = null;
            this.newBelow = false;
            this.loadingMessages = false;
        },
        isMine(message) {
            return Number(message.sender_id) === this.currentUserId;
        },
        async openChat() {
            const group = this.selected;
            if (!group?.conversation_id || this.loadingMessages || this.messages.length) {
                if (group?.conversation_id) this.markRead(group);
                return;
            }
            const token = ++this._chatToken;
            this.loadingMessages = true;
            const result = await this.request(`/dashboard/conversations/messages?conversation_id=${group.conversation_id}`);
            if (token !== this._chatToken) return;
            this.loadingMessages = false;
            if (!result?.success) {
                Toaster.warning(String(result?.errors || 'Impossible de charger les messages.'));
                return;
            }
            this.messages = (result.data || []).slice().sort((a, b) => Number(a.id) - Number(b.id));
            this.hasMore = Boolean(result.has_more);
            this.beforeId = result.before_id ? Number(result.before_id) : null;
            this.finished = Boolean(result.finished || result.conversation?.finished);
            this.markRead(group);
            this.scrollToBottom();
        },
        async markRead(group) {
            if (!group?.conversation_id) return;
            const result = await this.request('/dashboard/conversations/read', {
                method: 'POST',
                body: { conversation_id: group.conversation_id },
            });
            if (result?.success) {
                group.unread_messages = 0;
                Alpine.store('inbox')?.load?.();
            }
        },
        async loadOlder() {
            const group = this.selected;
            if (!group || !this.beforeId || this.loadingOlder || !this.hasMore) return;
            this.loadingOlder = true;
            const list = document.getElementById('group-messages');
            const oldHeight = list?.scrollHeight || 0;
            const result = await this.request(
                `/dashboard/conversations/messages?conversation_id=${group.conversation_id}&before_id=${this.beforeId}`
            );
            if (result?.success && this.selectedId === group.id) {
                this.messages = [...(result.data || []), ...this.messages];
                this.hasMore = Boolean(result.has_more);
                this.beforeId = result.before_id ? Number(result.before_id) : null;
                Alpine.nextTick(() => { if (list) list.scrollTop = list.scrollHeight - oldHeight; });
            }
            this.loadingOlder = false;
        },
        async startConversation() {
            const group = this.selected;
            if (!group?.can_start_conversation || this.starting) return;
            this.starting = true;
            const result = await this.request('/dashboard/conversations/open', {
                method: 'POST',
                body: { group_id: group.id },
            });
            this.starting = false;
            if (!result?.success) {
                Toaster.warning(String(result?.errors || 'Impossible de démarrer la conversation.'));
                return;
            }
            group.conversation_id = Number(result.data.id);
            group.unread_messages = 0;
            this.openChat();
        },
        chooseImage(event) {
            const file = event.target.files?.[0] || null;
            if (file && (file.size <= 0 || file.size >= 512000 || !['image/jpeg', 'image/png', 'image/webp'].includes(file.type))) {
                Toaster.warning('Choisissez une image JPEG, PNG ou WebP de moins de 500 Ko.');
                event.target.value = '';
                this.image = null;
                return;
            }
            this.image = file;
        },
        clearImage() {
            this.image = null;
            const input = document.getElementById('group-image');
            if (input) input.value = '';
        },
        async send() {
            const group = this.selected;
            if (!group?.conversation_id || this.finished || this.sending || (!this.image && !this.body.trim())) return;
            this.sending = true;
            try {
                const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'x-csrf-token': getCsrfToken() };
                let body;
                if (this.image) {
                    body = new FormData();
                    body.append('conversation_id', String(group.conversation_id));
                    body.append('image', this.image);
                } else {
                    headers['Content-Type'] = 'application/json';
                    body = JSON.stringify({ conversation_id: group.conversation_id, body: this.body });
                }
                const response = await fetch('/dashboard/conversations/send', { method: 'POST', headers, body });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    if (result.sessionExpired) sessionExpired();
                    Toaster.warning(String(result.errors || 'Le message n’a pas pu être envoyé.'));
                    return;
                }
                this.body = '';
                this.clearImage();
                this.upsert(result.data, true);
            } catch (error) {
                if (!error.notified) Toaster.warning(error.message || 'Erreur de connexion.');
            } finally {
                this.sending = false;
            }
        },
        upsert(message, force = false) {
            const id = Number(message.id);
            if (this.messages.some((m) => Number(m.id) === id)) return false;
            this.messages = [...this.messages, message].sort((a, b) => Number(a.id) - Number(b.id));
            if (force || this.isNearBottom()) this.scrollToBottom();
            else this.newBelow = true;
            return true;
        },
        onRealtimeMessage(data) {
            const message = data?.message;
            if (!data?.conversation_id || !message?.id) return;

            const key = String(message.id);
            if (this._seen.has(key)) return;
            this._seen.add(key);
            if (this._seen.size > 500) this._seen.delete(this._seen.values().next().value);

            const group = this.groups.find((g) => Number(g.conversation_id) === Number(data.conversation_id));
            if (!group) return;

            const own = Number(data.sender_id ?? message.sender_id) === this.currentUserId;
            const viewing = this.selectedId === group.id && this.tab === 'chat';

            if (this.selectedId === group.id) this.upsert(message, own);
            if (own) return;

            if (viewing) {
                this.markRead(group);
            } else {
                group.unread_messages = Number(group.unread_messages || 0) + 1;
                Toaster.info(`Nouveau message dans « ${group.name} ».`);
            }
        },
        isNearBottom() {
            const list = document.getElementById('group-messages');
            return !list || list.scrollHeight - list.scrollTop - list.clientHeight < 120;
        },
        scrollToBottom() {
            this.newBelow = false;
            Alpine.nextTick(() => {
                const list = document.getElementById('group-messages');
                if (list) list.scrollTop = list.scrollHeight;
            });
        },
        onScroll() {
            if (this.newBelow && this.isNearBottom()) this.newBelow = false;
        },

        // ── Notifications ──
        async loadNotifications(page = 1, append = false) {
            const group = this.selected;
            if (!group || this.notifLoading) return;
            this.notifLoading = true;
            const result = await this.request(`/dashboard/account/groups/notifications?group_id=${group.id}&page=${page}`);
            this.notifLoading = false;
            if (!result?.success || this.selectedId !== group.id) {
                if (result && !result.success) Toaster.warning(String(result.errors || 'Impossible de charger les notifications.'));
                return;
            }
            this.notifs = append ? [...this.notifs, ...(result.data || [])] : (result.data || []);
            this.notifPage = Number(result.meta?.current_page || 1);
            this.notifLast = Number(result.meta?.last_page || 1);
        },
        async sendNotification() {
            const group = this.selected;
            if (!group?.can_send_notification || this.notifSending) return;
            this.notifSending = true;
            const payload = { group_id: group.id, ...this.notifForm };
            if (!payload.url) delete payload.url;
            const result = await this.request('/dashboard/account/groups/notifications/send', { method: 'POST', body: payload });
            this.notifSending = false;
            if (!result?.success) {
                Toaster.warning(this.flatten(result?.errors) || 'Impossible d’envoyer la notification.');
                return;
            }
            Toaster.success(`${result.message || 'Notification envoyée.'} (${Number(result.recipients || 0)} destinataire(s))`);
            this.notifForm = blankNotifForm();
            this.composeOpen = false;
        },
        async markNotificationRead(n) {
            if (n.read) return;
            const result = await this.request('/dashboard/account/notifications/read', { method: 'POST', body: { id: n.id } });
            if (!result?.success) return;
            n.read = true;
            const store = Alpine.store('notifications');
            if (store && store.notReaded > 0) store.notReaded--;
        },
        typeClass(type) {
            return (TYPE_STYLES[type] || TYPE_STYLES.default)[0];
        },
        typeIcon(type) {
            return (TYPE_STYLES[type] || TYPE_STYLES.default)[1];
        },
        safeUrl(value) {
            const url = String(value || '').trim();
            if (!url) return '';
            if (url.startsWith('/') && !url.startsWith('//')) return url;
            return /^https?:\/\//i.test(url) ? url : '';
        },

        // ── Membres ──
        async loadMembers(page = 1, append = false) {
            const group = this.selected;
            if (!group) return;
            const token = ++this._membersToken;
            this.membersLoading = true;
            const params = new URLSearchParams({ group_id: String(group.id), page: String(page), q: this.memberQuery.trim() });
            const result = await this.request(`/dashboard/account/groups/members?${params.toString()}`);
            if (token !== this._membersToken) return; // une requête plus récente a pris le relais
            this.membersLoading = false;
            if (!result?.success) {
                if (result) Toaster.warning(this.flatten(result.errors) || 'Impossible de charger les membres.');
                return;
            }
            this.members = append ? [...this.members, ...(result.data || [])] : (result.data || []);
            this.membersPage = Number(result.meta?.current_page || 1);
            this.membersLast = Number(result.meta?.last_page || 1);
            this.membersTotal = Number(result.meta?.total || 0);
        },
        async messageMember(member) {
            if (!member?.can_message) return;
            Alpine.store('chatPanel').openUser(member);
        },
        goToConversation(id) {
            window.location.href = `/dashboard/conversations?open=${Number(id)}`;
        },
        async removeMember(member) {
            const group = this.selected;
            if (!group || !member?.can_remove) return;
            const text = `Retirer « ${member.name} » du groupe « ${group.name} » ? Son compte est conservé.`;
            const confirmed = window.Toaster?.confirm
                ? await window.Toaster.confirm(text, { type: 'warning', title: 'Retirer du groupe', confirmText: 'Retirer', cancelText: 'Annuler' })
                : window.confirm(text);
            if (!confirmed) return;

            const result = await this.request('/dashboard/account/groups/members/remove', {
                method: 'POST',
                body: { group_id: group.id, user_id: member.id },
            });
            if (!result?.success) {
                Toaster.warning(this.flatten(result?.errors) || 'Impossible de retirer ce membre.');
                return;
            }
            this.members = this.members.filter((item) => item.id !== member.id);
            this.membersTotal = Math.max(0, this.membersTotal - 1);
            group.member_count = Number(result.member_count ?? Math.max(0, group.member_count - 1));
            if (this.viewMember?.id === member.id) this.viewMember = null;
            Toaster.success(result.message || 'Membre retiré.');
        },
        async transferOwnership(member) {
            const group = this.selected;
            if (!group?.is_owner || !member || member.is_owner || this.transferringId !== null) return;
            const text = `Transférer la propriété du groupe « ${group.name} » à « ${member.name} » ? Vous deviendrez administrateur et ne serez plus propriétaire.`;
            const confirmed = window.Toaster?.confirm
                ? await window.Toaster.confirm(text, { type: 'warning', title: 'Transférer la propriété', confirmText: 'Transférer', cancelText: 'Annuler' })
                : window.confirm(text);
            if (!confirmed) return;

            this.transferringId = member.id;
            const result = await this.request('/dashboard/account/groups/transfer-ownership', {
                method: 'POST',
                body: { group_id: group.id, user_id: member.id },
            });
            this.transferringId = null;
            if (!result?.success) {
                Toaster.warning(this.flatten(result?.errors) || 'Impossible de transférer la propriété.');
                return;
            }
            // Le serveur renvoie idéalement le groupe mis à jour (is_owner, can_leave, administrators…)
            if (result.group) Object.assign(group, result.group);
            else { group.is_owner = false; group.is_admin = true; group.can_leave = true; }
            this.viewMember = null;
            this.loadMembers(1);
            Toaster.success(result.message || 'Propriété transférée.');
        },
        formatDate(value) {
            if (!value) return '—';
            const date = new Date(String(value).replace(' ', 'T'));
            return Number.isNaN(date.getTime())
                ? '—'
                : date.toLocaleDateString('fr-FR', { year: 'numeric', month: 'long', day: 'numeric' });
        },

        // ── Quitter ──
        async leave(group) {
            if (!group?.can_leave || this.leavingId !== null) return;
            const confirmed = window.Toaster?.confirm
                ? await window.Toaster.confirm(`Quitter le groupe « ${group.name} » ?`, {
                    type: 'warning', title: 'Quitter le groupe', confirmText: 'Quitter', cancelText: 'Annuler',
                })
                : window.confirm(`Quitter le groupe « ${group.name} » ?`);
            if (!confirmed) return;

            this.leavingId = group.id;
            const result = await this.request('/dashboard/account/groups/leave', { method: 'POST', body: { group_id: group.id } });
            this.leavingId = null;
            if (!result?.success) {
                Toaster.warning(this.flatten(result?.errors) || 'Impossible de quitter le groupe.');
                return;
            }
            this.close();
            this.groups = this.groups.filter((item) => item.id !== group.id);
            Toaster.success(result.message || 'Vous avez quitté le groupe.');
        },

        // ── Réseau ──
        flatten(errors) {
            return Toaster.format(errors);
        },
        async request(url, options = {}) {
            try {
                const data = await api.request(options.method || 'GET', url, {
                    body: options.body || undefined,
                    signal: options.signal,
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