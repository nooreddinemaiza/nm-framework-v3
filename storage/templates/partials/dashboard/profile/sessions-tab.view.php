<div x-show="!$store.sessions.loading"
    class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200/80 dark:border-gray-700/60">

    <!-- Barre d'actions groupées -->
    <div
        class="flex flex-wrap items-center justify-between gap-3 px-6 py-3 border-b border-gray-200 dark:border-gray-700">
        <div class="text-sm text-gray-500 dark:text-gray-400">
            <span x-show="$store.sessions.selected.length > 0"
                x-text="`${$store.sessions.selected.length} session(s) sélectionnée(s)`"></span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Actions sur la sélection -->
            <template x-if="$store.sessions.selected.length > 0">
                <div class="flex items-center gap-2">
                    <x-button label="Déconnecter" class="logout" type="button" :icon="['name' => 'logout']"
                        click="$store.sessions.disconnectSelection()" />
                    <x-button label="Supprimer" class="delete" type="button" :icon="['name' => 'trash']"
                        click="$store.sessions.removeSelection()" />

                    <span class="w-px h-4 bg-gray-200 dark:bg-gray-700"></span>
                </div>
            </template>

            <!-- Actions globales -->
            <x-button label="Déconnecter les autres" class="logout" type="button" :icon="['name' => 'logout']"
                click="$store.sessions.disconnectAll()"
                xShow="$store.sessions.selectableList.length>0 && $store.sessions.selected.length===0" />
            <x-button label="Supprimer les autres" class="delete" type="button" :icon="['name' => 'trash']"
                click="$store.sessions.removeAll()"
                xShow="$store.sessions.selectableList.length>0 && $store.sessions.selected.length===0" />
            <x-button label="Actualiser" class="refresh" type="button" :icon="['name' => 'refresh']"
                click="$store.sessions.load()" />
        </div>
    </div>

    <div class="flex-1 overflow-auto">
        <table class="w-full">
            <thead class="bg-gray-50 dark:bg-gray-700 sticky top-0">
                <tr>
                    <th class="px-4 py-3 w-10">
                        <input type="checkbox" :checked="$store.sessions.isAllSelected"
                            @change="$store.sessions.toggleSelectAll()"
                            :disabled="$store.sessions.selectableList.length === 0" class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500
                                   dark:border-gray-600 dark:bg-gray-700 disabled:opacity-40" />
                    </th>
                    <th
                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                        ID
                    </th>
                    <th
                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                        Navigateur
                    </th>
                    <th
                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                        Adresse IP
                    </th>
                    <!-- <th @click="$store.sessions.setSort('created_at')"
                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider cursor-pointer select-none hover:text-gray-700 dark:hover:text-gray-100">
                        Créé le
                    </th> -->
                    <th
                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                        Dernière activité
                    </th>
                    <th
                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                        Expire le
                    </th>
                    <th
                        class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                        Actions
                    </th>
                </tr>
            </thead>
            <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                <template x-for="session in $store.sessions.list" :key="session.id">
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                        :class="session.current && 'bg-indigo-50/50 dark:bg-indigo-900/10'">

                        <td class="px-4 py-4">
                            <input type="checkbox" :checked="$store.sessions.selected.includes(session.id)"
                                :disabled="session.current" @change="$store.sessions.toggleSelect(session.id)"
                                class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500
                                       dark:border-gray-600 dark:bg-gray-700 disabled:opacity-30 disabled:cursor-not-allowed" />
                        </td>

                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm font-medium text-gray-900 dark:text-gray-100" x-text="session.id"></div>
                        </td>

                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center gap-2">
                                <span class="flex items-center justify-center w-7 h-7 rounded-full text-base
                                             bg-gray-100 dark:bg-gray-700"
                                    x-text="$store.sessions.getBrowserInfo(session.user_agent).icon"></span>
                                <span class="text-sm text-gray-700 dark:text-gray-300"
                                    x-text="$store.sessions.getBrowserInfo(session.user_agent).name"></span>
                            </div>
                        </td>

                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                            <span x-text="session.ip_address"></span>
                        </td>

                        <!-- <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                            <span x-text="$store.sessions.formatDate(session.created_at)"></span>
                        </td> -->

                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                            <span x-text="$store.sessions.formatDate(session.last_activity_at)"></span>
                        </td>

                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                            <span x-text="$store.sessions.formatDate(session.expires_at)"></span>
                        </td>

                        <td class="px-6 py-4 whitespace-nowrap text-right">
                            <template x-if="session.current">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium
                                             text-indigo-700 bg-indigo-100
                                             dark:text-indigo-300 dark:bg-indigo-900/40">
                                    Session actuelle
                                </span>
                            </template>

                            <template x-if="!session.current">
                                <div class="flex items-center justify-end gap-1">
                                    <x-button label="" class="cursor-pointer p-1.5 rounded-lg text-gray-500 
                                               dark:text-gray-400 transition-colors" type="button"
                                        :icon="['name' => 'view']" click="$store.sessions.viewSession(session)" />
                                    <x-button label="" class="cursor-pointer p-1.5 rounded-lg text-amber-600 
                                               dark:text-amber-400  transition-colors" type="button"
                                        :icon="['name' => 'logout']"
                                        click="$store.sessions.disconnectOne(session.id)" />
                                    <x-button label="" class="cursor-pointer p-1.5 rounded-lg text-red-600 
                                               dark:text-red-400 0 transition-colors" type="button"
                                        :icon="['name' => 'remove']" click="$store.sessions.removeOne(session.id)" />

                                </div>
                            </template>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>

        <!-- Empty State -->
        <div x-show="$store.sessions.list.length === 0 && !$store.sessions.loading" class="text-center py-12">
            <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z" />
            </svg>
            <h3 class="mt-2 text-sm font-medium text-gray-900 dark:text-gray-100">Aucun résultat trouvé</h3>
        </div>
    </div>

    <!-- Modale "Voir" les détails d'une session -->
    <div x-show="$store.sessions.viewing" x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 px-4"
        @click.self="$store.sessions.viewing = null">
        <div
            class="bg-white dark:bg-gray-800 rounded-xl shadow-lg w-full max-w-md p-6 border border-gray-200 dark:border-gray-700">
            <template x-if="$store.sessions.viewing">
                <div class="space-y-3">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Détails de la session</h3>
                        <button @click="$store.sessions.viewing = null"
                            class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="flex items-center gap-2 text-sm">
                        <span
                            class="flex items-center justify-center w-8 h-8 rounded-full text-lg bg-gray-100 dark:bg-gray-700"
                            x-text="$store.sessions.getBrowserInfo($store.sessions.viewing.user_agent).icon"></span>
                        <span class="text-gray-700 dark:text-gray-300"
                            x-text="$store.sessions.getBrowserInfo($store.sessions.viewing.user_agent).name"></span>
                    </div>
                    <dl class="text-sm divide-y divide-gray-100 dark:divide-gray-700">
                        <div class="flex justify-between py-2">
                            <dt class="text-gray-500 dark:text-gray-400">IP</dt>
                            <dd class="text-gray-900 dark:text-gray-100" x-text="$store.sessions.viewing.ip_address">
                            </dd>
                        </div>
                        <div class="flex justify-between py-2">
                            <dt class="text-gray-500 dark:text-gray-400">Créé le</dt>
                            <dd class="text-gray-900 dark:text-gray-100"
                                x-text="$store.sessions.formatDate($store.sessions.viewing.created_at)"></dd>
                        </div>
                        <div class="flex justify-between py-2">
                            <dt class="text-gray-500 dark:text-gray-400">Dernière activité</dt>
                            <dd class="text-gray-900 dark:text-gray-100"
                                x-text="$store.sessions.formatDate($store.sessions.viewing.last_activity_at)"></dd>
                        </div>
                        <div class="flex justify-between py-2">
                            <dt class="text-gray-500 dark:text-gray-400">Expire le</dt>
                            <dd class="text-gray-900 dark:text-gray-100"
                                x-text="$store.sessions.formatDate($store.sessions.viewing.expires_at)"></dd>
                        </div>
                        <div class="py-2">
                            <dt class="text-gray-500 dark:text-gray-400 mb-1">User agent</dt>
                            <dd class="text-gray-700 dark:text-gray-300 break-all text-xs"
                                x-text="$store.sessions.viewing.user_agent"></dd>
                        </div>
                    </dl>
                </div>
            </template>
        </div>
    </div>
</div>