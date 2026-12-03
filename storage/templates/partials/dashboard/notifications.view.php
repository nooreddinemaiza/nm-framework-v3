<div @click.outside="$store.notifications.close()" @keydown.escape.window="$store.notifications.close()"
    class="relative z-50">
    <div class="relative">
        <x-button :icon="['name'=>'bell','size'=>'md']" label=""
            class="relative w-9 h-9 pt-2 grid place-items-center rounded-full text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
            type="button" click="$store.notifications.toggle()" x-bind:aria-expanded="$store.notifications.open" />

        <!-- Badge total non lus (+ halo quand un message arrive) -->
        <template x-if="$store.notifications.notReaded > 0">
            <span class="pointer-events-none absolute -top-1 -right-1 grid place-items-center">
                <span x-show="$store.notifications.pulse" x-cloak
                    class="absolute inline-flex h-4 w-4 rounded-full bg-rose-400 opacity-75 animate-ping"></span>
                <span x-text="$store.notifications.notReaded > 99 ? '99+' : $store.notifications.notReaded"
                    class="relative min-w-[16px] h-4 px-1 grid place-items-center rounded-full bg-rose-500 text-white text-[10px] font-semibold leading-none"></span>
            </span>
        </template>
    </div>
    <!-- Panneau -->
    <div x-show="$store.notifications.open" x-cloak x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 -translate-y-1 scale-[0.98]"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-x-2 top-16 z-50 flex max-h-[calc(100dvh-5rem)] w-auto flex-col overflow-hidden rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-800 dark:bg-gray-900 sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:max-h-[min(32rem,calc(100dvh-5rem))] sm:w-[360px] sm:max-w-[calc(100vw-2rem)] sm:origin-top-right">

        <!-- En-tête -->
        <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 border-b border-slate-100 px-4 pb-3 pt-3.5 dark:border-slate-800">
            <div class="flex min-w-0 items-center gap-2">
                <h2 class="text-[13.5px] font-semibold">Notifications</h2>
                <span x-show="$store.notifications.notReaded > 0" x-cloak x-text="$store.notifications.notReaded"
                    class="text-[11px] font-medium px-1.5 py-[1px] rounded-full bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400"></span>
            </div>
            <button @click="$store.notifications.markAllAsRead()" x-show="$store.notifications.notReaded > 0" x-cloak
                class="min-h-11 max-w-full cursor-pointer whitespace-normal text-right text-[12.5px] font-medium leading-tight text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300 sm:whitespace-nowrap">
                Tout marquer comme lu
            </button>
        </div>

        <!-- Liste -->
        <div class="min-h-0 max-h-[360px] flex-1 overflow-x-hidden overflow-y-auto scrollbar-thin">

            <template x-if="$store.notifications.items.length === 0">
                <div class="px-4 py-10 text-center">
                    <p class="text-[13px] text-slate-400 dark:text-slate-500">Aucune notification pour
                        l'instant</p>
                </div>
            </template>

            <template x-for="n in $store.notifications.items" :key="n.id">
                <div class="group relative flex min-w-0 gap-3 border-b border-slate-50 px-4 py-3 transition-colors last:border-0 hover:bg-slate-50 dark:border-slate-800/60 dark:hover:bg-slate-800/50"
                    :class="!n.read && 'bg-indigo-50/40 dark:bg-indigo-500/[0.06]'">
                    <!-- Pastille type -->
                    <div class="mt-0.5 shrink-0 w-8 h-8 rounded-full grid place-items-center" :class="{
                       'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400': n.type === 'success',
                       'bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400': n.type === 'alert',
                       'bg-indigo-50 text-indigo-600 dark:bg-indigo-500/10 dark:text-indigo-400': n.type === 'info',
                       'bg-red-50 text-red-600 dark:bg-red-500/10 dark:text-red-400': n.type === 'danger',
                       'bg-orange-50 text-orange-600 dark:bg-orange-500/10 dark:text-orange-400': n.type === 'warning',
                       'bg-slate-100 text-slate-600 dark:bg-slate-500/10 dark:text-slate-400': n.type === 'default',
                       'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400': n.type === 'pending',
                       'bg-violet-50 text-violet-600 dark:bg-violet-500/10 dark:text-violet-400': n.type === 'system'
                     }">
                        <svg x-show="n.type === 'success'" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 6 9 17l-5-5" />
                        </svg>
                        <svg x-show="n.type === 'alert'" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path
                                d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                        </svg>
                        <svg x-show="n.type === 'info'" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10" />
                            <path d="M12 16v-4M12 8h.01" />
                        </svg>
                        <!-- danger -->
                        <svg x-show="n.type === 'danger'" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10" />
                            <path d="m15 9-6 6M9 9l6 6" />
                        </svg>
                        <!-- warning -->
                        <svg x-show="n.type === 'warning'" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path
                                d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                        </svg>
                        <!-- default -->
                        <svg x-show="n.type === 'default' || (n.type !== 'info' && n.type !== 'danger' && n.type !== 'warning' && n.type !== 'pending' && n.type !== 'system')"
                            xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
                            <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
                        </svg>
                        <!-- pending : horloge -->
                        <svg x-show="n.type === 'pending'" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10" />
                            <path d="M12 6v6l4 2" />
                        </svg>
                        <!-- system : engrenage -->
                        <svg x-show="n.type === 'system'" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="3" />
                            <path
                                d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z" />
                        </svg>
                    </div>
                    <!-- Contenu -->
                    <div class="min-w-0 flex-1">
                        <div class="flex min-w-0 items-start justify-between gap-2">
                            <p class="min-w-0 break-words text-[13px] font-medium leading-snug [overflow-wrap:anywhere]" x-text="n.title"></p>
                            <span x-show="!n.read" class="mt-1 shrink-0 w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                        </div>
                        <p class="mt-0.5 break-words text-[12.5px] leading-snug text-slate-500 dark:text-slate-400 [overflow-wrap:anywhere] line-clamp-2"
                            x-text="n.message"></p>
                        <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="break-words text-[11.5px] text-slate-400 dark:text-slate-500" x-text="n.time"></span>
                            <a x-show="n.url" :href="n.url" @click="$store.notifications.markAsRead(n.id, n.read)"
                                class="inline-flex items-center gap-1 text-[11px] font-medium text-indigo-600 dark:text-indigo-400
                                hover:text-indigo-800 dark:hover:text-indigo-300 transition-colors">
                                <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                                Voir
                            </a>
                            <x-button icon="check" label="" class="inline-flex items-center gap-1 text-[11px] font-medium text-indigo-600 dark:text-indigo-400
                                hover:text-indigo-800 dark:hover:text-indigo-300 transition-colors"
                                title="marqué comme lue"
                                :attributes="['x-show'=>'n.read == false','@click'=>'$store.notifications.markAsRead(n.id, n.read)']" />
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Pied -->
        <div x-show="$store.notifications.items.length >= 5"
            class="border-t border-slate-100 px-4 py-2.5 dark:border-slate-800">
            <a href="/dashboard/account/notifications"
                class="btn-link w-full text-center text-[12.5px] font-medium text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white py-1 transition-colors">
                Voir toutes les notifications
            </a>
        </div>

    </div>
</div>