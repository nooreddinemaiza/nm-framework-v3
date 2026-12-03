document.addEventListener('alpine:init', () => {
    Alpine.store('inbox', {
        // URLs : adapter si vos routes diffèrent
        _urls: {
            inbox: '/dashboard/conversations/inbox',
            send: '/dashboard/conversations/send',
            markRead: '/dashboard/conversations/read',
            markAllRead: '/dashboard/conversations/read-all',
        },
        stopLoading: false,
        open: false,
        unread: 0,              // total des messages non lus (serveur)
        items: [],              // une ligne par conversation, 5 max
        moreConversations: 0,   // conversations non lues non affichées
        loading: false,
        loaded: false,          // au moins un chargement réussi (pour le squelette)
        error: false,
        pulse: false,           // petite animation du badge à l'arrivée d'un message

        // Actions
        replyingTo: null,       // conversation_id dont la zone de réponse est ouverte
        replyText: '',
        sending: false,
        busyId: null,           // conversation_id en cours de "marquer comme lu"
        markingAll: false,

        _off: null,
        _abortController: null,
        _lastRequestAt: 0,
        _lastLoadedAt: 0,
        _minInterval: 400,
        _maxReplyLength: 4000,  // = MAX_MESSAGE_CHARS côté serveur
        _pollTimer: null,
        _pulseTimer: null,
        _baseTitle: '',
        _onVisibility: null,

        init() {
            if (window.messagingServiceEnabled === false) {
                this.stopLoading = true;
                this.loaded = true;
                return;
            }

            const realtime = Alpine.store('realtime');
            if (!realtime) {
                console.warn('[inbox] realtime store indisponible');
            } else {
                // Nouveau message (direct ou groupe) => rafraîchit badge + liste
                this._off = realtime.on('message', () => {
                    this._pulse();
                    this.load();
                });
            }
            // Compteur dans le titre de l'onglet : "(3) Titre"
            this._baseTitle = document.title.replace(/^\(\d+\+?\)\s*/, '');
            Alpine.effect(() => this._syncTitle(this.unread));

            // Filet de sécurité si le temps réel est coupé : poll léger + rafraîchissement
            // au retour sur l'onglet.
            this._pollTimer = setInterval(() => {
                if (document.visibilityState === 'visible') this.load();
            }, 60000);
            this._onVisibility = () => {
                if (document.visibilityState === 'visible' && Date.now() - this._lastLoadedAt > 15000) {
                    this.load();
                }
            };
            document.addEventListener('visibilitychange', this._onVisibility);

            // Badge correct dès l'affichage de la page
            this.load();
        },

        destroy() {
            this._off?.();
            clearInterval(this._pollTimer);
            clearTimeout(this._pulseTimer);
            if (this._onVisibility) document.removeEventListener('visibilitychange', this._onVisibility);
        },

        async toggle() {
            this.open = !this.open;
            if (this.open) {
                await this.load();
            } else {
                this.cancelReply();
            }
        },

        close() {
            this.open = false;
            this.cancelReply();
        },

        // ---------------------------------------------------------------
        // Lecture
        // ---------------------------------------------------------------
        async load() {
            if (this.stopLoading) return;
            if (this._abortController) this._abortController.abort();

            const elapsed = Date.now() - this._lastRequestAt;
            if (elapsed < this._minInterval) {
                await new Promise(r => setTimeout(r, this._minInterval - elapsed));
            }

            const controller = new AbortController();
            this._abortController = controller;
            this._lastRequestAt = Date.now();
            this.loading = true;

            try {
                const result = await api.get(this._urls.inbox, { signal: controller.signal });

                // Plus de response.ok : si on est ici, le statut est 2xx.
                if (result.success) {
                    this.items = (result.data ?? []).slice(0, 5);
                    this.unread = typeof result.unreadCount === 'number' ? result.unreadCount : 0;
                    this.moreConversations = result.moreConversations ?? 0;
                    this.error = false;
                    this.loaded = true;
                    this._lastLoadedAt = Date.now();

                    if (this.replyingTo !== null && !this.items.some(m => m.conversation_id === this.replyingTo)) {
                        this.cancelReply();
                    }
                } else {
                    this.error = true;
                    if (result.errors) Toaster.warning(result.errors);
                }
            } catch (error) {
                if (error.code === 'SESSION_EXPIRED') { this.stopLoading = true; sessionExpired(); return; }
                if (error.code === 'ABORTED') return;
                this.error = true;
                if (error.code === 'ENDPOINT_BLOCKED' || error.code === 'DEPENDENCY_FAILED'
                    || error.code === 'SERVICE_UNAVAILABLE') return;  // pas de toast, le client a déjà tranché
                if (this.open) Toaster.warning('Erreur de connexion. Veuillez réessayer.');
            } finally {
                if (this._abortController === controller) this.loading = false;
            }
        },

        // ---------------------------------------------------------------
        // Marquer comme lu
        // ---------------------------------------------------------------
        async markRead(m) {
            if (this.busyId !== null || this.markingAll) return;
            this.busyId = m.conversation_id;

            try {
                if (await this._post(this._urls.markRead, { conversation_id: m.conversation_id })) {
                    this._removeConversation(m.conversation_id);
                    await this.load(); // resynchronise total + complète la liste
                }
            } finally {
                this.busyId = null;
            }
        },

        async markAllAsRead() {
            if (this.markingAll || this.unread <= 0) return;
            this.markingAll = true;

            try {
                if (await this._post(this._urls.markAllRead, {})) {
                    this.items = [];
                    this.unread = 0;
                    this.moreConversations = 0;
                    this.cancelReply();
                    await this.load();
                }
            } finally {
                this.markingAll = false;
            }
        },

        // ---------------------------------------------------------------
        // Réponse rapide
        // ---------------------------------------------------------------
        openReply(m) {
            if (this.replyingTo === m.conversation_id) {
                this.cancelReply();
                return;
            }
            this.replyingTo = m.conversation_id;
            this.replyText = '';
        },

        cancelReply() {
            this.replyingTo = null;
            this.replyText = '';
        },

        get canSendReply() {
            const len = this.replyText.trim().length;
            return !this.sending && len > 0 && len <= this._maxReplyLength;
        },

        async sendReply(m) {
            if (!this.canSendReply) return;

            this.sending = true;
            try {
                const sent = await this._post(this._urls.send, {
                    conversation_id: m.conversation_id,
                    body: this.replyText.trim(),
                });

                if (sent) {
                    // Répondre = avoir lu
                    await this._post(this._urls.markRead, { conversation_id: m.conversation_id });
                    this._removeConversation(m.conversation_id);
                    this.cancelReply();
                    if (typeof Toaster.success === 'function') Toaster.success('Message envoyé.');
                    await this.load();
                }
            } finally {
                this.sending = false;
            }
        },

        // ---------------------------------------------------------------
        // Utilitaires
        // ---------------------------------------------------------------
        initials(name) {
            const parts = String(name ?? '').trim().split(/\s+/).filter(Boolean);
            if (parts.length === 0) return '?';
            const first = parts[0][0] ?? '';
            const second = parts.length > 1 ? parts[parts.length - 1][0] : '';
            return (first + second).toUpperCase();
        },

        get unreadCount() {
            return this.unread;
        },

        get itemsCount() {
            return this.items.length;
        },

        _removeConversation(conversationId) {
            this.items = this.items.filter(i => i.conversation_id !== conversationId);
        },

        // POST JSON + CSRF. Retourne true si success.
        async _post(url, payload) {
            try {
                const result = await api.post(url, payload);
                if (!result.success) {
                    if (result.errors) Toaster.warning(result.errors);
                    return false;
                }
                return true;
            } catch (error) {
                if (error.code === 'SESSION_EXPIRED') { this.stopLoading = true; sessionExpired(); return false; }
                if (!error.notified && error.data?.errors) Toaster.warning(error.data.errors);
                return false;
            }
        },

        _pulse() {
            this.pulse = true;
            clearTimeout(this._pulseTimer);
            this._pulseTimer = setTimeout(() => (this.pulse = false), 1500);
        },

        _syncTitle(count) {
            const prefix = count > 0 ? `(${count > 99 ? '99+' : count}) ` : '';
            document.title = prefix + this._baseTitle;
        },
    });
    Alpine.store('notifications', {
        // ------------------------------------------------------------------
        // URLs (chemins relatifs : même origine garantie, api-client valide)
        // ------------------------------------------------------------------
        _urls: {
            list: '/dashboard/account/notifications/news',
            unread: '/dashboard/account/notifications/unreadcount',
            read: '/dashboard/account/notifications/read',
            readAll: '/dashboard/account/notifications/readAll',
        },

        loading: false,
        stopLoading: false,
        open: false,
        _searchDebounce: null,
        _abortController: null,
        _lastRequestAt: 0,
        _minInterval: 400,
        notReaded: 0,
        items: [],
        attempt: 0,
        error: false,                 // ✅ déclaré (utilisé dans le catch)

        // --- Flags liés au WebSocket ---
        realtime: null,               // ✅ résolu dans init(), pas dans le littéral
        _wsConnected: false,
        _wsHasData: false,
        _connecting: false,
        _reconnectTimer: null,
        _off: null,

        init() {
            this.realtime = Alpine.store('realtime');
            if (!this.realtime) {
                console.warn('[notifications] realtime store indisponible');
                return;
            }
            this._off = this.realtime.on('notification', () => this.load());
        },

        destroy() { this._off?.(); },

        push(data) {
            if (this.items.some((i) => String(i.id) === String(data.id))) return;
            this.items = [data, ...this.items].slice(0, 100);
            this.notReaded++;
        },

        async toggle() {
            this.open = !this.open;
            if (this.open) await this.load();
        },

        async close() {
            this.open = false;
        },

        // ------------------------------------------------------------------
        // Charger la liste des notifications
        // ------------------------------------------------------------------
        async load() {
            if (this.stopLoading) return;
            if (this._abortController) this._abortController.abort();

            const elapsed = Date.now() - this._lastRequestAt;
            if (elapsed < this._minInterval) {
                await new Promise(r => setTimeout(r, this._minInterval - elapsed));
            }

            const controller = new AbortController();      // ✅ variable locale définie
            this._abortController = controller;
            this._lastRequestAt = Date.now();
            this.loading = true;

            try {
                const result = await api.get(this._urls.list, { signal: controller.signal });

                // Le client lève une ApiError pour tout statut non-2xx :
                // si on est ici, la réponse est OK. Reste à vérifier le contrat applicatif.
                if (result.success) {
                    this.items = result.data ?? [];
                    this.notReaded = typeof result.unreadCount === 'number'
                        ? result.unreadCount
                        : this.items.filter(n => !n.read).length;
                    this.error = false;
                } else {
                    this.error = true;
                    if (result.errors) Toaster.warning(result.errors);
                }
            } catch (error) {
                // SESSION_EXPIRED est déjà dédupliqué côté client (fenêtre 2 s)
                if (error.code === 'SESSION_EXPIRED') { this.stopLoading = true; return; }
                if (error.code === 'ABORTED') return;      // requête remplacée par une plus récente
                this.error = true;
                // Le corps JSON d'erreur est dans error.data
                if (!error.notified) {
                    if (error.data?.errors) Toaster.warning(error.data.errors);
                    else Toaster.warning('Erreur de connexion. Veuillez réessayer.');
                }
            } finally {
                if (this._abortController === controller) this.loading = false;
            }
        },

        // ------------------------------------------------------------------
        // Compteur non-lus (poll léger)
        // ------------------------------------------------------------------
        async loadNotReadedCount() {
            if (this.stopLoading) return;
            // Si le WS pousse déjà, inutile d'interroger le serveur en HTTP.
            if (this._wsConnected && this._wsHasData) return;

            if (this._abortController) this._abortController.abort();

            const elapsed = Date.now() - this._lastRequestAt;
            if (elapsed < this._minInterval) {
                await new Promise(r => setTimeout(r, this._minInterval - elapsed));
            }

            const controller = new AbortController();
            this._abortController = controller;
            this._lastRequestAt = Date.now();

            try {
                const result = await api.get(this._urls.unread, { signal: controller.signal });

                if (result.success) {
                    this.notReaded = typeof result.data === 'number' ? result.data : 0;
                } else if (result.errors) {
                    Toaster.warning(result.errors);
                }
            } catch (error) {
                if (error.code === 'SESSION_EXPIRED') { this.stopLoading = true; return; }
                if (error.code === 'ABORTED') return;
                // Poll d'arrière-plan : on reste discret, pas de toast systématique
            } finally {
                if (this._abortController === controller) this.loading = false;
            }
        },

        get unreadCount() {
            return this.items.filter(n => !n.read).length;
        },

        // ------------------------------------------------------------------
        // Marquer une notification comme lue
        // ------------------------------------------------------------------
        async markAsRead(id, alreadyAsRead) {
            if (alreadyAsRead || this.stopLoading) return;

            try {
                // Le client injecte x-csrf-token, Content-Type, X-Requested-With.
                const result = await api.post(this._urls.read, { id });

                if (!result.success) {
                    if (result.errors) Toaster.warning(result.errors);
                    return;
                }

                if (this.notReaded > 0) this.notReaded--;
                const n = this.items.find(n => n.id === id);
                if (n) n.read = true;
            } catch (error) {
                if (error.code === 'SESSION_EXPIRED') { this.stopLoading = true; return; }
                if (error.code === 'ABORTED') return;
                if (!error.notified && error.data?.errors) Toaster.warning(error.data.errors);
                else Toaster.warning('Erreur de connexion. Veuillez réessayer.');
            }
        },

        // ------------------------------------------------------------------
        // Tout marquer comme lu
        // ------------------------------------------------------------------
        async markAllAsRead() {
            if (this.unreadCount <= 0 || this.stopLoading) return;

            try {
                const result = await api.post(this._urls.readAll, {});

                if (!result.success) {
                    if (result.errors) Toaster.warning(result.errors);
                    return;
                }

                this.notReaded = 0;
                // ⚠️ unreadCount est un getter : on ne peut pas l'assigner.
                // On met à jour la source de vérité : les items.
                this.items.forEach(n => { n.read = true; });
            } catch (error) {
                if (error.code === 'SESSION_EXPIRED') { this.stopLoading = true; return; }
                if (error.code === 'ABORTED') return;
                if (!error.notified && error.data?.errors) Toaster.warning(error.data.errors);
                else Toaster.warning('Erreur de connexion. Veuillez réessayer.');
            }
        },

        view(id, alreadyAsRead) {
            this.markAsRead(id, alreadyAsRead);
        },

        viewAll() {
            console.log('Aller vers la page de toutes les notifications');
        },

        formatDate(dateString) {
            return new Date(dateString).toLocaleDateString('fr-FR', {
                year: 'numeric',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            });
        },
    });
});

document.addEventListener('DOMContentLoaded', () => {
    Alpine.store('notifications').loadNotReadedCount();
});