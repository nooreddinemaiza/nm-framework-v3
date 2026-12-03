@cdn('scripts','/dashboard/assets/scripts/groups.js')
@cdn('scripts','/dashboard/assets/scripts/groups-join.js')

<?php
$safeJson = static fn(mixed $value): string => htmlspecialchars(
    json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

?>
@cdn('scripts','/dashboard/assets/scripts/groups-invites.js')

<section x-cloak x-data="{ get s() { return $store.myGroups }, destroy() { $store.myGroups.destroy() } }"
    x-init="$store.myGroups.initialize($el)" data-groups="<?= $safeJson($groups) ?>"
    data-csrf="<?= htmlspecialchars((string) $csrf_token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
    data-user-id="<?= (int) $currentUserId ?>" class="mx-auto max-w-7xl px-2 pb-6 sm:px-4">

    <div
        class="flex h-[calc(100dvh-9rem)] min-h-[34rem] overflow-hidden border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">

        <!-- ═════════════ Liste des groupes ═════════════ -->
        <aside
            class="flex w-full min-w-0 flex-col border-slate-200 lg:w-80 lg:shrink-0 lg:border-r xl:w-96 dark:border-slate-800">
            <header class="flex items-center justify-between gap-3 px-4 pb-3 pt-4 sm:px-5">
                <div class="flex min-w-0 items-center gap-2.5">
                    <h1 class="truncate text-lg font-bold tracking-tight text-slate-900 dark:text-white">Mes groupes
                    </h1>
                    <span x-show="s.totalUnread > 0"
                        class="inline-flex min-w-[1.5rem] items-center justify-center rounded-full bg-indigo-600 px-2 py-0.5 text-xs font-semibold text-white dark:bg-indigo-500"
                        x-text="s.totalUnread"></span>
                </div>
                <span class="text-xs text-slate-500 dark:text-slate-400" x-text="s.groups.length + ' groupe(s)'"></span>
            </header>

            <p x-show="!s.realtimeOn" x-transition.opacity
                class="mx-4 mb-3 flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 ring-1 ring-inset ring-amber-200 sm:mx-5 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30">
                <i class="fa-solid fa-plug-circle-xmark"></i> Temps réel indisponible.
            </p>

            <div class="px-4 pb-3 sm:px-5" x-show="s.groups.length > 1">
                <label class="relative block">
                    <span class="sr-only">Rechercher un groupe</span>
                    <i
                        class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400"></i>
                    <input type="search" x-model="s.filter" placeholder="Rechercher un groupe"
                        class="w-full rounded-xl border border-transparent bg-slate-100 py-2.5 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-500 transition focus:border-indigo-500 focus:bg-white focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:bg-slate-800 dark:text-slate-100 dark:focus:bg-slate-800">
                </label>
            </div>

            <nav class="min-h-0 flex-1 space-y-0.5 overflow-y-auto px-2 pb-2 sm:px-3" aria-label="Groupes">

                <x-button parent_class="block w-full" title="Invitation" label="Invitations"
                    class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-violet-700 transition-colors hover:bg-violet-50 dark:text-violet-300 dark:hover:bg-violet-500/10"
                    type="button" click="$store.groupJoin.open()" :icon="['name' => 'link']" />
                <template x-for="group in s.filteredGroups" :key="group.id">
                    <button type="button" @click="s.select(group.id)"
                        class="group relative flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        :class="s.selectedId === group.id ? 'bg-indigo-50 dark:bg-indigo-500/10' : 'hover:bg-slate-50 dark:hover:bg-slate-800/70'">
                        <span
                            class="absolute inset-y-3 left-0 w-1 rounded-r-full bg-indigo-600 transition dark:bg-indigo-400"
                            :class="s.selectedId === group.id ? 'opacity-100' : 'opacity-0'"></span>
                        <div
                            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-indigo-500 to-violet-500 text-base font-semibold uppercase text-white overflow-hidden">
                            <template x-if="group.image">
                                <img :src="group.image" :alt="group.name" class="h-full w-full object-cover">
                            </template>
                            <template x-if="!group.image">
                                <span x-text="$store.groupManagement.initials(group.name)"></span>
                            </template>
                        </div>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center justify-between gap-2">
                                <span class="truncate text-sm text-slate-900 dark:text-slate-100"
                                    :class="group.unread_messages > 0 ? 'font-bold' : 'font-semibold'"
                                    x-text="group.name"></span>
                                <span x-show="group.unread_messages > 0"
                                    class="min-w-[1.35rem] shrink-0 rounded-full bg-indigo-600 px-1.5 py-0.5 text-center text-[11px] font-semibold leading-none text-white dark:bg-indigo-500"
                                    x-text="group.unread_messages"></span>
                            </span>
                            <span class="mt-0.5 flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                                <span><i class="fa-solid fa-user-group mr-1"></i><span
                                        x-text="group.member_count"></span></span>

                                <template x-if="group.is_system">
                                    <span
                                        class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700"
                                        title="Accès système (super-administrateur)">Système</span>
                                </template>
                                <template x-if="!group.is_system">
                                    <span x-show="group.is_admin"
                                        class="rounded-full bg-violet-50 px-1.5 py-0.5 text-[10px] font-semibold text-violet-700 ring-1 ring-inset ring-violet-200 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-violet-500/30">Admin</span>
                                </template>
                                <span x-show="group.conversation_id" class="text-emerald-600 dark:text-emerald-400"><i
                                        class="fa-regular fa-comments mr-1"></i>Messagerie</span>
                            </span>
                        </span>
                    </button>
                </template>

                <div x-show="!s.groups.length" class="flex flex-col items-center gap-3 px-6 py-14 text-center">
                    <span
                        class="flex h-14 w-14 items-center justify-center bg-slate-100 text-slate-400 dark:bg-slate-800 dark:text-slate-500">
                        <i class="fa-solid fa-people-group text-xl"></i>
                    </span>
                    <p class="text-sm font-medium text-slate-700 dark:text-slate-200">Vous n’êtes membre d’aucun groupe.
                    </p>
                </div>
                <p x-show="s.groups.length && !s.filteredGroups.length"
                    class="px-3 py-6 text-center text-sm text-slate-500 dark:text-slate-400">Aucun groupe ne correspond.
                </p>
            </nav>
        </aside>

        <!-- ═════════════ Détail du groupe ═════════════ -->
        <main class="min-w-0 flex-1">
            <div x-show="!s.selected"
                class="hidden h-full flex-col items-center justify-center gap-4 bg-slate-50 px-6 text-center lg:flex dark:bg-slate-950/40">
                <span
                    class="flex h-20 w-20 items-center justify-center bg-white text-3xl text-indigo-500 shadow-sm ring-1 ring-slate-200 dark:bg-slate-800 dark:text-indigo-400 dark:ring-slate-700">
                    <i class="fa-solid fa-people-group"></i>
                </span>
                <div>
                    <h2 class="text-base font-semibold text-slate-900 dark:text-white">Sélectionnez un groupe</h2>
                    <p class="mt-1 max-w-xs text-sm text-slate-500 dark:text-slate-400">Retrouvez ici sa messagerie, ses
                        notifications et ses informations.</p>
                </div>
            </div>

            <section x-show="s.selected" @keydown.escape.window="s.close()"
                class="fixed inset-0 z-[70] flex flex-col bg-white lg:static lg:z-auto lg:h-full dark:bg-slate-900"
                role="region" aria-label="Groupe">

                <!-- En-tête + onglets -->
                <header
                    class="border-b border-slate-200 bg-white/90 px-3 pt-3 backdrop-blur sm:px-5 dark:border-slate-800 dark:bg-slate-900/90">
                    <div class="flex items-center gap-3">
                        <button type="button" @click="s.close()" aria-label="Retour aux groupes"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-slate-600 transition hover:bg-slate-100 lg:hidden dark:text-slate-300 dark:hover:bg-slate-800">
                            <i class="fa-solid fa-arrow-left"></i>
                        </button>
                        <span
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-indigo-500 to-violet-500 text-sm font-semibold uppercase text-white"
                            x-text="(s.selected?.name || '?').charAt(0)"></span>
                        <div class="min-w-0 flex-1">
                            <h2 class="truncate text-sm font-semibold text-slate-900 sm:text-base dark:text-white"
                                x-text="s.selected?.name"></h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400"><span
                                    x-text="s.selected?.member_count"></span> membre(s)</p>
                        </div>
                    </div>
                    <div class="-mb-px mt-3 flex gap-1 overflow-x-auto" role="tablist">
                        <template x-for="item in [
                            { id: 'overview', label: 'Aperçu', icon: 'fa-circle-info' },
                            { id: 'members', label: 'Membres', icon: 'fa-user-group' },
                            { id: 'chat', label: 'Messagerie', icon: 'fa-comments' },
                            { id: 'notifications', label: 'Notifications', icon: 'fa-bell' },
                        ]" :key="item.id">
                            <button type="button" role="tab" @click="s.setTab(item.id)"
                                :aria-selected="(s.tab === item.id).toString()"
                                class="flex items-center gap-2 whitespace-nowrap border-b-2 px-3 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                :class="s.tab === item.id
                                    ? 'border-indigo-600 text-indigo-700 dark:border-indigo-400 dark:text-indigo-300'
                                    : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'">
                                <i class="fa-solid" :class="item.icon"></i>
                                <span x-text="item.label"></span>
                                <span x-show="item.id === 'chat' && s.selected?.unread_messages > 0"
                                    class="rounded-full bg-indigo-600 px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white"
                                    x-text="s.selected?.unread_messages"></span>
                            </button>
                        </template>
                    </div>
                </header>

                <!-- ───────── Aperçu ───────── -->
                <div x-show="s.tab === 'overview'"
                    class="min-h-0 flex-1 space-y-5 overflow-y-auto bg-slate-50 p-4 sm:p-6 dark:bg-slate-950/40">
                    <div
                        class="bg-white p-5 shadow-sm ring-1 ring-inset ring-slate-200 dark:bg-slate-800 dark:ring-slate-700">
                        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Description</h3>
                        <p class="mt-2 whitespace-pre-line text-sm text-slate-600 dark:text-slate-300"
                            x-text="s.selected?.description || 'Aucune description.'"></p>
                    </div>
                    <dl
                        class="space-y-3 bg-white p-5 text-sm shadow-sm ring-1 ring-inset ring-slate-200 dark:bg-slate-800 dark:ring-slate-700">
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-slate-500 dark:text-slate-400">Membres</dt>
                            <dd class="font-medium text-slate-800 dark:text-slate-100"
                                x-text="s.selected?.member_count"></dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="shrink-0 text-slate-500 dark:text-slate-400">Administrateur(s)</dt>
                            <dd class="text-right font-medium text-slate-800 dark:text-slate-100"
                                x-text="s.selected?.administrators?.length ? s.selected.administrators.join(', ') : 'Aucun administrateur attribué'">
                            </dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-slate-500 dark:text-slate-400">Votre rôle</dt>
                            <template x-if="s.selected?.is_system">
                                <span
                                    class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700"
                                    title="Accès système (super-administrateur)">Système</span>
                            </template>
                            <template x-if="!s.selected?.is_system">
                                <dd class="font-medium text-slate-800 dark:text-slate-100"
                                    x-text="s.selected?.is_owner ? 'Propriétaire' : (s.selected?.is_admin ? 'Administrateur' : 'Membre')">
                                </dd>
                            </template>
                        </div>
                    </dl>
                    <template x-if="!s.selected?.is_system">
                        <div
                            class="bg-white p-5 shadow-sm ring-1 ring-inset ring-slate-200 dark:bg-slate-800 dark:ring-slate-700">
                            <button type="button" x-show="s.selected?.can_leave" @click="s.leave(s.selected)"
                                :disabled="s.leavingId === s.selected?.id"
                                class="rounded-lg border border-amber-300 px-3 py-2 text-sm font-medium text-amber-800 hover:bg-amber-50 disabled:opacity-50 dark:border-amber-700 dark:text-amber-300 dark:hover:bg-amber-500/10">
                                <span x-show="s.leavingId !== s.selected?.id">Quitter le groupe</span>
                                <span x-show="s.leavingId === s.selected?.id">Traitement…</span>
                            </button>

                            <p x-show="!s.selected?.can_leave" class="text-xs text-slate-500 dark:text-slate-400">
                                <span x-show="s.selected?.is_owner">Transférez d’abord la propriété pour quitter ce
                                    groupe.</span>
                                <span x-show="!s.selected?.is_owner">Ce groupe ne peut pas être quitté.</span>
                            </p>

                        </div>
                    </template>
                </div>

                <!-- ───────── Membres ───────── -->
                <div x-show="s.tab === 'members'" class="flex min-h-0 flex-1 flex-col bg-slate-50 dark:bg-slate-950/40">
                    <div class="flex items-center gap-2 px-4 pt-4 sm:px-6">
                        <label class="relative block flex-1">
                            <span class="sr-only">Rechercher un membre</span>
                            <i
                                class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400"></i>
                            <input type="search" x-model="s.memberQuery" @input.debounce.300ms="s.loadMembers(1)"
                                placeholder="Rechercher un membre"
                                class="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        </label>
                        <button type="button" @click="s.loadMembers(1)" aria-label="Actualiser"
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-slate-500 ring-1 ring-inset ring-slate-200 hover:bg-white dark:text-slate-400 dark:ring-slate-700 dark:hover:bg-slate-800">
                            <i class="fa-solid fa-rotate" :class="s.membersLoading ? 'fa-spin' : ''"></i>
                        </button>
                    </div>
                    <p class="px-4 pt-2 text-xs text-slate-500 sm:px-6 dark:text-slate-400"><span
                            x-text="s.membersTotal"></span> membre(s)</p>

                    <div class="min-h-0 flex-1 space-y-2 overflow-y-auto px-4 pb-28 pt-3 sm:px-6">
                        <p x-show="s.membersLoading && !s.members.length"
                            class="flex items-center justify-center gap-2 py-8 text-sm text-slate-500">
                            <i class="fa-solid fa-circle-notch fa-spin"></i> Chargement…
                        </p>
                        <p x-show="!s.membersLoading && !s.members.length"
                            class="py-10 text-center text-sm text-slate-500 dark:text-slate-400">Aucun membre trouvé.
                        </p>

                        <template x-for="m in s.members" :key="m.id">
                            <article
                                class="flex items-center gap-3 rounded-xl border border-slate-100 bg-white px-3 py-2.5 dark:border-slate-800 dark:bg-slate-900">
                                <img x-show="m.profile_image" :src="m.profile_image"
                                    class="w-10 h-10 rounded-full object-cover border border-gray-200 dark:border-gray-600">
                                <span x-show="!m.profile_image"
                                    class="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-indigo-500 to-violet-500 text-sm font-semibold uppercase text-white">
                                    <span x-text="(m.name || '?').charAt(0)"></span>
                                    <span x-show="m.online !== null" :title="m.online ? 'Connecté' : 'Hors ligne'"
                                        class="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full border-2 border-white dark:border-slate-900"
                                        :class="m.online ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                        <span class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100"
                                            x-text="m.name"></span>
                                        <span x-show="m.is_me"
                                            class="rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">Vous</span>
                                        <span x-show="m.is_owner"
                                            class="rounded-full bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-inset ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30">Propriétaire</span>
                                        <span x-show="m.is_admin && !m.is_owner"
                                            class="rounded-full bg-violet-50 px-1.5 py-0.5 text-[10px] font-semibold text-violet-700 ring-1 ring-inset ring-violet-200 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-violet-500/30">Admin</span>
                                    </p>
                                    <p class="truncate text-xs text-slate-500 dark:text-slate-400"
                                        x-text="'@' + m.username"></p>
                                </div>
                                <div class="flex shrink-0 items-center gap-1">
                                    <button type="button" @click="s.viewMember = m" title="Voir le profil"
                                        aria-label="Voir le profil"
                                        class="flex h-9 w-9 items-center justify-center rounded-full text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white">
                                        <i class="fa-regular fa-eye"></i>
                                    </button>

                                    <button type="button" x-show="m.can_message" @click="s.messageMember(m)"
                                        :disabled="s.memberBusyId === m.id"
                                        :title="m.conversation_id ? 'Continuer la conversation' : 'Démarrer une conversation'"
                                        :aria-label="m.conversation_id ? 'Continuer la conversation' : 'Démarrer une conversation'"
                                        class="flex h-9 w-9 items-center justify-center rounded-full bg-indigo-50 text-indigo-600 transition hover:bg-indigo-100 disabled:opacity-50 dark:bg-indigo-500/10 dark:text-indigo-300 dark:hover:bg-indigo-500/20">
                                        <i class="fa-solid"
                                            :class="s.memberBusyId === m.id ? 'fa-circle-notch fa-spin' : 'fa-comment'"></i>
                                    </button>

                                    <!-- Plus d'actions : mini-barre d'icônes -->
                                    <div x-show="s.selected?.is_admin && !m.is_me" x-data="{ menu: false }"
                                        @click.outside="menu = false" @keydown.escape.stop="menu = false"
                                        class="relative">
                                        <button type="button" @click="menu = !menu" :aria-expanded="menu.toString()"
                                            title="Plus d'actions" aria-label="Plus d'actions"
                                            class="flex h-9 w-9 items-center justify-center rounded-full text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white">
                                            <i class="fa-solid fa-ellipsis-vertical"></i>
                                        </button>
                                        <div x-show="menu" x-transition.opacity.scale.origin.top.right
                                            class="absolute right-0 top-full z-20 mt-1.5 flex items-center gap-1 rounded-full bg-white p-1 shadow-xl ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700">
                                            <button type="button" x-show="s.selected?.is_owner && !m.is_owner"
                                                @click="menu = false; s.transferOwnership(m)"
                                                title="Transférer la propriété" aria-label="Transférer la propriété"
                                                class="flex h-9 w-9 items-center justify-center rounded-full text-violet-600 transition hover:bg-violet-50 dark:text-violet-300 dark:hover:bg-violet-500/10">
                                                <i class="fa-solid fa-crown"></i>
                                            </button>
                                            <button type="button" :disabled="!m.can_remove"
                                                :title="m.can_remove ? 'Retirer du groupe' : 'Action non autorisée pour ce membre'"
                                                aria-label="Retirer du groupe" @click="menu = false; s.removeMember(m)"
                                                class="flex h-9 w-9 items-center justify-center rounded-full text-rose-600 transition hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent dark:text-rose-300 dark:hover:bg-rose-500/10">
                                                <i class="fa-solid fa-user-minus"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        </template>

                        <div x-show="s.membersPage < s.membersLast" class="flex justify-center pt-2">
                            <button type="button" @click="s.loadMembers(s.membersPage + 1, true)"
                                :disabled="s.membersLoading"
                                class="rounded-full border border-slate-200 bg-white px-4 py-1.5 text-xs font-medium text-slate-600 shadow-sm hover:bg-slate-100 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                Charger plus
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ───────── Messagerie ───────── -->
                <div x-show="s.tab === 'chat'" class="flex min-h-0 flex-1 flex-col">
                    <!-- Pas encore de conversation -->
                    <div x-show="!s.selected?.conversation_id"
                        class="flex flex-1 flex-col items-center justify-center gap-3 bg-slate-50 px-6 text-center dark:bg-slate-950/40">
                        <span
                            class="flex h-14 w-14 items-center justify-center bg-white text-slate-400 ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700">
                            <i class="fa-regular fa-comments text-xl"></i>
                        </span>
                        <p class="max-w-xs text-sm text-slate-600 dark:text-slate-300"
                            x-text="s.selected?.can_start_conversation ? 'Aucune conversation n’est ouverte pour ce groupe.' : 'Un administrateur du groupe doit démarrer la conversation.'">
                        </p>
                        <button type="button" x-show="s.selected?.can_start_conversation" @click="s.startConversation()"
                            :disabled="s.starting"
                            class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 disabled:opacity-50 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                            <i class="fa-solid" :class="s.starting ? 'fa-circle-notch fa-spin' : 'fa-play'"></i>
                            Démarrer la conversation
                        </button>
                    </div>

                    <template x-if="s.selected?.conversation_id">
                        <div class="flex min-h-0 flex-1 flex-col">
                            <div id="group-messages" @scroll.passive="s.onScroll()" role="log" aria-live="polite"
                                class="relative min-h-0 flex-1 space-y-2 overflow-y-auto bg-slate-50 px-3 py-4 sm:px-6 dark:bg-slate-950/40">
                                <button type="button" x-show="s.hasMore" :disabled="s.loadingOlder"
                                    @click="s.loadOlder()"
                                    class="mx-auto mb-2 flex items-center gap-2 rounded-full border border-slate-200 bg-white px-4 py-1.5 text-xs font-medium text-slate-600 shadow-sm hover:bg-slate-100 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                    <i class="fa-solid fa-clock-rotate-left text-[10px]"></i>
                                    <span
                                        x-text="s.loadingOlder ? 'Chargement…' : 'Charger les messages précédents'"></span>
                                </button>
                                <p x-show="s.loadingMessages"
                                    class="flex items-center justify-center gap-2 py-6 text-sm text-slate-500">
                                    <i class="fa-solid fa-circle-notch fa-spin"></i> Chargement…
                                </p>
                                <p x-show="!s.loadingMessages && !s.messages.length && !s.finished"
                                    class="py-10 text-center text-sm text-slate-500 dark:text-slate-400">
                                    Aucun message pour le moment. Écrivez le premier !
                                </p>

                                <template x-for="message in s.messages" :key="message.id">
                                    <div class="flex" :class="s.isMine(message) ? 'justify-end' : 'justify-start'">
                                        <article class="max-w-[85%] px-3.5 py-2 shadow-sm sm:max-w-[70%]"
                                            :class="s.isMine(message)
                                                ? 'rounded-2xl rounded-br-md bg-indigo-600 text-white dark:bg-indigo-500'
                                                : 'rounded-2xl rounded-bl-md bg-white text-slate-900 ring-1 ring-inset ring-slate-200 dark:bg-slate-800 dark:text-slate-100 dark:ring-slate-700'">
                                            <p x-show="!s.isMine(message)"
                                                class="mb-0.5 text-xs font-semibold text-indigo-600 dark:text-indigo-300"
                                                x-text="message.sender_name"></p>
                                            <p x-show="message.type === 'text'"
                                                class="whitespace-pre-wrap break-words text-sm leading-relaxed"
                                                x-text="message.body"></p>
                                            <template x-if="message.type === 'image' && message.media_url">
                                                <img :src="message.media_url" alt="Image de conversation" loading="lazy"
                                                    class="mt-1 max-h-56 min-h-32 max-w-full rounded-xl object-contain">
                                            </template>
                                            <p x-show="message.type === 'image' && message.media_removed"
                                                class="text-sm italic opacity-75">
                                                Cette image temporaire a expiré ou a été supprimée.
                                            </p>
                                            <time class="mt-1 block text-right text-[10px] opacity-60"
                                                x-text="message.created_at"></time>
                                        </article>
                                    </div>
                                </template>

                                <p x-show="s.finished"
                                    class="mx-auto flex max-w-md items-center justify-center gap-2 rounded-xl bg-white p-3 text-center text-sm text-slate-600 ring-1 ring-inset ring-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700">
                                    <i class="fa-solid fa-lock text-xs"></i> Cette conversation est terminée.
                                </p>

                                <div x-show="s.newBelow" x-transition.opacity
                                    class="pointer-events-none sticky bottom-2 flex justify-center">
                                    <button type="button" @click="s.scrollToBottom()"
                                        class="pointer-events-auto inline-flex items-center gap-2 rounded-full bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white shadow-lg hover:bg-indigo-700 dark:bg-indigo-500">
                                        <i class="fa-solid fa-arrow-down text-[10px]"></i> Nouveau message
                                    </button>
                                </div>
                            </div>

                            <div x-show="!s.finished"
                                class="border-t border-slate-200 bg-white p-3 sm:p-4 dark:border-slate-800 dark:bg-slate-900">
                                <form @submit.prevent="s.send()" class="flex items-end gap-2">
                                    <label
                                        class="flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center rounded-xl text-slate-500 ring-1 ring-inset ring-slate-200 transition hover:bg-slate-100 hover:text-indigo-600 dark:text-slate-400 dark:ring-slate-700 dark:hover:bg-slate-800"
                                        title="Joindre une image">
                                        <i class="fa-regular fa-image"></i>
                                        <input id="group-image" type="file" accept="image/jpeg,image/png,image/webp"
                                            class="sr-only" @change="s.chooseImage($event)">
                                    </label>
                                    <div class="min-w-0 flex-1">
                                        <textarea rows="1" maxlength="4000" x-model="s.body"
                                            @keydown.enter.exact.prevent="s.send()" :disabled="!!s.image"
                                            placeholder="Écrire un message…" aria-label="Message"
                                            class="block max-h-32 min-h-[2.75rem] w-full resize-none rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"></textarea>
                                        <span x-show="s.image"
                                            class="mt-1.5 inline-flex max-w-full items-center gap-2 rounded-full bg-indigo-50 py-0.5 pl-2.5 pr-1 text-xs text-indigo-700 ring-1 ring-inset ring-indigo-200 dark:bg-indigo-500/10 dark:text-indigo-300 dark:ring-indigo-500/30">
                                            <i class="fa-regular fa-image"></i>
                                            <span class="truncate" x-text="s.image?.name"></span>
                                            <button type="button" aria-label="Retirer l’image" @click="s.clearImage()"
                                                class="flex h-5 w-5 items-center justify-center rounded-full hover:bg-indigo-100 dark:hover:bg-indigo-500/20">
                                                <i class="fa-solid fa-xmark text-[10px]"></i>
                                            </button>
                                        </span>
                                    </div>
                                    <button type="submit" aria-label="Envoyer" :disabled="s.sending"
                                        class="flex h-11 shrink-0 items-center gap-2 rounded-xl bg-indigo-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                        <i class="fa-solid text-xs"
                                            :class="s.sending ? 'fa-circle-notch fa-spin' : 'fa-paper-plane'"></i>
                                        <span class="hidden sm:inline">Envoyer</span>
                                    </button>
                                </form>
                                <p class="mt-2 text-[11px] text-slate-500 dark:text-slate-400">
                                    <i class="fa-solid fa-circle-info mr-1"></i>Images : 500 Ko maximum.
                                </p>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- ───────── Notifications ───────── -->
                <div x-show="s.tab === 'notifications'"
                    class="flex min-h-0 flex-1 flex-col bg-slate-50 dark:bg-slate-950/40">
                    <div class="flex items-center justify-between gap-3 px-4 pt-4 sm:px-6">
                        <p class="text-sm text-slate-600 dark:text-slate-300">Notifications adressées à ce groupe.</p>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="s.loadNotifications(1)" aria-label="Actualiser"
                                class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-500 ring-1 ring-inset ring-slate-200 hover:bg-white dark:text-slate-400 dark:ring-slate-700 dark:hover:bg-slate-800">
                                <i class="fa-solid fa-rotate" :class="s.notifLoading ? 'fa-spin' : ''"></i>
                            </button>
                            <button type="button" x-show="s.selected?.can_send_notification"
                                @click="s.composeOpen = !s.composeOpen"
                                class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-3 py-2 text-xs font-semibold text-white shadow-sm hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                <i class="fa-solid" :class="s.composeOpen ? 'fa-xmark' : 'fa-bullhorn'"></i>
                                <span x-text="s.composeOpen ? 'Fermer' : 'Envoyer'"></span>
                            </button>
                        </div>
                    </div>

                    <!-- Formulaire d'envoi (administrateurs autorisés) -->
                    <form x-show="s.composeOpen && s.selected?.can_send_notification" x-transition.opacity
                        @submit.prevent="s.sendNotification()"
                        class="mx-4 mt-3 space-y-2.5 bg-white p-4 shadow-sm ring-1 ring-inset ring-slate-200 sm:mx-6 dark:bg-slate-800 dark:ring-slate-700">
                        <div class="grid gap-2.5 sm:grid-cols-3">
                            <input type="text" required minlength="5" maxlength="150" x-model="s.notifForm.title"
                                placeholder="Titre (5 caractères min.)"
                                class="sm:col-span-2 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-600 dark:bg-slate-900/60 dark:text-slate-100">
                            <select x-model="s.notifForm.type"
                                class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-600 dark:bg-slate-900/60 dark:text-slate-100">
                                <option value="info">Information</option>
                                <option value="success">Succès</option>
                                <option value="warning">Avertissement</option>
                                <option value="alert">Alerte</option>
                                <option value="danger">Danger</option>
                                <option value="pending">En attente</option>
                                <option value="default">Par défaut</option>
                            </select>
                        </div>
                        <textarea rows="3" required minlength="10" maxlength="5000" x-model="s.notifForm.message"
                            placeholder="Message (10 caractères min.)"
                            class="block w-full resize-y rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-600 dark:bg-slate-900/60 dark:text-slate-100"></textarea>
                        <input type="url" x-model="s.notifForm.url" placeholder="Lien (facultatif) https://…"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-600 dark:bg-slate-900/60 dark:text-slate-100">
                        <div class="flex justify-end">
                            <button type="submit" :disabled="s.notifSending"
                                class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 disabled:opacity-50 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                <i class="fa-solid"
                                    :class="s.notifSending ? 'fa-circle-notch fa-spin' : 'fa-paper-plane'"></i> Envoyer
                                au groupe
                            </button>
                        </div>
                    </form>

                    <div class="min-h-0 flex-1 space-y-2 overflow-y-auto px-4 py-4 sm:px-6">
                        <p x-show="s.notifLoading && !s.notifs.length"
                            class="flex items-center justify-center gap-2 py-8 text-sm text-slate-500">
                            <i class="fa-solid fa-circle-notch fa-spin"></i> Chargement…
                        </p>
                        <div x-show="!s.notifLoading && !s.notifs.length" class="px-4 py-14 text-center">
                            <i class="fa-solid fa-bell-slash mb-3 text-3xl text-slate-300 dark:text-slate-600"></i>
                            <p class="text-sm text-slate-500 dark:text-slate-400">Aucune notification pour ce groupe.
                            </p>
                        </div>

                        <template x-for="n in s.notifs" :key="n.id">
                            <article class="flex gap-3 rounded-xl border bg-white px-3 py-3 dark:bg-slate-900"
                                :class="n.read ? 'border-slate-100 dark:border-slate-800' : 'border-indigo-100 bg-indigo-50/40 dark:border-indigo-900/50 dark:bg-indigo-500/[0.06]'">
                                <span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full"
                                    :class="s.typeClass(n.type)">
                                    <i class="fa-solid text-xs" :class="s.typeIcon(n.type)"></i>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <p class="text-[13px] font-semibold leading-snug text-slate-800 dark:text-slate-100"
                                            x-text="n.title"></p>
                                        <span x-show="!n.read"
                                            class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-indigo-500"></span>
                                    </div>
                                    <p class="mt-0.5 whitespace-pre-line break-words text-xs text-slate-500 dark:text-slate-400"
                                        x-text="n.message"></p>
                                    <div class="mt-1.5 flex items-center gap-3">
                                        <span class="text-[11px] text-slate-400 dark:text-slate-500"
                                            x-text="n.time"></span>
                                        <a x-show="s.safeUrl(n.url)" :href="s.safeUrl(n.url) || '#'"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 text-[11px] font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400">
                                            <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i> Voir
                                        </a>
                                        <button type="button" x-show="!n.read" @click="s.markNotificationRead(n)"
                                            class="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-600 hover:text-emerald-800 dark:text-emerald-400">
                                            <i class="fa-solid fa-check text-[10px]"></i> Marquer lu
                                        </button>
                                    </div>
                                </div>
                            </article>
                        </template>

                        <div x-show="s.notifPage < s.notifLast" class="flex justify-center pt-2">
                            <button type="button" @click="s.loadNotifications(s.notifPage + 1, true)"
                                :disabled="s.notifLoading"
                                class="rounded-full border border-slate-200 bg-white px-4 py-1.5 text-xs font-medium text-slate-600 shadow-sm hover:bg-slate-100 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                Charger plus
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <!-- ═════════════ Boîte « Voir le membre » ═════════════ -->
        <div x-show="s.viewMember" x-cloak x-transition.opacity
            class="fixed inset-0 z-[80] flex items-center justify-center bg-black/40 px-4" role="dialog"
            aria-modal="true" aria-label="Informations du membre" @click.self="s.viewMember = null">
            <div
                class="w-full max-w-md overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800">
                <template x-if="s.viewMember">
                    <div>
                        <!-- En-tête -->
                        <div class="relative border-b border-gray-100 px-6 pb-4 pt-6 dark:border-gray-700">
                            <button type="button" @click="s.viewMember = null" title="Fermer" aria-label="Fermer"
                                class="absolute right-4 top-4 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                                <i class="fa-solid fa-xmark text-lg"></i>
                            </button>

                            <div class="flex items-center gap-4">
                                <img x-show="s.viewMember.profile_image" :src="s.viewMember.profile_image"
                                    class="w-14 h-14 rounded-full object-cover border border-gray-200 dark:border-gray-600">
                                <span x-show="!s.viewMember.profile_image"
                                    class="relative flex h-14 w-14 shrink-0 items-center justify-center rounded-full border border-gray-200 bg-gray-100 text-lg font-semibold uppercase text-gray-500 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300">
                                    <span x-text="(s.viewMember.name || '?').charAt(0)"></span>
                                    <span x-show="s.viewMember.online !== null"
                                        :title="s.viewMember.online ? 'Connecté' : 'Hors ligne'"
                                        class="absolute -bottom-0.5 -right-0.5 h-3.5 w-3.5 rounded-full border-2 border-white dark:border-gray-800"
                                        :class="s.viewMember.online ? 'bg-green-500' : 'bg-gray-400'"></span>
                                </span>

                                <div class="min-w-0">
                                    <h3 class="truncate text-base font-semibold text-gray-900 dark:text-gray-100"
                                        x-text="s.viewMember.name"></h3>
                                    <p class="truncate text-sm text-gray-500 dark:text-gray-400">
                                        <span x-text="'@' + (s.viewMember.username || '')"></span>
                                        <span class="mx-1">·</span>
                                        <span x-text="'#' + s.viewMember.id"></span>
                                    </p>
                                </div>
                            </div>

                            <div class="mt-3 flex flex-wrap gap-2">
                                <span x-show="s.viewMember.is_me"
                                    class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">Vous</span>
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="s.viewMember.is_owner
                                ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300'
                                : (s.viewMember.is_admin
                                    ? 'bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300'
                                    : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300')"
                                    x-text="s.viewMember.is_owner ? 'Propriétaire' : (s.viewMember.is_admin ? 'Administrateur' : 'Membre')"></span>
                                <span x-show="s.viewMember.app_role"
                                    class="rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-medium text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300"
                                    x-text="s.viewMember.app_role"></span>
                                <span x-show="s.viewMember.online !== null"
                                    class="rounded-full px-2 py-0.5 text-xs font-medium" :class="s.viewMember.online
                                ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300'
                                : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'"
                                    x-text="s.viewMember.online ? 'Connecté' : 'Hors ligne'"></span>
                            </div>
                        </div>

                        <!-- Détails -->
                        <dl class="divide-y divide-gray-100 px-6 py-2 text-sm dark:divide-gray-700">
                            <div class="flex justify-between gap-4 py-2.5">
                                <dt class="text-gray-500 dark:text-gray-400">Rôle dans le groupe</dt>
                                <dd class="text-gray-900 dark:text-gray-100"
                                    x-text="s.viewMember.is_owner ? 'Propriétaire' : (s.viewMember.is_admin ? 'Administrateur' : 'Membre')">
                                </dd>
                            </div>
                            <div class="flex justify-between gap-4 py-2.5">
                                <dt class="text-gray-500 dark:text-gray-400">Rôle sur la plateforme</dt>
                                <dd class="text-gray-900 dark:text-gray-100" x-text="s.viewMember.app_role || '—'"></dd>
                            </div>
                            <div class="flex justify-between gap-4 py-2.5">
                                <dt class="text-gray-500 dark:text-gray-400">Statut</dt>
                                <dd class="text-right"
                                    :class="s.viewMember.online ? 'text-green-600 dark:text-green-400' : 'text-gray-900 dark:text-gray-100'"
                                    x-text="s.viewMember.online === null ? 'Indisponible' : (s.viewMember.online ? 'Connecté' : 'Hors ligne')">
                                </dd>
                            </div>
                            <div class="flex justify-between gap-4 py-2.5">
                                <dt class="text-gray-500 dark:text-gray-400">Membre depuis</dt>
                                <dd class="text-gray-900 dark:text-gray-100"
                                    x-text="s.formatDate(s.viewMember.joined_at)"></dd>
                            </div>
                        </dl>

                        <!-- Actions -->
                        <div class="flex justify-end border-t border-gray-100 px-6 py-4 dark:border-gray-700">
                            <div class="flex items-center justify-end gap-1">
                                <button type="button" x-show="s.viewMember.can_message"
                                    @click="s.messageMember(s.viewMember)"
                                    :disabled="s.memberBusyId === s.viewMember.id"
                                    :title="s.viewMember.conversation_id ? 'Continuer la conversation' : 'Démarrer une conversation'"
                                    :aria-label="s.viewMember.conversation_id ? 'Continuer la conversation' : 'Démarrer une conversation'"
                                    class="cursor-pointer rounded-lg p-1.5 text-blue-600 transition-colors hover:bg-blue-50 disabled:opacity-50 dark:text-blue-400 dark:hover:bg-blue-900/20">
                                    <i class="fa-solid w-5 text-center"
                                        :class="s.memberBusyId === s.viewMember.id ? 'fa-circle-notch fa-spin' : 'fa-comment'"></i>
                                </button>

                                <button type="button"
                                    x-show="s.selected?.is_owner && !s.viewMember.is_owner && !s.viewMember.is_me"
                                    @click="s.transferOwnership(s.viewMember)"
                                    :disabled="s.transferringId === s.viewMember.id" title="Transférer la propriété"
                                    aria-label="Transférer la propriété"
                                    class="cursor-pointer rounded-lg p-1.5 text-violet-600 transition-colors hover:bg-violet-50 disabled:opacity-50 dark:text-violet-400 dark:hover:bg-violet-900/20">
                                    <i class="fa-solid w-5 text-center"
                                        :class="s.transferringId === s.viewMember.id ? 'fa-circle-notch fa-spin' : 'fa-crown'"></i>
                                </button>

                                <button type="button" x-show="s.selected?.is_admin && !s.viewMember.is_me"
                                    :disabled="!s.viewMember.can_remove" @click="s.removeMember(s.viewMember)"
                                    :title="s.viewMember.can_remove ? 'Retirer du groupe' : 'Action non autorisée pour ce membre'"
                                    aria-label="Retirer du groupe"
                                    class="cursor-pointer rounded-lg p-1.5 text-red-600 transition-colors hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent dark:text-red-400 dark:hover:bg-red-900/20">
                                    <i class="fa-solid fa-user-minus w-5 text-center"></i>
                                </button>

                                <button type="button" @click="s.viewMember = null" title="Annuler" aria-label="Annuler"
                                    class="cursor-pointer rounded-lg p-1.5 text-gray-500 transition-colors hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-700">
                                    <i class="fa-solid fa-xmark w-5 text-center"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</section>
<!-- ═════════════ Boîte « Voir le membre » ═════════════ -->
<x-modal id="group-joins" title="Rejoindre un groupe" open="isOpen" store="$store.groupJoin" size="xl">
    <div x-data="{ get s() { return $store.groupJoin } }">

        {{-- État vide --}}
        <template x-if="s.groups.length === 0">
            <div class="flex flex-col items-center justify-center gap-2 py-10 text-center">
                <svg class="h-10 w-10 text-slate-400 dark:text-slate-500" fill="none" viewBox="0 0 24 24"
                    stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72M18 18.72a9 9 0 0 1-12 0M18 18.72a9 9 0 0 0-1.5-5.062M6 18.72a9.094 9.094 0 0 1-3.741-.479 3 3 0 0 1 4.682-2.72M6 18.72a9 9 0 0 1 1.5-5.062m0 0a3 3 0 1 1 3.44-3.44m-3.44 3.44A9 9 0 0 1 12 12m0 0a3 3 0 1 0-3.44-3.44M12 12a9 9 0 0 1 3.44 3.44" />
                </svg>
                <p class="text-sm text-slate-500 dark:text-slate-400">Aucun groupe à rejoindre pour le moment.</p>
            </div>
        </template>

        {{-- Liste des groupes --}}
        <template x-if="s.groups.length > 0">
            <div class="max-h-[60vh] overflow-y-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-700">
                    <thead class="sticky top-0 z-10 bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-900 dark:text-slate-400">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider">
                                Groupe
                            </th>
                            <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider">
                                Administrateur
                            </th>
                            <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider">
                                Membres
                            </th>
                            <th class="px-4 py-3 text-right text-xs font-medium uppercase tracking-wider">
                                Action
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                        <template x-for="g in s.groups" :key="g.id">
                            <tr class="transition hover:bg-slate-50 dark:hover:bg-slate-800/60">

                                {{-- Groupe : image + nom + description --}}
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <img
                                            :src="g.image"
                                            :alt="g.name"
                                            class="h-10 w-10 shrink-0 rounded-full bg-slate-100 object-cover ring-1 ring-slate-200 dark:bg-slate-700 dark:ring-slate-600"
                                            @error="$el.src = '/dashboard/assets/group-image/default.png'">
                                        <div class="min-w-0">
                                            <p class="truncate font-medium text-slate-800 dark:text-slate-100" x-text="g.name"></p>
                                            <p class="truncate text-xs text-slate-500 dark:text-slate-400"
                                                x-text="g.description || 'Aucune description'"></p>
                                        </div>
                                    </div>
                                </td>

                                {{-- Administrateur (propriétaire) --}}
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-indigo-100 text-xs font-semibold text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300">
                                            <span x-text="(g.owner_name || '?').charAt(0).toUpperCase()"></span>
                                        </span>
                                        <span class="text-slate-700 dark:text-slate-200" x-text="g.owner_name || '—'"></span>
                                    </div>
                                </td>

                                {{-- Nombre de membres --}}
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700 dark:bg-slate-700 dark:text-slate-200">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                        </svg>
                                        <span x-text="g.members"></span>
                                    </span>
                                </td>

                                {{-- Action --}}
                                <td class="px-4 py-3 text-right">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white shadow-sm transition hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:focus:ring-offset-slate-900"
                                        :disabled="s.loading === g.id"
                                        @click="s.join(g)">
                                        <svg x-show="s.loading !== g.id" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                        </svg>
                                        <svg x-show="s.loading === g.id" class="h-3.5 w-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                        </svg>
                                        <span x-text="s.loading === g.id ? 'En cours…' : 'Rejoindre'"></span>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </template>

        {{-- Message d'erreur global du store --}}
        <template x-if="s.error">
            <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900/50 dark:bg-red-950/40 dark:text-red-300"
                x-text="s.error"></div>
        </template>
    </div>
</x-modal>