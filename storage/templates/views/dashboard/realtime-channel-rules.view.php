@cdn('scripts', '/dashboard/assets/scripts/form.js')
@cdn('scripts', '/dashboard/assets/scripts/realtime-org-rules.js')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeJson = static fn(mixed $value): string => htmlspecialchars(
    json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
?>
<section x-cloak x-data
    data-csrf="<?= $escape($csrf_token) ?>" class="mx-auto max-w-7xl space-y-5 px-2 pb-6 sm:px-4 lg:px-6">
    <x-alert variant="warning"
        message="Ces règles contrôlent l’accès aux canaux temps réel. Toute modification peut affecter la confidentialité des événements." />

    @php
    // \Core\Debug\Debug::printR($rules[0]);

    $userColumns = [
    ['key' => 'id', 'label' => 'ID', 'width' => '5rem'],
    ['key' => 'name', 'label' => 'Règle'],
    ['key' => 'action', 'label' => 'Action / effet', 'sortable' => false],
    ['key' => 'subject_type', 'label' => 'Sujet', 'sortable' => false],
    ['key' => 'enabled', 'label' => 'État', 'sortable' => false],
    ['key' => 'actions', 'label' => 'Action', 'sortable' => false, 'align' => 'right'],
    ];
    @endphp
    <x-table id="org-rules-table" variant="plain" store="realtimeOrgRules" store-rows-key="list"
        store-total-key="totalItems" store-loading-key="loading" store-query-method="query" store-autoload
        :columns="$userColumns" sortable selectable sticky-header max-height="340px" :page-size="5"
        :page-sizes="[5, 10, 25, 50, 100]" empty-message="Aucun enfant" no-results-message="Aucun résultat trouvé">
        <x-slot:actions>
            <x-container :reduiceable=" true" size="xxl" title="" class="my-1">
                <x-slot:actions>
                    <x-select parent_class="flex col items-right my-3 px-3" name="perPage"
                        :attributes="['@change'=>'$store.realtimeOrgRules.sortByStatus($event.target.value)']" :options="[
                    ['label'=>'Tous les statuts','value'=>'all'],
                    ['label'=>'active','value'=>'active'],
                    ['label'=>'inactive','value'=>'inactive'],
                ]" />
                    <!-- Recherche -->
                    <x-input name="search" type="search" placeholder="Régle, canal, act…"
                        parent_class="flex flex-col gap-1"
                        :attributes="['x-model'=>'$store.realtimeOrgRules.filters.search','@input.debounce.300ms'=>'$store.realtimeOrgRules.applyDateFilter()']" />

                    <x-button parent_class="mr-1" label="Actualiser" class="link" type="button" loadingExpr="isLoading"
                        click="reload();" />
                    <x-button parent_class="mr-1" label="Nouvel" class="add" type="button" icon="add"
                        click="$store.realtimeOrgRules.new();" />
                </x-slot:actions>
                <div class="p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
                    <x-input type="date" label="Date début" :attributes="['x-model'=>'$store.realtimeOrgRules.filters.dateFrom',
                    '@change'=>'$store.realtimeOrgRules.applyDateFilter()']" />
                    <x-input type="date" label="Date fin" :attributes="['x-model'=>'$store.realtimeOrgRules.filters.dateTo',
                    '@change'=>'$store.realtimeOrgRules.applyDateFilter()']" />
                </div>
            </x-container>
        </x-slot:actions>
        <x-slot:bulk>
            <x-button parent_class="mr-1" label="Supprimer la sélection" class="delete" type="button"
                :attributes="['@click' => '$store.realtimeOrgRules.removeSelected(selectedRows.map(r=>r.id))']"
                icon="delete" />
        </x-slot:bulk>

        <x-slot:cell-name>
            <div class="min-w-0">
                <div class="font-semibold text-slate-900 dark:text-white" x-text="row.name"></div>
                <code class="text-xs text-slate-500 dark:text-slate-400" x-text="row.pattern"></code>
            </div>
        </x-slot:cell-name>
        <x-slot:cell-action>
            <div class="min-w-0">
                <span class="font-medium" x-text="row.action"></span>
                <span class="text-slate-500 dark:text-slate-400" x-text="' / ' + row.effect"></span>
            </div>
        </x-slot:cell-action>
        <x-slot:cell-subject_type>
            <div class="flex items-center gap-1.5 text-gray-500 dark:text-gray-400">
                <span x-text="row.subject_type"></span>
                <span x-show="row.subject_value" class="text-slate-500" x-text="' : ' + row.subject_value"></span>
                <span x-show="row.subject_param" class="text-slate-500" x-text="' {' + row.subject_param + '}'"></span>
                <span x-show="Number(row.auto_subscribe) === 1"
                    class="ml-1 rounded-full bg-indigo-100 px-2 py-0.5 text-xs text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">auto</span>
            </div>
        </x-slot:cell-subject_type>

        <x-slot:cell-enabled>
            <button type="button" @click="$store.realtimeOrgRules.toggleStatus(row)"
                class="cursor-pointer rounded-full px-2 py-0.5 text-xs font-medium transition-colors"
                :class="row.enabled ? 'bg-green-100 text-green-700 hover:bg-green-200 dark:bg-green-900/40 dark:text-green-300 dark:hover:bg-green-900/60'
                            : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600'" x-text="row.enabled  ? 'Active' : 'Inactive'"></button>
        </x-slot:cell-enabled>

        <x-slot:cell-actions>
            <div class="flex items-center justify-end gap-1">
                <x-button title="Modifier" label=""
                    class="cursor-pointer rounded-lg p-1.5 text-blue-600 transition-colors hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-900/20"
                    type="button" click="$store.realtimeOrgRules.edit(row);" icon="edit" />
                <x-button title="Supprimer" label=""
                    class="cursor-pointer rounded-lg p-1.5 text-red-600 transition-colors hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/20"
                    type="button" click="$store.realtimeOrgRules.removeOne(row);" icon="trash" />
            </div>
        </x-slot:cell-actions>
    </x-table>
</section>