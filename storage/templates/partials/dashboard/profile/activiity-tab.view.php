<div x-show="!$store.activities.loading"
    class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200/80 dark:border-gray-700/60 ">
    <div class="flex-1 overflow-auto">
        <x-container :reduiceable="true" size="xxl" title="Filtres" class="my-1">
            <x-slot:actions>
                <!-- Recherche -->
                <x-input name="search" type="search" placeholder="Action, IP, navigateur…" :attributes="[
                'x-model'=>'$store.activities.filters.search',
                    '@input'=>'$store.activities.onSearchInput()',]" />

                <!-- Tri + ordre -->
                <div class="flex flex-col gap-1">
                    <div class="flex gap-1">
                        <x-select parent_class="flex flex-col gap-1" name="perPage"
                            xModel="$store.activities.filters.perPage" :attributes="['x-model'=>'$store.activities.itemsPerPage',
                    '@change'=>'$store.activities.setPerPage($event.target.value)']" :options="[
                    ['label'=>'Date','value'=>'created_at','selected'=>true],
                    ['label'=>'Action','value'=>'action'],
                    ['label'=>'Adresse IP','value'=>'ip_address'],
                ]" />
                        <x-button parent_class="flex items-right my-3 px-3" label="" class="btn cursor-pointer"
                            type="button" loadingExpr="$store.activities.loading"
                            click="$store.activities.filters.sortDir=$store.activities.filters.sortDir==='asc'?'desc':'asc';$store.activities.load(1)">
                            <x-slot:icon>
                                <i :class="{
                        'fa-solid fa-arrow-up-wide-short': $store.activities.filters.sortDir === 'asc',
                        'fa-solid fa-arrow-down-wide-short': $store.activities.filters.sortDir === 'desc'
                      }" class="text-sm"></i>
                            </x-slot:icon>
                        </x-button>
                    </div>
                </div>

                <!-- Lignes par page + Réinitialiser -->
                <x-select parent_class="flex flex-col gap-1" name="perPage" xModel="$store.activities.filters.perPage"
                    :attributes="['x-model'=>'$store.activities.itemsPerPage',
                    '@change'=>'$store.activities.setPerPage($event.target.value)']" :options="[['label'=>'5 lignes','value'=>'5'],
                    ['label'=>'10 lignes','value'=>'10','selected'=>true],
                    ['label'=>'25 lignes','value'=>'25'],
                    ['label'=>'50 lignes','value'=>'50'],
                    ['label'=>'100 lignes','value'=>'100'],
                ]" />
                <x-button :passed="!in_array('account.activity_delete',$admin_permissions)" parent_class="col ml-auto"
                    label="Vider" class="delete" type="button" loadingExpr="$store.activities.loading" :attributes="[
                        '@click'=>'$store.activities.removeAll()',
                        'x-show'=>'$store.activities.list.length > 0'
                        ]" :icon="['name' => 'trash']" />
                <x-button parent_class="flex items-right my-3 px-3" label="Actualiser" class="refresh" type="button"
                    loadingExpr="$store.activities.loading" click="$store.activities.load();" :icon="['name' => 'refresh']" />
            </x-slot:actions>

            <!-- Barre de filtres -->
            <div class="p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
                <!-- Date début -->
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                        Du
                    </label>
                    <input type="date" x-model="$store.activities.filters.dateFrom"
                        @change="$store.activities.applyDateFilter()" class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg 
                      bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-100 
                      focus:outline-none focus:ring-2 focus:ring-indigo-400 focus:border-transparent
                      transition duration-150 ease-in-out">
                </div>

                <!-- Date fin -->
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                        Au
                    </label>
                    <input type="date" x-model="$store.activities.filters.dateTo"
                        @change="$store.activities.applyDateFilter()" class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg 
                      bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-100 
                      focus:outline-none focus:ring-2 focus:ring-indigo-400 focus:border-transparent
                      transition duration-150 ease-in-out">
                </div>
            </div>
        </x-container>
        <x-container :reduiceable="false" :scrollable="true" maxHeight="340px" size="xxl" class="my-1">
            <table class="w-full">
                <thead class="bg-gray-50 dark:bg-gray-700 sticky top-0">
                    <tr>
                        <th
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                            ID
                        </th>
                        <th
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                            Action
                        </th>
                        <th @click="$store.activities.setSort('created_at')"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider cursor-pointer select-none hover:text-gray-700 dark:hover:text-gray-100">
                            Créé le
                            <i class="fa-solid fa-sort ml-1"
                                x-show="$store.activities.filters.sortBy !== 'created_at'"></i>
                            <i :class="$store.activities.filters.sortDir === 'asc' ? 'fa-solid fa-sort-up ml-1' : 'fa-solid fa-sort-down ml-1'"
                                x-show="$store.activities.filters.sortBy === 'created_at'"></i>
                        </th>
                        <th
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                            Adresse IP
                        </th>
                        <th
                            class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                            Navigateur
                        </th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                    <!-- $store.activities.list contient déjà uniquement les éléments de la page en cours -->
                    <template x-for="activity in $store.activities.list" :key="activity.id">
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center">
                                    <div class="ml-4">
                                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100"
                                            x-text="activity.id">
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium"
                                    x-text="activity.action">
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                <span x-text="$store.activities.formatDate(activity.created_at)"></span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                <span x-text="activity.ip"></span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                <span
                                    class="flex items-center justify-center w-8 h-8 rounded-full text-lg bg-gray-100 dark:bg-gray-700"
                                    x-text="$store.sessions.getBrowserInfo(activity.agent).icon"></span>
                                <span class="text-gray-700 dark:text-gray-300"
                                    x-text="$store.sessions.getBrowserInfo(activity.agent).name"></span>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
            <!-- Empty State -->
            <div x-show="$store.activities.list.length === 0 && !$store.activities.loading" class="text-center py-12">
                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z" />
                </svg>
                <h3 class="mt-2 text-sm font-medium text-gray-900 dark:text-gray-100">Aucun résultat trouvé</h3>
            </div>
        </x-container>
        <x-container :reduiceable="false" :scrollable="false" size="xxl">
            <x-pagination type="store" store="activities" store-last-page-key="totalPages" store-total-key="totalItems"
                store-per-page-key="itemsPerPage" :show-first-last="false" :show-summary="true" color="blue"
                variant="chip" :show-labels="true" navClass="flex col" :isSidebar="true" />
        </x-container>
    </div>
</div>