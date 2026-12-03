@cdn('scripts', '/dashboard/assets/scripts/form.js')
@cdn('scripts', '/dashboard/assets/scripts/realtime-organisations.js')
<?php
// Colonnes : `sortable` est activé globalement (prop du composant), on le coupe où il n'a pas de sens.
$userColumns = [
    ['key' => 'id', 'label' => 'ID', 'width' => '5rem', 'sortable' => false],
    ['key' => 'name', 'label' => 'Titre', 'sortable' => false],
    ['key' => 'rules', 'label' => 'Régles', 'sortable' => false],
    ['key' => 'status', 'label' => 'Statut', 'sortable' => false],
    ['key' => 'actions', 'label' => 'Action', 'sortable' => false, 'align' => 'right'],
];
?>

<x-table id="organisations-table" variant="plain" store="realtimeOrganisations" store-rows-key="list"
    store-total-key="totalItems" store-loading-key="loading" store-query-method="query" store-autoload
    :columns="$userColumns" sortable selectable sticky-header max-height="340px" :page-size="5"
    :page-sizes="[5, 10, 25, 50, 100]" empty-message="Aucune organisation" no-results-message="Aucun résultat trouvé">

    <x-slot:actions>
        <x-container :reduiceable=" true" size="xxl" title="" class="my-1">
            <x-slot:actions>
                <x-select parent_class="flex col items-right my-3 px-3" name="perPage"
                    :attributes="['@change'=>'$store.realtimeOrganisations.sortByStatus($event.target.value)']"
                    :options="[
                    ['label'=>'Tous les statuts','value'=>'all'],
                    ['label'=>'joignable','value'=>'active'],
                    ['label'=>'Fermée','value'=>'inactive'],
                ]" />
                <!-- Recherche -->
                <x-input name="search" type="search" placeholder="Titre, slug, desc…" parent_class="flex flex-col gap-1"
                    :attributes="['x-model'=>'$store.realtimeOrganisations.filters.search','@input.debounce.300ms'=>'$store.realtimeOrganisations.applyDateFilter()']" />

                <x-button parent_class="mr-1" label="Actualiser" class="link" type="button" loadingExpr="isLoading"
                    click="reload();" />
                <x-button parent_class="mr-1" label="Nouvelle" class="add" type="button" :icon="['name' => 'add']"
                    click="$store.realtimeOrganisations.new();" />
            </x-slot:actions>
            <div class="p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
                <x-input type="date" label="Date début" :attributes="['x-model'=>'$store.realtimeOrganisations.filters.dateFrom',
                    '@change'=>'$store.realtimeOrganisations.applyDateFilter()']" />
                <x-input type="date" label="Date fin" :attributes="['x-model'=>'$store.realtimeOrganisations.filters.dateTo',
                    '@change'=>'$store.realtimeOrganisations.applyDateFilter()']" />
            </div>
        </x-container>
    </x-slot:actions>
    <x-slot:bulk>
        <x-button parent_class="mr-1" label="Supprimer la sélection" class="delete" type="button"
            :attributes="['@click' => '$store.realtimeOrganisations.removeSelected(selectedRows.map(r=>r.id))']"
            :icon="['name' => 'delete']" />
    </x-slot:bulk>
    <x-slot:cell-name>
        <div class="min-w-0">
            <div class="truncate text-sm font-medium text-gray-900 dark:text-gray-100" x-text="row.name">
            </div>
        </div>
    </x-slot:cell-name>
    <x-slot:cell-rules>
        <div class="flex items-center gap-1.5 text-gray-500 dark:text-gray-400">
            <span x-text="row.rules"></span>
        </div>
    </x-slot:cell-rules>
    <x-slot:cell-status>
        <button type="button" @click="$store.realtimeOrganisations.toggleStatus(row)"
            class="cursor-pointer rounded-full px-2 py-0.5 text-xs font-medium transition-colors"
            :class="row.status == 'active'
                            ? 'bg-green-100 text-green-700 hover:bg-green-200 dark:bg-green-900/40 dark:text-green-300 dark:hover:bg-green-900/60'
                            : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600'" x-text="row.status  == 'active' ? 'joignable' : 'Fermée'"></button>
    </x-slot:cell-status>

    <x-slot:cell-actions>
        <div class="flex items-center justify-end gap-1">
            <x-button title="Voir" label=""
                class="cursor-pointer rounded-lg p-1.5 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-gray-200"
                type="button" click="$store.realtimeOrganisations.view(row);" :icon="['name' => 'view']" />
            <x-button title="Modifier" label=""
                class="cursor-pointer rounded-lg p-1.5 text-blue-600 transition-colors hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-900/20"
                type="button" click="$store.realtimeOrganisations.edit(row);" :icon="['name' => 'edit']" />
            <x-button title="Supprimer" label=""
                class="cursor-pointer rounded-lg p-1.5 text-red-600 transition-colors hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/20"
                type="button" click="$store.realtimeOrganisations.removeOne(row);" :icon="['name' => 'trash']" />
        </div>
    </x-slot:cell-actions>
</x-table>

<x-modal title="Détails de: <b x-text='$store.realtimeOrganisations.viewing?.name?.toUpperCase()'></b>" open="viewing"
    store="$store.realtimeOrganisations" :closable="true" id="rlOrgs-modal" size="xxl">
    <template x-if="$store.realtimeOrganisations.viewing">
        <x-container :reduiceable="false" :scrollable="true" class="mx-auto w-full" maxHeight="60vh" size="xxl">
            <x-slot:components>
                <div class="flex items-start justify-between gap-4">
                    <div class="flex items-center gap-4 min-w-0">
                        <!-- Avatar / initiales -->
                        <div
                            class="flex-shrink-0 flex items-center justify-center w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white font-bold text-lg shadow-sm">
                            <span x-text="$store.realtimeOrganisations.viewing.name?.charAt(0)?.toUpperCase()"></span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 truncate"
                                x-text="$store.realtimeOrganisations.viewing.name"></h3>
                            <p
                                class="text-sm text-gray-500 dark:text-gray-400 truncate flex items-center gap-1.5 mt-0.5">
                                <span class="inline-flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207" />
                                    </svg>
                                    <span x-text="$store.realtimeOrganisations.viewing.slug"></span>
                                </span>
                                <span class="text-gray-300 dark:text-gray-600">·</span>
                                <span class="inline-flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M7 20l4-16m2 16l4-16M6 9h14M4 15h14" />
                                    </svg>
                                    <span x-text="$store.realtimeOrganisations.viewing.id"></span>
                                </span>
                            </p>
                        </div>
                    </div>

                    <!-- Statut -->
                    <button type="button"
                        @click="$store.realtimeOrganisations.toggleStatus($store.realtimeOrganisations.viewing)"
                        class="cursor-pointer inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold transition-colors shadow-sm"
                        :class="$store.realtimeOrganisations.viewing.status == 'active'
                            ? 'bg-green-100 text-green-700 hover:bg-green-200 dark:bg-green-900/40 dark:text-green-300 dark:hover:bg-green-900/60'
                            : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600'">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full opacity-75"
                                :class="$store.realtimeOrganisations.viewing.status == 'active' ? 'bg-green-400' : 'bg-gray-400'"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2"
                                :class="$store.realtimeOrganisations.viewing.status == 'active' ? 'bg-green-500' : 'bg-gray-500'"></span>
                        </span>
                        <span
                            x-text="$store.realtimeOrganisations.viewing.status == 'active' ? 'Joignable' : 'Fermée'"></span>
                    </button>
                </div>
            </x-slot:components>
            <x-slot:components>
                <!-- Statistiques -->
                <div class="grid grid-cols-2 gap-3 px-4 py-3">
                    <div
                        class="rounded-xl bg-gray-50 dark:bg-gray-800/50 p-3.5 border border-gray-100 dark:border-gray-700/50">
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Nombre
                            de règles</dt>
                        <dd class="mt-1.5 text-sm font-semibold text-gray-900 dark:text-gray-100"
                            x-text="$store.realtimeOrganisations.viewing.rules ?? 'Aucune règle!'"></dd>
                    </div>
                    <div
                        class="rounded-xl bg-gray-50 dark:bg-gray-800/50 p-3.5 border border-gray-100 dark:border-gray-700/50">
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Créé
                        </dt>
                        <dd class="mt-1.5 text-sm font-semibold text-gray-900 dark:text-gray-100"
                            x-text="$store.realtimeOrganisations.viewing.created_at"></dd>
                    </div>
                </div>
                <!-- Description avec affichage adaptatif -->
                <x-container :reduiceable="true">
                    <x-slot:title>
                        <h4 class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                            Description</h4>
                    </x-slot:title>
                    <p class="text-sm text-gray-900 dark:text-gray-100 leading-relaxed"
                        x-text="$store.realtimeOrganisations.viewing.description"></p>
                </x-container>
            </x-slot:components>
            <x-slot:footer>
                <x-button title="Modifier" label=""
                    class="cursor-pointer rounded-lg p-2 text-blue-600 transition-colors hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-900/20"
                    type="button" click="$store.realtimeOrganisations.edit($store.realtimeOrganisations.viewing);"
                    :icon="['name' => 'edit']" />
                <x-button title="Supprimer" label=""
                    class="cursor-pointer rounded-lg p-2 text-red-600 transition-colors hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/20"
                    type="button" click="$store.realtimeOrganisations.removeOne($store.realtimeOrganisations.viewing);"
                    :icon="['name' => 'trash']" />
                <x-button title="Annuler" label=""
                    class="cursor-pointer p-2 rounded-lg transition-colors hover:bg-gray-100 dark:hover:bg-gray-700"
                    type="button" :attributes="['@click'=>'$store.realtimeOrganisations.viewing = null;']"
                    :icon="['name' => 'x']" />
            </x-slot:footer>
        </x-container>
    </template>
</x-modal>