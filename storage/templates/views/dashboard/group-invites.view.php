<?php
/**
 * Page d'acceptation d'un lien d'invitation : /dashboard/groups/join?token=…
 * Variables attendues : $token (string), $csrf_token (string).
 */
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section x-cloak x-data="{ get j() { return $store.groupJoin } }" x-init="$store.groupJoin.initialize($el)"
    data-token="<?= $escape($token ?? '') ?>"
    class=" mx-auto flex min-h-[60vh] max-w-xl items-center px-3 py-8 sm:px-4">

    <div
        class="w-full overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">

        <!-- Chargement -->
        <div x-show="j.state === 'loading'"
            class="flex flex-col items-center gap-3 px-6 py-16 text-slate-500 dark:text-slate-400">
            <i class="fa-solid fa-circle-notch fa-spin text-2xl"></i>
            <p class="text-sm">Vérification de l’invitation…</p>
        </div>

        <!-- Invitation valide -->
        <div x-show="j.state === 'ready'" class="space-y-5 p-6 sm:p-8">
            <div class="flex items-center gap-4">
                <span
                    class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-gradient-to-br from-indigo-500 to-violet-500 text-2xl font-semibold uppercase text-white">
                    <template x-if="j.group.image_url"><img :src="j.group.image_url" :alt="j.group.name"
                            class="h-full w-full object-cover"></template>
                    <template x-if="!j.group.image_url"><span
                            x-text="(j.group.name || '?').charAt(0)"></span></template>
                </span>
                <div class="min-w-0">
                    <p class="text-sm text-slate-500 dark:text-slate-400">Vous êtes invité(e) à rejoindre</p>
                    <h1 class="truncate text-xl font-bold tracking-tight text-slate-900 dark:text-white"
                        x-text="j.group.name"></h1>
                </div>
            </div>

            <p x-show="j.group.description" class="whitespace-pre-line text-sm text-slate-600 dark:text-slate-300"
                x-text="j.group.description"></p>

            <dl
                class="divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-slate-700 dark:border-slate-700">
                <div class="flex items-center justify-between gap-4 px-4 py-3" x-show="j.group.member_count !== null">
                    <dt class="text-slate-500 dark:text-slate-400">Membres</dt>
                    <dd class="font-medium text-slate-800 dark:text-slate-100" x-text="j.group.member_count"></dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3" x-show="j.expiresAt">
                    <dt class="text-slate-500 dark:text-slate-400">Invitation valable jusqu’au</dt>
                    <dd class="text-right font-medium text-slate-800 dark:text-slate-100"
                        x-text="j.formatDate(j.expiresAt)"></dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3" x-show="j.restricted">
                    <dt class="text-slate-500 dark:text-slate-400">Accès</dt>
                    <dd class="inline-flex items-center gap-1.5 font-medium text-amber-700 dark:text-amber-300">
                        <i class="fa-solid fa-lock text-xs"></i> Réservé à des adresses e-mail précises
                    </dd>
                </div>
            </dl>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <a href="/dashboard/account/groups"
                    class="rounded-xl border border-slate-300 px-4 py-2.5 text-center text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">Plus
                    tard</a>
                <button type="button" @click="j.accept()" :disabled="j.accepting"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 disabled:opacity-50 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                    <i class="fa-solid" :class="j.accepting ? 'fa-circle-notch fa-spin' : 'fa-right-to-bracket'"></i>
                    Rejoindre le groupe
                </button>
            </div>
        </div>

        <!-- Déjà membre -->
        <div x-show="j.state === 'member'" class="space-y-4 p-8 text-center">
            <span
                class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-indigo-50 text-xl text-indigo-600 dark:bg-indigo-500/10 dark:text-indigo-300"><i
                    class="fa-solid fa-user-check"></i></span>
            <div>
                <h1 class="text-lg font-semibold text-slate-900 dark:text-white">Vous êtes déjà membre</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    Vous faites déjà partie de <strong x-text="j.group.name"></strong>.
                </p>
            </div>
            <a href="/dashboard/account/groups"
                class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Ouvrir
                mes groupes</a>
        </div>

        <!-- Succès -->
        <div x-show="j.state === 'done'" class="space-y-4 p-8 text-center">
            <span
                class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-50 text-xl text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-300"><i
                    class="fa-solid fa-check"></i></span>
            <div>
                <h1 class="text-lg font-semibold text-slate-900 dark:text-white">Bienvenue dans le groupe !</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Redirection vers vos groupes…</p>
            </div>
        </div>

        <!-- Invitation invalide -->
        <div x-show="j.state === 'error'" class="space-y-4 p-8 text-center">
            <span
                class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-red-50 text-xl text-red-600 dark:bg-red-500/10 dark:text-red-300"><i
                    class="fa-solid fa-link-slash"></i></span>
            <div>
                <h1 class="text-lg font-semibold text-slate-900 dark:text-white">Invitation inutilisable</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" x-text="j.error"></p>
            </div>
            <div class="flex flex-col items-center justify-center gap-2 sm:flex-row">
                <a href="/dashboard/account/groups/discover"
                    class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">Trouver
                    un groupe</a>
                <a href="/dashboard/account/groups"
                    class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Mes
                    groupes</a>
            </div>
        </div>
    </div>
</section>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.store('groupJoin', {
            token: '',
            state: 'loading', // loading | ready | member | done | error
            error: '',
            accepting: false,
            group: { name: '', description: '', image_url: null, member_count: null },
            expiresAt: null,
            restricted: false,
            _ready: false,

            initialize(el) {
                if (this._ready) return;
                this._ready = true;
                this.token = (el.dataset.token || '').trim();
                if (!this.token) {
                    this.fail('Aucun jeton d’invitation n’a été fourni. Vérifiez que vous avez copié le lien en entier.');
                    return;
                }
                this.preview();
            },

            /**
             * Le service renvoie { success, data }. La forme exacte de `data` n'est pas figée :
             * on accepte `data.group` (objet) ou des champs à plat (`group_name`, …).
             */
            async preview() {
                const result = await this.request(`/dashboard/groups/join/preview?token=${encodeURIComponent(this.token)}`);
                if (!result) return this.fail('Erreur de connexion. Réessayez dans un instant.');
                if (!result.success) return this.fail(this.flatten(result.errors) || 'Cette invitation n’est plus valable.');

                const d = result.data || {};
                const g = d.group || {};
                this.group = {
                    name: g.name ?? d.group_name ?? 'Groupe',
                    description: g.description ?? d.description ?? '',
                    image_url: g.image_url ?? d.image_url ?? null,
                    member_count: g.member_count ?? d.member_count ?? null,
                };
                this.expiresAt = d.expires_at ?? null;
                this.restricted = Boolean(d.restricted);

                if (d.already_member) { this.state = 'member'; return; }
                if (d.usable === false || d.can_accept === false) {
                    return this.fail(d.message || d.reason || 'Cette invitation n’est plus valable.');
                }
                this.state = 'ready';
            },

            async accept() {
                if (this.accepting) return;
                this.accepting = true;
                const result = await this.request('/dashboard/groups/join/accept', { method: 'POST', body: { token: this.token } });
                this.accepting = false;
                if (!result?.success) {
                    if (result) Toaster.warning(this.flatten(result.errors) || 'Impossible de rejoindre le groupe.');
                    return;
                }
                this.state = 'done';
                Toaster.success(result.message || 'Bienvenue dans le groupe !');
                setTimeout(() => { window.location.href = '/dashboard/account/groups'; }, 1200);
            },

            fail(message) {
                this.error = message;
                this.state = 'error';
            },
            formatDate(value) {
                if (!value) return '—';
                const date = new Date(String(value).replace(' ', 'T'));
                return Number.isNaN(date.getTime())
                    ? '—'
                    : date.toLocaleString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' });
            },
            flatten(errors) {
                if (!errors) return '';
                if (typeof errors === 'string') return errors;
                return Object.values(errors).flat().map((e) => (typeof e === 'string' ? e : Object.values(e || {}).join(' '))).join(' ');
            },
            async request(url, options = {}) {
                try {
                    const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'x-csrf-token': getCsrfToken() };
                    const init = { method: options.method || 'GET', headers };
                    if (options.body) {
                        headers['Content-Type'] = 'application/json';
                        init.body = JSON.stringify({ ...options.body });
                    }
                    const response = await fetch(url, init);
                    const result = await response.json();
                    if (result.sessionExpired && typeof sessionExpired === 'function') sessionExpired();
                    return { ...result, status: response.status };
                } catch (error) {
                    return null;
                }
            },
        });
    });
</script>