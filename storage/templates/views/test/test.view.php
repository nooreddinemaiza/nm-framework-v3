@layout('app')
<!-- @cdn('scripts','/dashboard/assets/scripts/functions.js') -->
@script('js', 'api-client.js')

<script>
    /**
     * api-client.examples.js — Exemples d'utilisation de window.api (api-client.js)
     *
     * Chaque exemple est une fonction indépendante. Les URLs (/api/...) sont fictives :
     * adaptez-les à vos routes. Ce fichier est une documentation exécutable, pas du code
     * à charger en production.
     *
     * Sommaire
     *  1. Lectures (GET) ............ simple, paramètres, texte, blob, réponse complète
     *  2. Écritures ................. POST JSON, PUT/PATCH/DELETE, FormData, formulaire encodé
     *  3. Contrôle d'une requête .... timeout, annulation, retries, en-têtes
     *  4. Gestion des erreurs ....... tous les codes d'ApiError
     *  5. Cas spéciaux .............. session expirée, 419 (CSRF), réseau, origine interdite
     *  6. Configuration ............. sous-clients, baseUrl, origines autorisées
     *  7. Intégration Alpine.js ..... composant complet
     *  8. Requêtes parallèles
     */

    /* ====================================================================== */
    /* 0. Gestionnaire d'erreurs central (réutilisé par les exemples)          */
    /* ====================================================================== */

    /**
     * Codes possibles de ApiError.code :
     *   HTTP_ERROR       réponse 4xx/5xx           (status, data renseignés)
     *   SESSION_EXPIRED  réponse avec sessionExpired:true (window.sessionExpired() déjà appelée)
     *   CSRF_MISMATCH    419 persistant après rafraîchissement du jeton
     *   CSRF_MISSING     aucun jeton disponible pour une requête POST/PUT/PATCH/DELETE
     *   NETWORK_ERROR    pas de réponse (hors-ligne, DNS, CORS…)
     *   TIMEOUT          délai dépassé
     *   ABORTED          annulée par votre AbortSignal
     *   INVALID_JSON     corps déclaré JSON mais illisible
     *   INVALID_URL      chemin vide ou impossible à résoudre
     *   FORBIDDEN_ORIGIN origine non autorisée (le jeton CSRF n'est jamais envoyé ailleurs)
     */
    function handleApiError(error, {
        notify = console.error
    } = {}) {
        if (!(error instanceof ApiError)) throw error; // bug applicatif : ne pas l'avaler

        switch (error.code) {
            case 'SESSION_EXPIRED':
                return null; // déjà géré par window.sessionExpired() → ne rien afficher de plus
            case 'ABORTED':
                return null; // annulation volontaire
            case 'TIMEOUT':
            case 'NETWORK_ERROR':
                notify('Connexion impossible. Vérifiez votre réseau puis réessayez.');
                return null;
            case 'CSRF_MISMATCH':
            case 'CSRF_MISSING':
                notify('Votre page est périmée. Rechargez-la puis réessayez.');
                return null;
            case 'HTTP_ERROR':
                if (error.status === 422) return error.data?.errors ?? {}; // erreurs de validation par champ
                if (error.status === 403) notify('Action non autorisée.');
                else if (error.status === 404) notify('Élément introuvable.');
                else if (error.status >= 500) notify('Erreur serveur, réessayez plus tard.');
                else notify(error.message);
                return null;
            default:
                notify(error.message);
                return null;
        }
    }

    /* ====================================================================== */
    /* 1. Lectures (GET)                                                       */
    /* ====================================================================== */

    // 1.1 GET simple : retourne directement le JSON décodé
    async function exGetSimple() {
        const user = await api.get('/api/users/42');
        return user; // ex. { id: 42, name: '…' }
    }

    // 1.2 Paramètres de requête : null/undefined ignorés, tableaux répétés, dates en ISO
    async function exGetParams() {
        return api.get('/api/users', {
            params: {
                page: 2,
                q: 'dupont & fils', // encodage automatique
                role: ['admin', 'editor'], // → ?role=admin&role=editor
                since: new Date('2026-01-01'), // → ISO 8601
                archived: null, // ignoré
            },
        });
    }

    // 1.3 Réponse vide (204) → null
    async function exGetEmpty() {
        const result = await api.get('/api/notifications/unread');
        return result ?? []; // null si 204 ou corps vide
    }

    // 1.4 Réponse texte (ex. export CSV)
    async function exGetText() {
        return api.get('/api/export/users.csv', {
            responseType: 'text'
        });
    }

    // 1.5 Téléchargement d'un fichier (blob)
    async function exDownload() {
        const blob = await api.get('/api/reports/42/pdf', {
            responseType: 'blob',
            timeout: 120000
        });
        const url = URL.createObjectURL(blob);
        const a = Object.assign(document.createElement('a'), {
            href: url,
            download: 'rapport.pdf'
        });
        a.click();
        URL.revokeObjectURL(url);
    }

    // 1.6 Réponse complète : données + statut + en-têtes (pagination, ETag, etc.)
    async function exFullResponse() {
        const {
            data,
            status,
            headers
        } = await api.get('/api/users', {
            fullResponse: true
        });
        console.log(status, headers.get('X-Total-Count'), data);
    }

    /* ====================================================================== */
    /* 2. Écritures                                                            */
    /* ====================================================================== */

    // 2.1 POST JSON : un objet/tableau est sérialisé et Content-Type est posé automatiquement
    async function exPost() {
        return api.post('/api/groups', {
            name: 'Équipe Produit',
            members: [1, 2, 3]
        });
    }

    // 2.2 PUT / PATCH / DELETE
    async function exPutPatchDelete() {
        await api.put('/api/groups/7', {
            name: 'Renommé',
            members: [1, 2]
        }); // remplacement complet
        await api.patch('/api/groups/7', {
            name: 'Nouveau nom'
        }); // modification partielle
        await api.delete('/api/groups/7'); // suppression
    }

    // 2.3 Upload avec FormData : NE PAS poser Content-Type (le navigateur ajoute la boundary)
    async function exUpload(file) {
        const form = new FormData();
        form.append('avatar', file);
        form.append('alt', 'Photo de profil');
        return api.post('/api/users/42/avatar', form, {
            timeout: 120000
        });
    }

    // 2.4 Formulaire encodé classique
    async function exUrlEncoded() {
        const body = new URLSearchParams({
            login: 'alice',
            remember: '1'
        });
        return api.post('/auth/login', body); // Content-Type: application/x-www-form-urlencoded posé par fetch
    }

    // 2.5 Soumission d'un <form> existant
    async function exFromFormElement(formEl) {
        return api.post(formEl.action, new FormData(formEl));
    }

    /* ====================================================================== */
    /* 3. Contrôle d'une requête                                               */
    /* ====================================================================== */

    // 3.1 Timeout propre à une requête (30 s par défaut)
    async function exTimeout() {
        return api.get('/api/slow-report', {
            timeout: 5000
        });
    }

    // 3.2 Annulation : recherche au fil de la frappe, seule la dernière requête compte
    let searchController = null;
    async function exSearchAsYouType(term) {
        searchController?.abort(); // annule la précédente
        searchController = new AbortController();
        try {
            return await api.get('/api/search', {
                params: {
                    q: term
                },
                signal: searchController.signal
            });
        } catch (e) {
            if (e.code === 'ABORTED') return null; // normal : remplacée par une requête plus récente
            throw e;
        }
    }

    // 3.3 Retries
    //  - GET/HEAD/OPTIONS : 2 retries par défaut (réseau, timeout, 408/429/502/503/504,
    //    avec Retry-After respecté et backoff exponentiel + jitter)
    //  - POST/PUT/PATCH/DELETE : AUCUN retry automatique (risque de double exécution)
    async function exRetries() {
        await api.get('/api/status', {
            retries: 5
        }); // plus de tentatives
        await api.get('/api/status', {
            retries: 0
        }); // aucune tentative supplémentaire
    }

    // 3.4 Retry volontaire d'une écriture : uniquement si le serveur déduplique (clé d'idempotence)
    async function exIdempotentPost(order) {
        const key = crypto.randomUUID(); // même clé pour toutes les tentatives
        return api.post('/api/orders', order, {
            retries: 2,
            headers: {
                'Idempotency-Key': key
            },
        });
    }

    // 3.5 En-têtes personnalisés
    //     x-csrf-token, Accept et X-Requested-With sont toujours imposés par le client :
    //     toute tentative de les surcharger est ignorée.
    async function exHeaders() {
        return api.get('/api/users', {
            headers: {
                'Accept-Language': 'fr-FR',
                'X-Request-Id': crypto.randomUUID(),
                Accept: 'text/html', // ← ignoré, reste application/json
                'x-csrf-token': 'forgé', // ← ignoré, le vrai jeton est envoyé
            },
        });
    }

    /* ====================================================================== */
    /* 4. Gestion des erreurs                                                  */
    /* ====================================================================== */

    // 4.1 Modèle de base
    async function exErrorBasic() {
        try {
            return await api.get('/api/users/999');
        } catch (e) {
            handleApiError(e);
            return null;
        }
    }

    // 4.2 Validation (422) : afficher les erreurs champ par champ
    async function exValidation(values) {
        try {
            await api.post('/api/users', values);
            return {
                ok: true
            };
        } catch (e) {
            const fieldErrors = handleApiError(e); // { email: ['Déjà utilisé'], … } si 422
            return {
                ok: false,
                fieldErrors
            };
        }
    }

    // 4.3 Inspecter une erreur en détail
    async function exErrorDetails() {
        try {
            await api.delete('/api/groups/7');
        } catch (e) {
            if (e instanceof ApiError) {
                console.log({
                    code: e.code, // 'HTTP_ERROR'
                    status: e.status, // 403
                    message: e.message, // message du serveur (data.message / data.error) ou « Erreur 403 »
                    data: e.data, // corps complet de la réponse
                    url: e.url, // chemin appelé
                    method: e.method, // 'DELETE'
                    cause: e.cause, // erreur d'origine (réseau, JSON…) quand elle existe
                    isNetwork: e.isNetwork, // true pour NETWORK_ERROR et TIMEOUT
                });
            }
        }
    }

    // 4.4 Réponse non-JSON (page HTML d'un proxy, maintenance…)
    //     Si le serveur ne renvoie pas du JSON, data vaut { __raw: '<texte>' }
    async function exNonJson() {
        try {
            await api.get('/api/maintenance-sensitive');
        } catch (e) {
            if (e.status === 503 && e.data?.__raw) console.warn('Page de maintenance reçue');
        }
    }

    /* ====================================================================== */
    /* 5. Cas spéciaux                                                         */
    /* ====================================================================== */

    // 5.1 Session expirée
    //     Le serveur répond { sessionExpired: true } (avec n'importe quel statut) :
    //       → window.sessionExpired() est appelée (une seule fois sur 2 s, même si
    //         plusieurs requêtes échouent en parallèle),
    //       → la promesse est rejetée avec code 'SESSION_EXPIRED'.
    async function exSessionExpired() {
        try {
            await api.get('/api/me');
        } catch (e) {
            if (e.code === 'SESSION_EXPIRED') return; // ne rien faire d'autre : sessionExpired() a déjà agi
            throw e;
        }
    }

    // 5.2 Jeton CSRF expiré (419)
    //     Automatique : le client appelle window.refreshCsrfToken() (si elle existe, une seule
    //     fois même en parallèle), relit window.getCsrfToken() et rejoue la requête UNE fois
    //     — y compris un POST, puisque le serveur a refusé avant tout traitement.
    //     Si le 419 persiste → code 'CSRF_MISMATCH'.
    //
    //     Exemple de fonction de rafraîchissement à fournir côté page :
    //       window.refreshCsrfToken = async () => {
    //         const r = await fetch('/csrf-token', { credentials: 'same-origin' });
    //         document.querySelector('meta[name=csrf-token]').content = (await r.json()).token;
    //       };
    //     (ou via api.create({ refreshCsrfToken: async () => { … } }), voir 6.1)
    async function exCsrfExpired() {
        try {
            await api.post('/api/groups', {
                name: 'Test'
            }); // un 419 est rattrapé en silence
        } catch (e) {
            if (e.code === 'CSRF_MISMATCH') alert('Rechargez la page.');
        }
    }

    // 5.3 Jeton CSRF absent : aucune requête d'écriture n'est envoyée sans jeton
    async function exCsrfMissing() {
        try {
            await api.post('/api/groups', {
                name: 'Test'
            });
        } catch (e) {
            if (e.code === 'CSRF_MISSING') console.warn('Pas de jeton : requête non envoyée');
        }
    }

    // 5.4 Réseau coupé / timeout
    async function exNetwork() {
        try {
            await api.get('/api/status', {
                timeout: 3000
            });
        } catch (e) {
            if (e.code === 'NETWORK_ERROR') console.warn('Hors ligne');
            if (e.code === 'TIMEOUT') console.warn('Trop long');
            // Pour un GET, 2 nouvelles tentatives ont déjà eu lieu avant d'arriver ici.
        }
    }

    // 5.5 Origine interdite : protège le jeton CSRF contre toute fuite
    async function exForbiddenOrigin() {
        try {
            await api.get('https://autre-site.example/api'); // origine ≠ page courante
        } catch (e) {
            console.log(e.code); // 'FORBIDDEN_ORIGIN' — rien n'a été envoyé
        }
    }

    // 5.6 Corps JSON invalide
    async function exInvalidJson() {
        try {
            await api.get('/api/broken');
        } catch (e) {
            if (e.code === 'INVALID_JSON') console.error('Le serveur a envoyé du JSON illisible', e.status);
        }
    }

    /* ====================================================================== */
    /* 6. Configuration                                                        */
    /* ====================================================================== */

    // 6.1 Sous-client avec ses propres réglages (api lui-même est immuable)
    const adminApi = api.create({
        baseUrl: '/api/admin', // api.get('users') → /api/admin/users
        timeout: 10000,
        retries: 1,
        retryDelay: 500,
        refreshCsrfToken: async () => {
            const r = await fetch('/csrf-token', {
                credentials: 'same-origin'
            });
            document.querySelector('meta[name=csrf-token]').content = (await r.json()).token;
        },
    });
    async function exSubClient() {
        return adminApi.get('users', {
            params: {
                page: 1
            }
        });
    }

    // 6.2 Autoriser une origine externe de confiance (ex. API interne sur un sous-domaine)
    //     Pour une origine externe, les cookies ne sont pas envoyés (credentials: 'omit'),
    //     mais le jeton CSRF l'est : n'autorisez que des origines que vous contrôlez.
    const internalApi = api.create({
        allowedOrigins: ['https://api.mon-domaine.tld']
    });
    async function exExternalOrigin() {
        return internalApi.get('https://api.mon-domaine.tld/v1/ping');
    }

    // 6.3 Personnaliser statuts rejoués et méthodes rejouables
    const strictApi = api.create({
        retryStatuses: [503], // seulement 503
        retryMethods: ['GET'], // pas HEAD/OPTIONS
        csrfStatuses: [419, 403], // traiter aussi 403 comme « jeton invalide » si votre serveur le fait
    });

    /* ====================================================================== */
    /* 7. Intégration Alpine.js                                                */
    /* ====================================================================== */

    // <div x-data="groupsList()" x-init="load()"> … </div>
    function groupsList() {
        return {
            items: [],
            loading: false,
            error: null,
            fieldErrors: {},
            controller: null,

            async load(page = 1) {
                this.controller?.abort();
                this.controller = new AbortController();
                this.loading = true;
                this.error = null;
                try {
                    this.items = await api.get('/api/groups', {
                        params: {
                            page
                        },
                        signal: this.controller.signal
                    });
                } catch (e) {
                    handleApiError(e, {
                        notify: (m) => {
                            this.error = m;
                        }
                    });
                } finally {
                    this.loading = false;
                }
            },

            async create(values) {
                this.fieldErrors = {};
                try {
                    const group = await api.post('/api/groups', values);
                    this.items.push(group);
                    return true;
                } catch (e) {
                    this.fieldErrors = handleApiError(e, {
                        notify: (m) => {
                            this.error = m;
                        }
                    }) ?? {};
                    return false;
                }
            },

            async remove(group) {
                const before = this.items;
                this.items = this.items.filter((g) => g.id !== group.id); // mise à jour optimiste
                try {
                    await api.delete(`/api/groups/${encodeURIComponent(group.id)}`);
                } catch (e) {
                    this.items = before; // retour arrière
                    handleApiError(e, {
                        notify: (m) => {
                            this.error = m;
                        }
                    });
                }
            },

            destroy() {
                this.controller?.abort();
            }, // à appeler au démontage
        };
    }

    /* ====================================================================== */
    /* 8. Requêtes parallèles                                                  */
    /* ====================================================================== */

    // 8.1 Tout ou rien
    async function exAll() {
        const [me, groups, stats] = await Promise.all([
            api.get('/api/me'),
            api.get('/api/groups'),
            api.get('/api/stats'),
        ]);
        return {
            me,
            groups,
            stats
        };
    }

    // 8.2 Résultats partiels tolérés
    //     Si la session expire, window.sessionExpired() n'est appelée qu'une fois pour les trois.
    async function exAllSettled() {
        const [me, groups, stats] = await Promise.allSettled([
            api.get('/api/me'),
            api.get('/api/groups'),
            api.get('/api/stats'),
        ]);
        return {
            me: me.status === 'fulfilled' ? me.value : null,
            groups: groups.status === 'fulfilled' ? groups.value : [],
            stats: stats.status === 'fulfilled' ? stats.value : null,
        };
    }
</script>