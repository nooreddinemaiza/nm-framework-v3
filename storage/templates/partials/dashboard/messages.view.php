<div @click.outside="$store.inbox.close()" @keydown.escape.window="$store.inbox.close()" class="relative z-50">
    <div class="relative">
        <x-button :icon="['name'=>'mail','size'=>'md']" label=""
            class="relative w-9 h-9 pt-2 grid place-items-center rounded-full text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
            type="button" click="$store.inbox.toggle()" x-bind:aria-expanded="$store.inbox.open"
            x-bind:aria-label="'Messagerie, ' + $store.inbox.unreadCount + ' message(s) non lu(s)'" />

        <!-- Badge total non lus (+ halo quand un message arrive) -->
        <template x-if="$store.inbox.unreadCount > 0">
            <span class="pointer-events-none absolute -top-1 -right-1 grid place-items-center">
                <span x-show="$store.inbox.pulse" x-cloak
                    class="absolute inline-flex h-4 w-4 rounded-full bg-rose-400 opacity-75 animate-ping"></span>
                <span x-text="$store.inbox.unreadCount > 99 ? '99+' : $store.inbox.unreadCount"
                    class="relative min-w-[16px] h-4 px-1 grid place-items-center rounded-full bg-rose-500 text-white text-[10px] font-semibold leading-none"></span>
            </span>
        </template>
    </div>

    <!-- Panneau -->
    <div x-show="$store.inbox.open" x-cloak role="dialog" aria-label="Messagerie"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 -translate-y-1 scale-[0.98]"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-x-2 top-16 z-50 flex max-h-[calc(100dvh-5rem)] w-auto flex-col overflow-hidden rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-800 dark:bg-gray-900 sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:max-h-[min(32rem,calc(100dvh-5rem))] sm:w-[380px] sm:max-w-[calc(100vw-2rem)] sm:origin-top-right">

        <!-- En-tête -->
        <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 border-b border-slate-100 px-4 pb-3 pt-3.5 dark:border-slate-800">
            <div class="flex min-w-0 items-center gap-2">
                <h2 class="text-[13.5px] font-semibold">Messages</h2>
                <span x-show="$store.inbox.unreadCount > 0" x-cloak x-text="$store.inbox.unreadCount"
                    class="text-[11px] font-medium px-1.5 py-[1px] rounded-full bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400"></span>
            </div>
            <button type="button" @click="$store.inbox.markAllAsRead()" x-show="$store.inbox.unreadCount > 0" x-cloak
                :disabled="$store.inbox.markingAll"
                class="min-h-11 max-w-full cursor-pointer whitespace-normal text-right text-[12.5px] font-medium leading-tight text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300 disabled:opacity-50 sm:whitespace-nowrap">
                <span x-show="!$store.inbox.markingAll">Tout marquer comme lu</span>
                <span x-show="$store.inbox.markingAll" x-cloak>…</span>
            </button>
        </div>

        <!-- Liste -->
        <div class="min-h-0 max-h-[420px] flex-1 overflow-x-hidden overflow-y-auto scrollbar-thin" aria-live="polite">

            <!-- Squelette (premier chargement) -->
            <template x-if="!$store.inbox.loaded && !$store.inbox.error">
                <div class="px-4 py-3 space-y-4 animate-pulse">
                    <template x-for="i in 3" :key="i">
                        <div class="flex gap-3">
                            <div class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800"></div>
                            <div class="flex-1 space-y-2 pt-1">
                                <div class="h-2.5 w-1/3 rounded bg-slate-100 dark:bg-slate-800"></div>
                                <div class="h-2.5 w-3/4 rounded bg-slate-100 dark:bg-slate-800"></div>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            <!-- Erreur -->
            <template x-if="$store.inbox.error && !$store.inbox.loaded">
                <div class="px-4 py-8 text-center">
                    <p class="text-[13px] text-slate-500 dark:text-slate-400">Impossible de charger les messages.</p>
                    <button type="button" @click="$store.inbox.load()"
                        class="cursor-pointer mt-2 text-[12.5px] font-medium text-indigo-600 dark:text-indigo-400 hover:underline">
                        Réessayer
                    </button>
                </div>
            </template>

            <!-- Vide -->
            <template x-if="$store.inbox.loaded && $store.inbox.items.length === 0">
                <div class="px-4 py-10 text-center">
                    <p class="text-[12px] text-slate-400 dark:text-slate-500 mt-0.5">Aucun message non lu</p>
                </div>
            </template>

            <template x-for="m in $store.inbox.items" :key="m.conversation_id">
                <div class="group min-w-0 border-b border-slate-50 bg-indigo-50/40 transition-colors last:border-0 hover:bg-slate-50 dark:border-slate-800/60 dark:bg-indigo-500/[0.06] dark:hover:bg-slate-800/50"
                    :class="($store.inbox.busyId === m.conversation_id || $store.inbox.markingAll) && 'opacity-60 pointer-events-none'">

                    <div class="flex gap-3 px-4 py-3">
                        <!-- Avatar (initiales, couleur stable par conversation) -->
                        <div class="relative mt-0.5 shrink-0">
                            <div class="w-8 h-8 rounded-full grid place-items-center text-[11px] font-semibold"
                                :class="[
                                    'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300',
                                    'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300',
                                    'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300',
                                    'bg-sky-100 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300',
                                    'bg-violet-100 text-violet-700 dark:bg-violet-500/20 dark:text-violet-300',
                                    'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300'
                                ][m.conversation_id % 6]"
                                x-text="$store.inbox.initials(m.label)"></div>
                            <!-- Icône groupe -->
                            <span x-show="m.is_group" x-cloak
                                class="absolute -bottom-1 -right-1 w-4 h-4 rounded-full bg-white dark:bg-gray-900 grid place-items-center text-slate-500 dark:text-slate-400">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                                    <circle cx="9" cy="7" r="4" />
                                    <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
                                </svg>
                            </span>
                        </div>

                        <!-- Contenu -->
                        <div class="min-w-0 flex-1">
                            <div class="flex min-w-0 items-start justify-between gap-2">
                                <p class="min-w-0 break-words text-[13px] font-medium leading-snug [overflow-wrap:anywhere]" x-text="m.label"></p>
                                <span class="shrink-0 break-words text-[11.5px] text-slate-400 dark:text-slate-500"
                                    x-text="m.time"></span>
                            </div>

                            <div class="mt-0.5 flex min-w-0 items-start justify-between gap-2">
                                <p class="min-w-0 break-words text-[12.5px] leading-snug text-slate-500 dark:text-slate-400 [overflow-wrap:anywhere] line-clamp-2"
                                    :class="m.type === 'image' && 'italic'">
                                    <span x-show="m.is_group" class="font-medium not-italic"
                                        x-text="m.sender + ' : '"></span>
                                    <span x-text="m.preview"></span>
                                </p>
                                <span x-show="m.unread > 1" x-cloak
                                    class="shrink-0 mt-0.5 text-[10.5px] font-semibold px-1.5 py-[1px] rounded-full bg-indigo-600 text-white"
                                    x-text="m.unread > 99 ? '99+' : m.unread"
                                    :title="m.unread + ' messages non lus'"></span>
                                <span x-show="m.unread <= 1"
                                    class="shrink-0 mt-1.5 w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                            </div>

                            <!-- Actions : au survol/focus sur desktop, toujours visibles sur mobile -->
                            <div
                                class="flex items-center gap-3 mt-1.5 sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100 transition-opacity">
                                <button type="button" @click="$store.inbox.openReply(m)"
                                    class="cursor-pointer inline-flex items-center gap-1 text-[11.5px] font-medium text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 transition-colors">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <polyline points="9 17 4 12 9 7" />
                                        <path d="M20 18v-2a4 4 0 0 0-4-4H4" />
                                    </svg>
                                    Répondre
                                </button>
                                <button type="button" @click="$store.inbox.markRead(m)"
                                    class="cursor-pointer inline-flex items-center gap-1 text-[11.5px] font-medium text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 transition-colors">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path d="M20 6 9 17l-5-5" />
                                    </svg>
                                    Marquer comme lu
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Zone de réponse rapide -->
                    <div x-show="$store.inbox.replyingTo === m.conversation_id" x-cloak
                        x-transition.opacity.duration.100ms class="px-4 pb-3 sm:pl-[60px]">
                        <form @submit.prevent="$store.inbox.sendReply(m)" class="flex min-w-0 items-end gap-2">
                            <textarea x-model="$store.inbox.replyText" rows="1" maxlength="4000"
                                placeholder="Votre réponse…"
                                x-init="$watch('$store.inbox.replyingTo', v => { if (v === m.conversation_id) $nextTick(() => $el.focus()) })"
                                @keydown.enter.prevent="!$event.shiftKey && $store.inbox.sendReply(m)"
                                @keydown.escape.stop="$store.inbox.cancelReply()"
                                :disabled="$store.inbox.sending"
                                class="max-h-24 min-w-0 flex-1 resize-none rounded-md border border-slate-200 bg-white px-2.5 py-1.5 text-[12.5px] leading-snug placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900"></textarea>
                            <button type="submit" :disabled="!$store.inbox.canSendReply"
                                class="min-h-11 shrink-0 cursor-pointer rounded-md bg-indigo-600 px-3 text-[12px] font-medium text-white transition-colors hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-40">
                                <span x-show="!$store.inbox.sending">Envoyer</span>
                                <span x-show="$store.inbox.sending" x-cloak>…</span>
                            </button>
                        </form>
                        <p class="mt-1 text-[11px] text-slate-400 dark:text-slate-500">
                            Entrée pour envoyer · Maj+Entrée pour un retour à la ligne. La conversation sera marquée
                            comme lue.
                        </p>
                    </div>
                </div>
            </template>

            <!-- Conversations non affichées -->
            <div x-show="$store.inbox.moreConversations > 0" x-cloak
                class="px-4 py-2 text-center text-[12px] text-slate-400 dark:text-slate-500">
                <span
                    x-text="'et ' + $store.inbox.moreConversations + ' autre' + ($store.inbox.moreConversations > 1 ? 's' : '') + ' conversation' + ($store.inbox.moreConversations > 1 ? 's' : '') + ' non lue' + ($store.inbox.moreConversations > 1 ? 's' : '')"></span>
            </div>
        </div>

        <!-- Pied : toujours affiché -->
        <div class="px-4 py-2.5 border-t border-slate-100 dark:border-slate-800">
            <a href="/dashboard/conversations"
                class="btn-link block w-full text-center text-[12.5px] font-medium text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white py-1 transition-colors">
                Ma messagerie
            </a>
        </div>

    </div>
</div>