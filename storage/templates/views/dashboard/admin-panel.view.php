@cdn('scripts','/dashboard/assets/scripts/admin-panel.js')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeJson = static fn(mixed $value): string => htmlspecialchars(
    json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$inputClass = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100';
$ghostBtn = 'inline-flex cursor-pointer items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700';
$iconBtn = 'flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg';
?>
<section x-cloak x-data x-init="$store.adminPanel.initialize($el)" data-resources="<?= $safeJson($resources) ?>"
    data-csrf="<?= $escape($csrf_token) ?>" data-base="<?= $escape($baseUrl) ?>" data-initial="<?= $escape($initial) ?>"
    class="mx-auto max-w-7xl space-y-4 px-2 pb-6 sm:px-4 lg:px-6">

    <!-- ===================== Ressources ===================== -->
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 dark:border-slate-700" role="tablist">
        <template x-for="r in $store.adminPanel.resources" :key="r.slug">
            <button type="button" role="tab" @click="$store.adminPanel.select(r.slug)"
                :aria-selected="($store.adminPanel.current === r.slug).toString()"
                class="-mb-px cursor-pointer border-b-2 px-3 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                :class="$store.adminPanel.current === r.slug
                    ? 'border-indigo-600 text-indigo-700 dark:border-indigo-400 dark:text-indigo-300'
                    : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'"
                x-text="r.label"></button>
        </template>
    </div>

    <!-- ===================== Barre d'outils ===================== -->
    <div class="flex flex-wrap items-center gap-2" x-show="$store.adminPanel.meta">
        <div class="relative min-w-[200px] flex-1">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400"></i>
            <input type="search" placeholder="Rechercher…" aria-label="Rechercher"
                x-model="$store.adminPanel.query.search" @input.debounce.400ms="$store.adminPanel.applyFilters()"
                class="<?= $inputClass ?> pl-8">
        </div>

        <select x-show="$store.adminPanel.canTrash" x-model="$store.adminPanel.query.trashed"
            @change="$store.adminPanel.applyFilters()" aria-label="Corbeille" class="<?= $inputClass ?> !w-auto">
            <option value="">Actifs</option>
            <option value="with">Actifs + corbeille</option>
            <option value="only">Corbeille seule</option>
        </select>

        <button type="button" class="<?= $ghostBtn ?>" @click="$store.adminPanel.load()"
            :disabled="$store.adminPanel.loading" title="Actualiser">
            <i class="fa-solid fa-rotate" :class="$store.adminPanel.loading ? 'fa-spin' : ''"></i>
        </button>
        <button type="button" class="<?= $ghostBtn ?>" @click="$store.adminPanel.filtersOpen = !$store.adminPanel.filtersOpen"
            :aria-expanded="$store.adminPanel.filtersOpen.toString()">
            <i class="fa-solid fa-filter"></i> Filtres
            <span x-show="$store.adminPanel.activeFilterCount > 0" x-cloak
                class="rounded-full bg-indigo-600 px-1.5 text-[10px] font-semibold text-white"
                x-text="$store.adminPanel.activeFilterCount"></span>
        </button>
        <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
            <button type="button" class="<?= $ghostBtn ?>" @click="open = !open" :aria-expanded="open.toString()" title="Colonnes affichées">
                <i class="fa-solid fa-table-columns"></i> Colonnes
            </button>
            <div x-show="open" x-cloak
                class="absolute right-0 z-20 mt-1 w-52 space-y-1 rounded-xl border border-slate-200 bg-white p-2 shadow-lg dark:border-slate-700 dark:bg-slate-800">
                <template x-for="c in $store.adminPanel.meta?.columns || []" :key="c.key">
                    <label class="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700">
                        <input type="checkbox" :checked="!$store.adminPanel.hiddenCols.includes(c.key)"
                            @change="$store.adminPanel.toggleColumn(c.key)"
                            class="rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                        <span x-text="c.label"></span>
                    </label>
                </template>
            </div>
        </div>
        <button type="button" class="<?= $ghostBtn ?>" x-show="$store.adminPanel.can('import') && $store.adminPanel.can('create')"
            @click="$store.adminPanel.openImport()">
            <i class="fa-solid fa-file-import"></i> Importer
        </button>
        <button type="button" class="<?= $ghostBtn ?>" x-show="$store.adminPanel.can('export')"
            @click="$store.adminPanel.openExport()">
            <i class="fa-solid fa-file-export"></i> Exporter
        </button>
        <button type="button" class="<?= $ghostBtn ?>" x-show="$store.adminPanel.can('stats')"
            @click="$store.adminPanel.openStats()">
            <i class="fa-solid fa-chart-simple"></i> Statistiques
        </button>
        <button type="button" class="<?= $ghostBtn ?>" x-show="$store.adminPanel.can('seed')"
            @click="$store.adminPanel.openSeed()">
            <i class="fa-solid fa-seedling"></i> Générer
        </button>
        <button type="button" class="<?= $ghostBtn ?>" x-show="$store.adminPanel.can('findReplace')"
            :disabled="$store.adminPanel.frFields.length === 0" @click="$store.adminPanel.openFindReplace()">
            <i class="fa-solid fa-arrows-rotate"></i> Remplacer
        </button>

        <button type="button" x-show="$store.adminPanel.can('purge')" @click="$store.adminPanel.openPurge()"
            class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-red-200 bg-white px-3 py-2 text-sm font-medium text-red-600 hover:bg-red-50 dark:border-red-900 dark:bg-slate-800 dark:text-red-300 dark:hover:bg-red-900/20">
            <i class="fa-solid fa-broom"></i> Purger
        </button>
        <button type="button" x-show="$store.adminPanel.can('create')" @click="$store.adminPanel.openCreate()"
            class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-indigo-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400">
            <i class="fa-solid fa-plus text-[11px]"></i>
            <span x-text="'Nouveau · ' + ($store.adminPanel.meta?.singular || '')"></span>
        </button>
    </div>

    <!-- ===================== Scopes (onglets) ===================== -->
    <div class="flex flex-wrap gap-1.5" x-show="($store.adminPanel.meta?.scopes || []).length > 0" x-cloak role="tablist"
        aria-label="Filtres rapides">
        <button type="button" @click="$store.adminPanel.setScope('')"
            class="cursor-pointer rounded-full px-3 py-1 text-xs font-medium ring-1 ring-inset transition"
            :class="$store.adminPanel.query.scope === '' ? 'bg-indigo-600 text-white ring-indigo-600' : 'bg-white text-slate-600 ring-slate-300 hover:bg-slate-50 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-600'">Tous</button>
        <template x-for="s in $store.adminPanel.meta?.scopes || []" :key="s.name">
            <button type="button" @click="$store.adminPanel.setScope(s.name)"
                class="cursor-pointer rounded-full px-3 py-1 text-xs font-medium ring-1 ring-inset transition"
                :class="$store.adminPanel.query.scope === s.name ? 'bg-indigo-600 text-white ring-indigo-600' : 'bg-white text-slate-600 ring-slate-300 hover:bg-slate-50 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-600'"
                x-text="s.label"></button>
        </template>
    </div>

    <!-- ===================== Filtres avancés ===================== -->
    <div x-show="$store.adminPanel.filtersOpen && $store.adminPanel.meta" x-cloak
        class="space-y-3 rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
        <div class="flex flex-wrap items-end gap-2">
            <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                Champ
                <select x-model="$store.adminPanel.filterDraft.key" @change="$store.adminPanel.onFilterKey()"
                    class="<?= $inputClass ?> !w-auto">
                    <option value="">—</option>
                    <template x-for="d in $store.adminPanel.meta?.filters || []" :key="d.key">
                        <option :value="d.key" x-text="d.label"></option>
                    </template>
                </select>
            </label>
            <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300"
                x-show="$store.adminPanel.filterDescriptor">
                Condition
                <select x-model="$store.adminPanel.filterDraft.op" class="<?= $inputClass ?> !w-auto">
                    <template x-for="op in $store.adminPanel.filterDescriptor?.operators || []" :key="op">
                        <option :value="op" x-text="$store.adminPanel.operatorLabels[op] || op"></option>
                    </template>
                </select>
            </label>
            <div class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300"
                x-show="$store.adminPanel.filterDescriptor && $store.adminPanel.filterDraft.op && $store.adminPanel.filterDraft.op !== 'null'">
                <span>Valeur</span>
                <div class="flex items-center gap-1">
                    <template x-if="$store.adminPanel.filterDescriptor?.type === 'boolean'">
                        <select x-model="$store.adminPanel.filterDraft.value" class="<?= $inputClass ?> !w-auto">
                            <option value="">—</option>
                            <option value="1">Oui</option>
                            <option value="0">Non</option>
                        </select>
                    </template>
                    <template x-if="$store.adminPanel.filterDescriptor?.type === 'select' && $store.adminPanel.filterDraft.op === 'eq' || $store.adminPanel.filterDescriptor?.type === 'select' && $store.adminPanel.filterDraft.op === 'ne'">
                        <select x-model="$store.adminPanel.filterDraft.value" class="<?= $inputClass ?> !w-auto">
                            <option value="">—</option>
                            <template x-for="o in $store.adminPanel.filterDescriptor.options" :key="o.value">
                                <option :value="o.value" x-text="o.label"></option>
                            </template>
                        </select>
                    </template>
                    <template x-if="!['boolean'].includes($store.adminPanel.filterDescriptor?.type) && !($store.adminPanel.filterDescriptor?.type === 'select' && ['eq', 'ne'].includes($store.adminPanel.filterDraft.op))">
                        <input
                            :type="['date', 'datetime'].includes($store.adminPanel.filterDescriptor?.type) ? 'date' : (['number', 'decimal'].includes($store.adminPanel.filterDescriptor?.type) && !['in', 'not_in'].includes($store.adminPanel.filterDraft.op) ? 'number' : 'text')"
                            x-model="$store.adminPanel.filterDraft.value" @keydown.enter.prevent="$store.adminPanel.addFilter()"
                            :placeholder="['in', 'not_in'].includes($store.adminPanel.filterDraft.op) ? 'a, b, c' : ''"
                            class="<?= $inputClass ?> !w-auto">
                    </template>
                    <template x-if="$store.adminPanel.filterDraft.op === 'between'">
                        <input
                            :type="['date', 'datetime'].includes($store.adminPanel.filterDescriptor?.type) ? 'date' : 'number'"
                            x-model="$store.adminPanel.filterDraft.value2" @keydown.enter.prevent="$store.adminPanel.addFilter()"
                            class="<?= $inputClass ?> !w-auto" aria-label="Borne haute">
                    </template>
                </div>
            </div>
            <button type="button" class="<?= $ghostBtn ?>" @click="$store.adminPanel.addFilter()"
                :disabled="!$store.adminPanel.filterDraft.key">
                <i class="fa-solid fa-plus text-[11px]"></i> Ajouter
            </button>
            <button type="button" class="<?= $ghostBtn ?> ml-auto" x-show="$store.adminPanel.activeFilterCount > 0"
                @click="$store.adminPanel.clearFilters()">Tout effacer</button>
        </div>
        <div class="flex flex-wrap gap-1.5" x-show="$store.adminPanel.filterList.length > 0">
            <template x-for="(f, i) in $store.adminPanel.filterList" :key="i">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-medium text-indigo-800 ring-1 ring-inset ring-indigo-200 dark:bg-indigo-500/10 dark:text-indigo-200 dark:ring-indigo-500/30">
                    <span x-text="$store.adminPanel.filterSummary(f)"></span>
                    <button type="button" class="cursor-pointer" aria-label="Retirer le filtre" @click="$store.adminPanel.removeFilter(i)">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </span>
            </template>
        </div>
    </div>

    <!-- ===================== Actions groupées ===================== -->
    <div x-show="$store.adminPanel.selected.length > 0" x-cloak
        class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-indigo-50 px-4 py-2 text-sm text-indigo-900 ring-1 ring-inset ring-indigo-200 dark:bg-indigo-500/10 dark:text-indigo-200 dark:ring-indigo-500/30">
        <span><span x-text="$store.adminPanel.selected.length"></span> ligne(s) sélectionnée(s)</span>
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex flex-wrap items-center gap-1.5"
                x-show="$store.adminPanel.can('bulkUpdate') && $store.adminPanel.query.trashed !== 'only' && $store.adminPanel.bulkFields.length > 0">
                <select x-model="$store.adminPanel.bulkField" @change="$store.adminPanel.onBulkField()"
                    aria-label="Champ à modifier" class="<?= $inputClass ?> !w-auto !py-1.5">
                    <option value="">Modifier un champ…</option>
                    <template x-for="f in $store.adminPanel.bulkFields" :key="f.name">
                        <option :value="f.name" x-text="f.label"></option>
                    </template>
                </select>
                <template x-if="$store.adminPanel.bulkFieldDef?.type === 'boolean'">
                    <select x-model="$store.adminPanel.bulkValue" class="<?= $inputClass ?> !w-auto !py-1.5">
                        <option value="1">Oui</option>
                        <option value="0">Non</option>
                    </select>
                </template>
                <template x-if="$store.adminPanel.bulkFieldDef?.type === 'select'">
                    <select x-model="$store.adminPanel.bulkValue" class="<?= $inputClass ?> !w-auto !py-1.5">
                        <option value="">—</option>
                        <template x-for="o in $store.adminPanel.bulkFieldDef.options" :key="o.value">
                            <option :value="o.value" x-text="o.label"></option>
                        </template>
                    </select>
                </template>
                <template x-if="$store.adminPanel.bulkFieldDef && !['boolean', 'select'].includes($store.adminPanel.bulkFieldDef.type)">
                    <input
                        :type="['number', 'decimal'].includes($store.adminPanel.bulkFieldDef.type) ? 'number' : (['date'].includes($store.adminPanel.bulkFieldDef.type) ? 'date' : 'text')"
                        x-model="$store.adminPanel.bulkValue" class="<?= $inputClass ?> !w-auto !py-1.5" aria-label="Nouvelle valeur">
                </template>
                <button type="button" class="<?= $ghostBtn ?>" x-show="$store.adminPanel.bulkFieldDef"
                    @click="$store.adminPanel.confirmBulkUpdate()">Appliquer</button>
            </div>
            <button type="button" x-show="$store.adminPanel.can('restore') && $store.adminPanel.query.trashed === 'only'"
                @click="$store.adminPanel.confirmBulk('restore')" class="<?= $ghostBtn ?>">
                <i class="fa-solid fa-rotate-left"></i> Restaurer
            </button>
            <button type="button"
                x-show="$store.adminPanel.can('merge') && $store.adminPanel.query.trashed !== 'only'"
                :disabled="$store.adminPanel.selected.length < 2"
                :title="$store.adminPanel.selected.length < 2 ? 'Sélectionnez au moins 2 lignes' : 'Fusionner la sélection'"
                @click="$store.adminPanel.openMerge()" class="<?= $ghostBtn ?>">
                <i class="fa-solid fa-code-merge"></i> Fusionner
            </button>

            <button type="button"
                x-show="$store.adminPanel.can('forceDelete') && $store.adminPanel.query.trashed === 'only'"
                @click="$store.adminPanel.confirmBulk('force_delete')"
                class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-red-600 px-3 py-2 text-sm font-semibold text-white hover:bg-red-700">
                <i class="fa-solid fa-trash"></i> Supprimer définitivement
            </button>
            <button type="button" x-show="$store.adminPanel.can('delete') && $store.adminPanel.query.trashed !== 'only'"
                @click="$store.adminPanel.confirmBulk('delete')"
                class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-red-600 px-3 py-2 text-sm font-semibold text-white hover:bg-red-700">
                <i class="fa-solid fa-trash"></i> Supprimer
            </button>
            <button type="button" @click="$store.adminPanel.selected = []" class="<?= $ghostBtn ?>">Annuler</button>
        </div>
    </div>

    <!-- ===================== Tableau ===================== -->
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900"
        x-show="$store.adminPanel.meta">
        <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-700">
            <thead class="bg-slate-50 text-left text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <tr>
                    <th class="w-10 px-3 py-2" x-show="$store.adminPanel.canBulk">
                        <input type="checkbox" :checked="$store.adminPanel.allSelected" @change="$store.adminPanel.toggleAll()"
                            aria-label="Tout sélectionner"
                            class="rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                    </th>
                    <template x-for="col in $store.adminPanel.visibleColumns" :key="col.key">
                        <th class="px-3 py-2">
                            <button type="button" @click="$store.adminPanel.sortBy(col.key)"
                                class="inline-flex cursor-pointer items-center gap-1.5 font-medium hover:text-slate-900 dark:hover:text-white">
                                <span x-text="col.label"></span>
                                <i class="fa-solid text-[10px]" :class="$store.adminPanel.sortIcon(col.key)"></i>
                            </button>
                        </th>
                    </template>
                    <th class="px-3 py-2 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <template x-for="row in $store.adminPanel.rows" :key="row[$store.adminPanel.pk]">
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50"
                        :class="row._trashed ? 'opacity-60' : ''">
                        <td class="px-3 py-2" x-show="$store.adminPanel.canBulk">
                            <input type="checkbox" :checked="$store.adminPanel.isSelected(row[$store.adminPanel.pk])"
                                @change="$store.adminPanel.toggleRow(row[$store.adminPanel.pk])"
                                class="rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                        </td>
                        <template x-for="(col, index) in $store.adminPanel.visibleColumns" :key="col.key">
                            <td class="max-w-xs px-3 py-2 text-slate-700 dark:text-slate-200">
                                <div class="flex items-center gap-2">
                                    <template x-if="$store.adminPanel.isToggleable(col) && !row._system && !row._trashed">
                                        <button type="button" @click="$store.adminPanel.toggleField(row, col)"
                                            :aria-pressed="(!!Number(row[col.key])).toString()" :title="'Basculer : ' + col.label"
                                            class="cursor-pointer rounded-full px-2.5 py-0.5 text-xs font-semibold transition"
                                            :class="Number(row[col.key]) ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-700 dark:text-slate-300'"
                                            x-text="$store.adminPanel.display(row, col)"></button>
                                    </template>
                                    <template x-if="$store.adminPanel.isAdjustable(col) && !row._system && !row._trashed">
                                        <div class="inline-flex items-center gap-1">
                                            <button type="button" aria-label="Diminuer" @click="$store.adminPanel.adjustField(row, col, 'down')"
                                                class="h-6 w-6 cursor-pointer rounded border border-slate-300 text-xs hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-700">−</button>
                                            <span class="min-w-[2rem] text-center tabular-nums" x-text="$store.adminPanel.display(row, col)"></span>
                                            <button type="button" aria-label="Augmenter" @click="$store.adminPanel.adjustField(row, col, 'up')"
                                                class="h-6 w-6 cursor-pointer rounded border border-slate-300 text-xs hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-700">+</button>
                                        </div>
                                    </template>
                                    <template x-if="!(($store.adminPanel.isToggleable(col) || $store.adminPanel.isAdjustable(col)) && !row._system && !row._trashed)">
                                        <span class="truncate" :title="$store.adminPanel.display(row, col)"
                                            x-text="$store.adminPanel.display(row, col)"></span>
                                    </template>
                                    <span x-show="index === 0 && row._trashed"
                                        class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">Corbeille</span>
                                    <span x-show="index === 0 && row._system"
                                        class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-medium text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">Système</span>
                                </div>
                            </td>
                        </template>
                        <td class="px-3 py-2">
                            <div class="flex justify-end gap-0.5">
                                <button type="button" title="Historique" aria-label="Historique"
                                    x-show="$store.adminPanel.can('history')"
                                    @click="$store.adminPanel.openHistory(row)"
                                    class="<?= $iconBtn ?> text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700">
                                    <i class="fa-solid fa-clock-rotate-left"></i>
                                </button>
                                <button type="button" title="Dupliquer" aria-label="Dupliquer"
                                    x-show="$store.adminPanel.can('duplicate') && $store.adminPanel.can('create') && !row._trashed"
                                    @click="$store.adminPanel.confirmDuplicate(row)"
                                    class="<?= $iconBtn ?> text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700">
                                    <i class="fa-solid fa-clone"></i>
                                </button>
                                <button type="button" title="Modifier" aria-label="Modifier"
                                    x-show="$store.adminPanel.can('update') && !row._trashed && !row._system"
                                    @click="$store.adminPanel.openEdit(row)"
                                    class="<?= $iconBtn ?> text-indigo-600 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-500/10">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <button type="button" title="Restaurer" aria-label="Restaurer"
                                    x-show="$store.adminPanel.can('restore') && row._trashed"
                                    @click="$store.adminPanel.confirmRestore(row)"
                                    class="<?= $iconBtn ?> text-emerald-600 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-500/10">
                                    <i class="fa-solid fa-rotate-left"></i>
                                </button>
                                <button type="button" title="Supprimer" aria-label="Supprimer"
                                    x-show="$store.adminPanel.can('delete') && !row._trashed && !row._system"
                                    @click="$store.adminPanel.confirmDelete(row)"
                                    class="<?= $iconBtn ?> text-red-600 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-500/10">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                                <button type="button" title="Supprimer définitivement" aria-label="Supprimer définitivement"
                                    x-show="$store.adminPanel.can('forceDelete') && row._trashed && !row._system"
                                    @click="$store.adminPanel.confirmForceDelete(row)"
                                    class="<?= $iconBtn ?> text-red-600 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-500/10">
                                    <i class="fa-solid fa-trash-can-arrow-up"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                </template>
                <tr x-show="!$store.adminPanel.loading && $store.adminPanel.rows.length === 0">
                    <td :colspan="$store.adminPanel.visibleColumns.length + 2"
                        class="px-3 py-10 text-center text-sm text-slate-500 dark:text-slate-400">
                        Aucun enregistrement.
                    </td>
                </tr>
                <tr x-show="$store.adminPanel.loading && $store.adminPanel.rows.length === 0">
                    <td :colspan="$store.adminPanel.visibleColumns.length + 2"
                        class="px-3 py-10 text-center text-sm text-slate-500">
                        <i class="fa-solid fa-circle-notch fa-spin mr-2"></i>Chargement…
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- ===================== Pagination ===================== -->
    <div x-show="$store.adminPanel.pagination.total > 0"
        class="flex flex-wrap items-center justify-between gap-3 text-xs text-slate-500 dark:text-slate-400">
        <div>
            <span x-text="$store.adminPanel.pagination.from"></span>–<span x-text="$store.adminPanel.pagination.to"></span>
            sur <span x-text="$store.adminPanel.pagination.total"></span>
        </div>
        <div class="flex items-center gap-1">
            <button type="button" @click="$store.adminPanel.goTo(1)" :disabled="$store.adminPanel.pagination.current_page <= 1"
                aria-label="Première page"
                class="rounded border border-slate-300 px-2 py-1 disabled:opacity-40 dark:border-slate-600 dark:text-slate-200"><i
                    class="fa-solid fa-angles-left"></i></button>
            <button type="button" @click="$store.adminPanel.goTo($store.adminPanel.pagination.current_page - 1)"
                :disabled="$store.adminPanel.pagination.current_page <= 1" aria-label="Page précédente"
                class="rounded border border-slate-300 px-2 py-1 disabled:opacity-40 dark:border-slate-600 dark:text-slate-200"><i
                    class="fa-solid fa-angle-left"></i></button>
            <span class="px-2">Page <span x-text="$store.adminPanel.pagination.current_page"></span> / <span
                    x-text="$store.adminPanel.pagination.last_page"></span></span>
            <button type="button" @click="$store.adminPanel.goTo($store.adminPanel.pagination.current_page + 1)"
                :disabled="$store.adminPanel.pagination.current_page >= $store.adminPanel.pagination.last_page"
                aria-label="Page suivante"
                class="rounded border border-slate-300 px-2 py-1 disabled:opacity-40 dark:border-slate-600 dark:text-slate-200"><i
                    class="fa-solid fa-angle-right"></i></button>
            <button type="button" @click="$store.adminPanel.goTo($store.adminPanel.pagination.last_page)"
                :disabled="$store.adminPanel.pagination.current_page >= $store.adminPanel.pagination.last_page"
                aria-label="Dernière page"
                class="rounded border border-slate-300 px-2 py-1 disabled:opacity-40 dark:border-slate-600 dark:text-slate-200"><i
                    class="fa-solid fa-angles-right"></i></button>
            <select x-model.number="$store.adminPanel.query.per_page" @change="$store.adminPanel.applyFilters()"
                aria-label="Éléments par page"
                class="ml-2 rounded border border-slate-300 bg-white px-2 py-1 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                <option value="10">10 / page</option>
                <option value="15">15 / page</option>
                <option value="25">25 / page</option>
                <option value="50">50 / page</option>
                <option value="100">100 / page</option>
            </select>
        </div>
    </div>

    <!-- ===================== Notification ===================== -->
    <div x-show="$store.adminPanel.toast" x-cloak x-transition.opacity role="status"
        class="fixed bottom-4 right-4 z-[10000] max-w-sm rounded-xl px-4 py-3 text-sm font-medium text-white shadow-lg"
        :class="$store.adminPanel.toast?.type === 'error' ? 'bg-red-600' : 'bg-emerald-600'"
        x-text="$store.adminPanel.toast?.message"></div>

    <!-- ===================== Modal formulaire ===================== -->
    <x-modal id="admin-form" title="Enregistrement" open="formOpen" store="$store.adminPanel" size="md">
        <form class="space-y-4" @submit.prevent="$store.adminPanel.submit()" novalidate>
            <p class="text-sm font-medium text-slate-700 dark:text-slate-200"
                x-text="($store.adminPanel.editingId === null ? 'Nouveau — ' : 'Modifier — ') + ($store.adminPanel.meta?.singular || '')">
            </p>

            <p x-show="$store.adminPanel.formMessage" x-cloak role="alert"
                class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-inset ring-red-200 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/30"
                x-text="$store.adminPanel.formMessage"></p>

            <div x-show="$store.adminPanel.conflict" x-cloak role="alert"
                class="space-y-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 ring-1 ring-inset ring-amber-200 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/30">
                <p>Quelqu'un d'autre a modifié cet enregistrement pendant que vous l'éditiez.</p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" x-show="$store.adminPanel.conflict?.current" @click="$store.adminPanel.overwriteConflict()"
                        class="<?= $ghostBtn ?>">Écraser avec mes valeurs</button>
                    <button type="button" @click="$store.adminPanel.reloadConflict()" class="<?= $ghostBtn ?>">
                        <span x-text="$store.adminPanel.conflict?.current ? 'Recharger la version actuelle' : 'Fermer (ligne supprimée)'"></span>
                    </button>
                </div>
            </div>

            <template x-for="f in $store.adminPanel.visibleFields" :key="f.name">
                <div class="flex flex-col gap-1">
                    <label :for="'admin-field-' + f.name"
                        class="text-xs font-medium text-slate-600 dark:text-slate-300">
                        <span x-text="f.label"></span><span x-show="f.required" class="text-red-500"> *</span>
                    </label>

                    <template x-if="f.type === 'textarea'">
                        <textarea rows="4" :id="'admin-field-' + f.name" :maxlength="f.max_length || null"
                            :placeholder="f.placeholder || ''" x-model="$store.adminPanel.form[f.name]"
                            class="<?= $inputClass ?>"></textarea>
                    </template>

                    <template x-if="f.type === 'json'">
                        <textarea rows="5" spellcheck="false" :id="'admin-field-' + f.name"
                            :placeholder="f.placeholder || '{}'" x-model="$store.adminPanel.form[f.name]"
                            class="<?= $inputClass ?> font-mono text-xs"></textarea>
                    </template>

                    <template x-if="f.type === 'select'">
                        <select :id="'admin-field-' + f.name" x-model="$store.adminPanel.form[f.name]"
                            class="<?= $inputClass ?>">
                            <option value="">—</option>
                            <template x-for="o in f.options" :key="o.value">
                                <option :value="o.value" x-text="o.label"></option>
                            </template>
                        </select>
                    </template>

                    <template x-if="f.type === 'relation' && $store.adminPanel.relState[f.name]">
                        <div class="space-y-1.5">
                            <input type="search" placeholder="Rechercher…" aria-label="Rechercher une valeur"
                                x-model="$store.adminPanel.relState[f.name].term"
                                @input.debounce.300ms="$store.adminPanel.searchRelation(f)" class="<?= $inputClass ?>">
                            <select :id="'admin-field-' + f.name" x-model="$store.adminPanel.form[f.name]" class="<?= $inputClass ?>">
                                <option value="">—</option>
                                <template x-for="o in $store.adminPanel.relState[f.name].options" :key="o.value">
                                    <option :value="o.value" x-text="o.label"
                                        :selected="String($store.adminPanel.form[f.name]) === o.value"></option>
                                </template>
                            </select>
                        </div>
                    </template>

                    <template x-if="f.type === 'boolean'">
                        <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                            <input type="checkbox" :id="'admin-field-' + f.name"
                                x-model="$store.adminPanel.form[f.name]"
                                class="h-4 w-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                            <span x-text="$store.adminPanel.form[f.name] ? 'Oui' : 'Non'"></span>
                        </label>
                    </template>

                    <template x-if="['text', 'email', 'password', 'number', 'decimal', 'date', 'datetime'].includes(f.type)">
                        <input :id="'admin-field-' + f.name"
                            :type="{ text: 'text', email: 'email', password: 'password', number: 'number', decimal: 'number', date: 'date', datetime: 'datetime-local' }[f.type]"
                            :step="f.type === 'decimal' ? 'any' : (f.type === 'number' ? '1' : null)"
                            :min="['number', 'decimal'].includes(f.type) ? f.min : null"
                            :max="['number', 'decimal'].includes(f.type) ? f.max : null"
                            :maxlength="['text', 'email', 'password'].includes(f.type) ? f.max_length : null"
                            :placeholder="f.placeholder || ''"
                            :autocomplete="f.type === 'password' ? 'new-password' : 'off'"
                            x-model="$store.adminPanel.form[f.name]" class="<?= $inputClass ?>">
                    </template>

                    <p x-show="f.hint" class="text-xs text-slate-500 dark:text-slate-400" x-text="f.hint"></p>
                    <p x-show="$store.adminPanel.formErrors[f.name]" x-cloak role="alert"
                        class="text-xs font-medium text-red-600 dark:text-red-300"
                        x-text="$store.adminPanel.formErrors[f.name]"></p>
                </div>
            </template>

            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                <button type="button" @click="$store.adminPanel.formOpen = false" class="<?= $ghostBtn ?>">Annuler</button>
                <button type="submit" :disabled="$store.adminPanel.saving"
                    class="inline-flex items-center gap-2 rounded-lg bg-violet-600 px-4 py-2 text-sm font-medium text-white hover:bg-violet-700 disabled:opacity-50">
                    <i class="fa-solid fa-circle-notch fa-spin" x-show="$store.adminPanel.saving"></i>
                    Enregistrer
                </button>
            </div>
        </form>
    </x-modal>

    <!-- ===================== Modal statistiques ===================== -->
    <x-modal id="admin-stats" title="Statistiques" open="statsOpen" store="$store.adminPanel" size="xxl">
        <x-container :reduiceable="false" :scrollable="false" class="mx-auto w-full" size="xxl"
            :padded="false">
            <x-slot:actions>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex gap-1" role="tablist" aria-label="Sections">
                        <template x-for="t in [
                        { id: 'overview', label: 'Vue d\'ensemble', show: true },
                        { id: 'timeline', label: 'Évolution', show: !!$store.adminPanel.meta?.stats?.timestamps },
                        { id: 'quality', label: 'Qualité des données', show: true },
                    ].filter((t) => t.show)" :key="t.id">
                            <button type="button" role="tab" @click="$store.adminPanel.setStatsTab(t.id)"
                                :aria-selected="($store.adminPanel.statsTab === t.id).toString()"
                                class="cursor-pointer rounded-lg px-3 py-1.5 text-sm font-medium transition"
                                :class="$store.adminPanel.statsTab === t.id ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'"
                                x-text="t.label"></button>
                        </template>
                    </div>
                    <div class="flex items-center gap-2">
                        <select x-show="$store.adminPanel.statsCanTrashed" x-model="$store.adminPanel.statsOpts.trashed"
                            @change="$store.adminPanel.loadStats()" aria-label="Portée" class="<?= $inputClass ?> !w-auto">
                            <option value="">Actifs</option>
                            <option value="with">Actifs + corbeille</option>
                            <option value="only">Corbeille seule</option>
                        </select>
                        <button type="button" class="<?= $ghostBtn ?>" :disabled="!$store.adminPanel.stats"
                            @click="$store.adminPanel.exportStats()" title="Exporter ces statistiques en CSV">
                            <i class="fa-solid fa-file-csv"></i> CSV
                        </button>
                    </div>
                </div>
            </x-slot:actions>
        </x-container>

        <x-container :reduiceable="false" :scrollable="true" class="mx-auto w-full" maxHeight="70vh" size="xxl"
            :padded="false">
            <p x-show="$store.adminPanel.statsLoading" class="py-8 text-center text-sm text-slate-500">
                <i class="fa-solid fa-circle-notch fa-spin mr-2"></i>Chargement…
            </p>

            <div x-show="$store.adminPanel.stats && !$store.adminPanel.statsLoading" class="space-y-6">

                <!-- ============ Vue d'ensemble ============ -->
                <div x-show="$store.adminPanel.statsTab === 'overview'" class="space-y-6">
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        <template x-for="card in $store.adminPanel.overviewCards" :key="card.label">
                            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                <div class="text-xs text-slate-500 dark:text-slate-400" x-text="card.label"></div>
                                <div class="mt-1 text-xl font-semibold"
                                    :class="card.trend > 0 ? 'text-emerald-600 dark:text-emerald-400' : (card.trend < 0 ? 'text-red-600 dark:text-red-400' : 'text-slate-900 dark:text-white')"
                                    x-text="card.value"></div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400" x-show="card.hint" x-text="card.hint"></div>
                            </div>
                        </template>
                    </div>

                    <div class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300" x-show="$store.adminPanel.stats?.growth">
                        <label for="admin-growth">Comparer aux</label>
                        <select id="admin-growth" x-model.number="$store.adminPanel.statsOpts.growth_days"
                            @change="$store.adminPanel.loadStats()" class="<?= $inputClass ?> !w-auto !py-1">
                            <option value="7">7 derniers jours</option>
                            <option value="30">30 derniers jours</option>
                            <option value="90">90 derniers jours</option>
                        </select>
                        <span>et à la période précédente de même durée.</span>
                    </div>

                    <div x-show="($store.adminPanel.stats?.numeric || []).length > 0" class="space-y-2">
                        <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Chiffres clés</h4>
                        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
                            <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-700">
                                <thead class="bg-slate-50 text-left text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                    <tr>
                                        <th class="px-3 py-2">Champ</th>
                                        <th class="px-3 py-2 text-right">Renseignés</th>
                                        <th class="px-3 py-2 text-right">Min</th>
                                        <th class="px-3 py-2 text-right">Max</th>
                                        <th class="px-3 py-2 text-right">Moyenne</th>
                                        <th class="px-3 py-2 text-right">Somme</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-slate-700 dark:divide-slate-800 dark:text-slate-200">
                                    <template x-for="n in $store.adminPanel.stats?.numeric || []" :key="n.field">
                                        <tr>
                                            <td class="px-3 py-2 font-medium" x-text="n.label"></td>
                                            <td class="px-3 py-2 text-right tabular-nums" x-text="$store.adminPanel.fmtNumber(n.count)"></td>
                                            <td class="px-3 py-2 text-right tabular-nums" x-text="$store.adminPanel.fmtNumber(n.min)"></td>
                                            <td class="px-3 py-2 text-right tabular-nums" x-text="$store.adminPanel.fmtNumber(n.max)"></td>
                                            <td class="px-3 py-2 text-right tabular-nums" x-text="$store.adminPanel.fmtNumber(n.avg)"></td>
                                            <td class="px-3 py-2 text-right tabular-nums" x-text="$store.adminPanel.fmtNumber(n.sum)"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div x-show="$store.adminPanel.stats?.distribution" class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Répartition</h4>
                            <div class="flex items-center gap-2">
                                <select x-model="$store.adminPanel.statsOpts.by" @change="$store.adminPanel.loadStats()"
                                    aria-label="Champ de répartition" class="<?= $inputClass ?> !w-auto">
                                    <template x-for="f in $store.adminPanel.groupableFields" :key="f.name">
                                        <option :value="f.name" x-text="f.label" :selected="f.name === $store.adminPanel.statsOpts.by"></option>
                                    </template>
                                </select>
                                <select x-model.number="$store.adminPanel.statsOpts.limit" @change="$store.adminPanel.loadStats()"
                                    aria-label="Nombre de valeurs" class="<?= $inputClass ?> !w-auto">
                                    <option value="5">Top 5</option>
                                    <option value="10">Top 10</option>
                                    <option value="20">Top 20</option>
                                    <option value="50">Top 50</option>
                                </select>
                            </div>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Cliquez sur une ligne pour afficher ces enregistrements dans la liste.</p>
                        <template x-for="row in $store.adminPanel.stats?.distribution?.rows || []" :key="String(row.value)">
                            <button type="button" @click="$store.adminPanel.drill($store.adminPanel.stats.distribution.field, row.value)"
                                title="Afficher ces lignes"
                                class="block w-full cursor-pointer space-y-1 rounded-lg px-2 py-1 text-left hover:bg-slate-50 dark:hover:bg-slate-800">
                                <div class="flex justify-between text-xs text-slate-600 dark:text-slate-300">
                                    <span x-text="$store.adminPanel.distributionLabel(row)"></span>
                                    <span><span x-text="$store.adminPanel.fmtNumber(row.total)"></span> · <span x-text="row.percent"></span> %</span>
                                </div>
                                <div class="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                    <div class="h-full rounded-full bg-indigo-500" :style="`width:${row.percent}%`"></div>
                                </div>
                            </button>
                        </template>
                        <p class="py-3 text-center text-sm text-slate-500" x-show="($store.adminPanel.stats?.distribution?.rows || []).length === 0">Aucune donnée.</p>
                    </div>
                </div>

                <!-- ============ Évolution ============ -->
                <div x-show="$store.adminPanel.statsTab === 'timeline'" class="space-y-4">
                    <div class="flex flex-wrap items-end gap-2">
                        <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                            Regroupement
                            <select x-model="$store.adminPanel.statsOpts.period" @change="$store.adminPanel.onStatsPeriod()"
                                class="<?= $inputClass ?> !w-auto">
                                <option value="day">Par jour</option>
                                <option value="week">Par semaine</option>
                                <option value="month">Par mois</option>
                                <option value="year">Par année</option>
                            </select>
                        </label>
                        <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300"
                            x-show="$store.adminPanel.numericFields.length > 0">
                            Mesure
                            <select x-model="$store.adminPanel.statsOpts.metric" @change="$store.adminPanel.loadStats()"
                                class="<?= $inputClass ?> !w-auto">
                                <option value="">Nombre de lignes créées</option>
                                <template x-for="f in $store.adminPanel.numericFields" :key="f.name">
                                    <option :value="f.name" x-text="'Somme de ' + f.label"></option>
                                </template>
                            </select>
                        </label>
                        <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                            Du
                            <input type="date" x-model="$store.adminPanel.statsOpts.from" @change="$store.adminPanel.loadStats()"
                                :placeholder="$store.adminPanel.stats?.timeline?.from" class="<?= $inputClass ?> !w-auto">
                        </label>
                        <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                            Au
                            <input type="date" x-model="$store.adminPanel.statsOpts.to" @change="$store.adminPanel.loadStats()"
                                class="<?= $inputClass ?> !w-auto">
                        </label>
                        <button type="button" class="<?= $ghostBtn ?>"
                            x-show="$store.adminPanel.statsOpts.from || $store.adminPanel.statsOpts.to"
                            @click="$store.adminPanel.onStatsPeriod()">Plage par défaut</button>
                    </div>

                    <div x-show="$store.adminPanel.stats?.timeline" class="space-y-3">
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            <span x-text="$store.adminPanel.timelineMetricLabel"></span> —
                            du <span x-text="$store.adminPanel.stats?.timeline?.from"></span>
                            au <span x-text="$store.adminPanel.stats?.timeline?.to"></span>
                        </p>
                        <div class="grid grid-cols-3 gap-3">
                            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                <div class="text-xs text-slate-500 dark:text-slate-400">Total</div>
                                <div class="mt-1 text-xl font-semibold text-slate-900 dark:text-white"
                                    x-text="$store.adminPanel.fmtNumber($store.adminPanel.stats?.timeline?.summary?.total)"></div>
                            </div>
                            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                <div class="text-xs text-slate-500 dark:text-slate-400">Moyenne par période</div>
                                <div class="mt-1 text-xl font-semibold text-slate-900 dark:text-white"
                                    x-text="$store.adminPanel.fmtNumber($store.adminPanel.stats?.timeline?.summary?.average)"></div>
                            </div>
                            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                <div class="text-xs text-slate-500 dark:text-slate-400">Pic</div>
                                <div class="mt-1 text-xl font-semibold text-slate-900 dark:text-white"
                                    x-text="$store.adminPanel.fmtNumber($store.adminPanel.stats?.timeline?.summary?.peak?.value)"></div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400"
                                    x-text="$store.adminPanel.stats?.timeline?.summary?.peak?.period"></div>
                            </div>
                        </div>
                        <div class="flex h-40 items-end gap-0.5 rounded-xl border border-slate-200 p-2 dark:border-slate-700"
                            role="img" :aria-label="$store.adminPanel.timelineMetricLabel">
                            <template x-for="point in $store.adminPanel.timelineRows" :key="point.period">
                                <div class="flex h-full min-w-0 flex-1 items-end"
                                    :title="point.period + ' : ' + $store.adminPanel.fmtNumber(point.value)">
                                    <div class="w-full rounded-t bg-violet-500"
                                        :style="`height:${$store.adminPanel.barHeight(point.value)}%`"></div>
                                </div>
                            </template>
                        </div>
                        <div class="flex justify-between text-[11px] text-slate-500 dark:text-slate-400" x-show="$store.adminPanel.timelineRows.length > 0">
                            <span x-text="$store.adminPanel.timelineRows[0]?.period"></span>
                            <span x-text="'max ' + $store.adminPanel.fmtNumber($store.adminPanel.timelineMax)"></span>
                            <span x-text="$store.adminPanel.timelineRows[$store.adminPanel.timelineRows.length - 1]?.period"></span>
                        </div>
                    </div>
                </div>

                <!-- ============ Qualité des données ============ -->
                <div x-show="$store.adminPanel.statsTab === 'quality'" class="space-y-6">
                    <div x-show="$store.adminPanel.stats?.quality" class="space-y-2">
                        <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Taux de remplissage</h4>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Part des lignes dont le champ n'est pas vide (NULL), sur
                            <span x-text="$store.adminPanel.fmtNumber($store.adminPanel.stats?.quality?.total)"></span> ligne(s).
                        </p>
                        <template x-for="q in $store.adminPanel.stats?.quality?.rows || []" :key="q.field">
                            <div class="space-y-1">
                                <div class="flex justify-between text-xs text-slate-600 dark:text-slate-300">
                                    <span x-text="q.label"></span>
                                    <span><span x-text="$store.adminPanel.fmtNumber(q.empty)"></span> vide(s) · <span x-text="q.percent"></span> %</span>
                                </div>
                                <div class="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                    <div class="h-full rounded-full" :class="$store.adminPanel.qualityTone(q.percent)" :style="`width:${q.percent}%`"></div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Valeurs en double</h4>
                            <select x-model="$store.adminPanel.statsOpts.duplicates" @change="$store.adminPanel.loadStats()"
                                aria-label="Champ à analyser" class="<?= $inputClass ?> !w-auto">
                                <option value="">Choisir un champ…</option>
                                <template x-for="f in $store.adminPanel.duplicableFields" :key="f.name">
                                    <option :value="f.name" x-text="f.label"></option>
                                </template>
                            </select>
                        </div>
                        <template x-if="$store.adminPanel.stats?.duplicates">
                            <div class="space-y-1">
                                <p class="py-3 text-center text-sm text-emerald-600 dark:text-emerald-400"
                                    x-show="$store.adminPanel.stats.duplicates.rows.length === 0">Aucun doublon.</p>
                                <template x-for="d in $store.adminPanel.stats.duplicates.rows" :key="String(d.value)">
                                    <button type="button" @click="$store.adminPanel.drill($store.adminPanel.stats.duplicates.field, d.value)"
                                        title="Afficher ces lignes"
                                        class="flex w-full cursor-pointer items-center justify-between gap-3 rounded-lg px-2 py-1.5 text-left text-sm hover:bg-slate-50 dark:hover:bg-slate-800">
                                        <span class="truncate text-slate-700 dark:text-slate-200" x-text="String(d.value)"></span>
                                        <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-500/10 dark:text-amber-300"
                                            x-text="d.total + ' fois'"></span>
                                    </button>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </x-container>
    </x-modal>

    <!-- ===================== Modal export ===================== -->
    <x-modal id="admin-export" title="Exporter" open="exportOpen" store="$store.adminPanel" size="sm">
        <div class="space-y-4">
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Exporte les lignes correspondant à la recherche, aux filtres et au tri actuels, avec les colonnes affichées
                (maximum <span x-text="$store.adminPanel.meta?.export?.limit"></span> lignes).
            </p>
            <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                Format
                <select x-model="$store.adminPanel.exportOpts.format" class="<?= $inputClass ?>">
                    <template x-for="f in $store.adminPanel.meta?.export?.formats || []" :key="f">
                        <option :value="f" x-text="f.toUpperCase()"></option>
                    </template>
                </select>
            </label>
            <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-700 dark:text-slate-200"
                x-show="$store.adminPanel.exportOpts.format === 'csv'">
                <input type="checkbox" x-model="$store.adminPanel.exportOpts.excel"
                    class="h-4 w-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                Compatible Excel (séparateur « ; », UTF-8 avec BOM)
            </label>
            <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                <input type="checkbox" x-model="$store.adminPanel.exportOpts.labels"
                    class="h-4 w-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                Libellés lisibles (Oui / Non, valeurs des listes)
            </label>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                <button type="button" @click="$store.adminPanel.exportOpen = false" class="<?= $ghostBtn ?>">Annuler</button>
                <button type="button" @click="$store.adminPanel.runExport()" :disabled="$store.adminPanel.exportBusy"
                    class="inline-flex items-center gap-2 rounded-lg bg-violet-600 px-4 py-2 text-sm font-medium text-white hover:bg-violet-700 disabled:opacity-50">
                    <i class="fa-solid fa-circle-notch fa-spin" x-show="$store.adminPanel.exportBusy"></i>
                    Télécharger
                </button>
            </div>
        </div>
    </x-modal>

    <!-- ===================== Modal import ===================== -->
    <x-modal id="admin-import" title="Importer un fichier CSV" open="importOpen" store="$store.adminPanel" size="lg">
        <div class="space-y-4">
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Maximum <span x-text="$store.adminPanel.meta?.import?.limit"></span> lignes, 5 Mo. Les colonnes sont reconnues par
                nom de champ ou par libellé. Lancez d'abord une simulation.
            </p>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="<?= $ghostBtn ?>" @click="$store.adminPanel.downloadTemplate()">
                    <i class="fa-solid fa-download"></i> Modèle CSV
                </button>
                <input type="file" accept=".csv,text/csv,text/plain" @change="$store.adminPanel.pickImportFile($event)"
                    aria-label="Fichier CSV"
                    class="block text-sm text-slate-600 file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium dark:text-slate-300 dark:file:bg-slate-700 dark:file:text-slate-200">
            </div>
            <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                <input type="checkbox" x-model="$store.adminPanel.importState.atomic"
                    class="h-4 w-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                Tout ou rien (annuler l'import si une ligne est en erreur)
            </label>

            <p x-show="$store.adminPanel.importState.message" x-cloak role="status"
                class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-800 ring-1 ring-inset ring-slate-200 dark:bg-slate-800 dark:text-slate-100 dark:ring-slate-700"
                x-text="$store.adminPanel.importState.message"></p>

            <div x-show="$store.adminPanel.importState.report" x-cloak class="space-y-3">
                <div class="grid grid-cols-4 gap-2 text-center">
                    <template x-for="c in [
                        { l: 'Lues', v: $store.adminPanel.importState.report?.total },
                        { l: 'Valides', v: $store.adminPanel.importState.report?.valid },
                        { l: 'Insérées', v: $store.adminPanel.importState.report?.inserted },
                        { l: 'En erreur', v: $store.adminPanel.importState.report?.failed },
                    ]" :key="c.l">
                        <div class="rounded-xl border border-slate-200 p-2 dark:border-slate-700">
                            <div class="text-xs text-slate-500 dark:text-slate-400" x-text="c.l"></div>
                            <div class="text-lg font-semibold text-slate-900 dark:text-white" x-text="c.v ?? 0"></div>
                        </div>
                    </template>
                </div>
                <p class="text-xs text-amber-700 dark:text-amber-300"
                    x-show="($store.adminPanel.importState.report?.ignored_columns || []).length > 0">
                    Colonnes ignorées : <span x-text="($store.adminPanel.importState.report?.ignored_columns || []).join(', ')"></span>
                </p>
                <ul class="max-h-48 space-y-1 overflow-y-auto text-xs text-red-700 dark:text-red-300"
                    x-show="($store.adminPanel.importState.report?.errors || []).length > 0">
                    <template x-for="e in $store.adminPanel.importState.report?.errors || []" :key="e.line">
                        <li>
                            <span class="font-semibold">Ligne <span x-text="e.line"></span> :</span>
                            <span x-text="Object.entries(e.errors).map(([k, m]) => (k === '_row' ? '' : k + ' — ') + m).join(' ; ')"></span>
                        </li>
                    </template>
                </ul>
                <p class="text-xs text-slate-500" x-show="$store.adminPanel.importState.report?.errors_truncated">
                    Liste d'erreurs tronquée.
                </p>
            </div>

            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                <button type="button" @click="$store.adminPanel.importOpen = false" class="<?= $ghostBtn ?>">Fermer</button>
                <button type="button" @click="$store.adminPanel.runImport(true)"
                    :disabled="$store.adminPanel.importBusy || !$store.adminPanel.importState.content" class="<?= $ghostBtn ?>">
                    <i class="fa-solid fa-magnifying-glass"></i> Simuler
                </button>
                <button type="button" @click="$store.adminPanel.runImport(false)"
                    :disabled="$store.adminPanel.importBusy || !$store.adminPanel.importState.content"
                    class="inline-flex items-center gap-2 rounded-lg bg-violet-600 px-4 py-2 text-sm font-medium text-white hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-50">
                    <i class="fa-solid fa-circle-notch fa-spin" x-show="$store.adminPanel.importBusy"></i>
                    Importer
                </button>
            </div>
        </div>
    </x-modal>

    <!-- ===================== Modal historique ===================== -->
    <x-modal id="admin-history" title="Historique" open="historyOpen" store="$store.adminPanel" size="lg">
        <div class="space-y-4">
            <p class="text-sm font-medium text-slate-700 dark:text-slate-200" x-text="'« ' + $store.adminPanel.historyTitle + ' »'"></p>
            <p x-show="$store.adminPanel.historyLoading" class="py-6 text-center text-sm text-slate-500">
                <i class="fa-solid fa-circle-notch fa-spin mr-2"></i>Chargement…
            </p>
            <p x-show="!$store.adminPanel.historyLoading && $store.adminPanel.historyRows.length === 0"
                class="py-6 text-center text-sm text-slate-500 dark:text-slate-400">Aucune entrée.</p>
            <ol class="space-y-3" x-show="$store.adminPanel.historyRows.length > 0">
                <template x-for="entry in $store.adminPanel.historyRows" :key="entry.id">
                    <li class="rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold text-slate-800 dark:text-slate-100" x-text="$store.adminPanel.historyAction(entry.action)"></span>
                            <div class="flex items-center gap-2">
                                <span class="text-xs text-slate-500 dark:text-slate-400"
                                    x-text="$store.adminPanel.fmtDate(entry.created_at, true)"></span>
                                <button type="button" x-show="$store.adminPanel.canRevert(entry)"
                                    @click="$store.adminPanel.revertEntry(entry)"
                                    title="Annuler cette opération"
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-amber-300 px-2 py-1 text-xs font-medium text-amber-800 hover:bg-amber-50 dark:border-amber-500/40 dark:text-amber-300 dark:hover:bg-amber-500/10">
                                    <i class="fa-solid fa-rotate-left"></i> Annuler
                                </button>
                            </div>
                        </div>

                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            <span x-text="entry.actor_label || (entry.actor_id ? 'Utilisateur #' + entry.actor_id : 'Système')"></span>
                            <span x-show="entry.ip" x-text="' · ' + entry.ip"></span>
                        </p>
                        <ul class="mt-2 space-y-0.5 text-xs text-slate-700 dark:text-slate-300">
                            <template x-for="(line, i) in $store.adminPanel.historyLines(entry)" :key="i">
                                <li x-text="line"></li>
                            </template>
                        </ul>
                    </li>
                </template>
            </ol>
            <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400"
                x-show="$store.adminPanel.historyMeta.last_page > 1">
                <button type="button" class="<?= $ghostBtn ?>"
                    :disabled="$store.adminPanel.historyMeta.current_page <= 1"
                    @click="$store.adminPanel.loadHistory($store.adminPanel.historyMeta.current_page - 1)">Plus récent</button>
                <span>Page <span x-text="$store.adminPanel.historyMeta.current_page"></span> / <span x-text="$store.adminPanel.historyMeta.last_page"></span></span>
                <button type="button" class="<?= $ghostBtn ?>"
                    :disabled="$store.adminPanel.historyMeta.current_page >= $store.adminPanel.historyMeta.last_page"
                    @click="$store.adminPanel.loadHistory($store.adminPanel.historyMeta.current_page + 1)">Plus ancien</button>
            </div>
        </div>
    </x-modal>

    <!-- ===================== Modal purge ===================== -->
    <x-modal id="admin-purge" title="Purger" open="purgeOpen" store="$store.adminPanel" size="md">
        <div class="space-y-4">
            <x-alert variant="warning" :dismissible="false">
                La purge <b>supprime définitivement</b> des lignes, par lots, sans pouvoir être annulée. <br> Commencez par une simulation.

            </x-alert>
            <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                Action
                <select x-model="$store.adminPanel.purge.action" class="<?= $inputClass ?>">
                    <option value="trashed" x-show="$store.adminPanel.meta?.soft_deletes">Vider la corbeille</option>
                    <option value="older_than">Supprimer les lignes plus anciennes que N jours</option>
                    <option value="keep_latest">Ne conserver que les N dernières lignes</option>
                </select>
            </label>

            <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300"
                x-show="['trashed', 'older_than'].includes($store.adminPanel.purge.action)">
                <span
                    x-text="$store.adminPanel.purge.action === 'trashed' ? 'Dans la corbeille depuis plus de (jours, 0 = toute la corbeille)' : 'Plus anciennes que (jours)'"></span>
                <input type="number" min="0" step="1" x-model.number="$store.adminPanel.purge.days"
                    class="<?= $inputClass ?>">
            </label>

            <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300"
                x-show="$store.adminPanel.purge.action === 'keep_latest'">
                Nombre de lignes à conserver
                <input type="number" min="1" step="1" x-model.number="$store.adminPanel.purge.keep"
                    class="<?= $inputClass ?>">
            </label>

            <p x-show="$store.adminPanel.purgeResult" x-cloak role="status"
                class="alert alert-warning rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-800 ring-1 ring-inset ring-slate-200 dark:bg-slate-800 dark:text-slate-100 dark:ring-slate-700"
                x-text="$store.adminPanel.purgeResult"></p>

            <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                <span>Pour une purge réelle, saisissez « <strong x-text="$store.adminPanel.current"></strong> »</span>
                <input type="text" autocomplete="off" x-model="$store.adminPanel.purge.confirm"
                    class="<?= $inputClass ?>">
            </label>

            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                <button type="button" @click="$store.adminPanel.purgeOpen = false" class="<?= $ghostBtn ?>">Fermer</button>
                <button type="button" @click="$store.adminPanel.runPurge(true)" :disabled="$store.adminPanel.purgeBusy"
                    class="<?= $ghostBtn ?>">
                    <i class="fa-solid fa-magnifying-glass"></i> Simuler
                </button>
                <button type="button" @click="$store.adminPanel.runPurge(false)"
                    :disabled="$store.adminPanel.purgeBusy || $store.adminPanel.purge.confirm !== $store.adminPanel.current"
                    class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50">
                    Purger
                </button>
            </div>
        </div>
    </x-modal>

    <!-- ===================== Modal seed ===================== -->
    <x-modal id="admin-seed" title="Générer des données" open="seedOpen" store="$store.adminPanel" size="sm">
        <div class="space-y-4">
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Insère des lignes aléatoires dans <strong x-text="$store.adminPanel.meta?.label"></strong>
                (maximum <span x-text="$store.adminPanel.meta?.seed_limit"></span>). À réserver aux environnements de test.
            </p>
            <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                Nombre de lignes
                <input type="number" min="1" step="1" :max="$store.adminPanel.meta?.seed_limit"
                    x-model.number="$store.adminPanel.seed.count" class="<?= $inputClass ?>">
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" @click="$store.adminPanel.seedOpen = false" class="<?= $ghostBtn ?>">Annuler</button>
                <button type="button" @click="$store.adminPanel.runSeed()" :disabled="$store.adminPanel.seedBusy"
                    class="inline-flex items-center gap-2 rounded-lg bg-violet-600 px-4 py-2 text-sm font-medium text-white hover:bg-violet-700 disabled:opacity-50">
                    <i class="fa-solid fa-circle-notch fa-spin" x-show="$store.adminPanel.seedBusy"></i>
                    Générer
                </button>
            </div>
        </div>
    </x-modal>

    <!-- ===================== Modal rechercher / remplacer ===================== -->
    <x-modal id="admin-find-replace" title="Rechercher / remplacer" open="frOpen" store="$store.adminPanel" size="lg">
        <div class="space-y-4">
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300 sm:col-span-2">
                    Champ
                    <select x-model="$store.adminPanel.fr.field" @change="$store.adminPanel.fr.report = null"
                        class="<?= $inputClass ?>">
                        <template x-for="f in $store.adminPanel.frFields" :key="f.name">
                            <option :value="f.name" x-text="f.label"></option>
                        </template>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                    Rechercher
                    <input type="text" maxlength="255" x-model="$store.adminPanel.fr.find"
                        @input="$store.adminPanel.fr.report = null" class="<?= $inputClass ?>">
                </label>
                <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                    Remplacer par
                    <input type="text" maxlength="255" placeholder="(vide = supprimer le texte)"
                        x-model="$store.adminPanel.fr.replace" @input="$store.adminPanel.fr.report = null"
                        class="<?= $inputClass ?>">
                </label>
            </div>

            <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                <input type="checkbox" x-model="$store.adminPanel.fr.case_sensitive"
                    @change="$store.adminPanel.fr.report = null"
                    class="h-4 w-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                Respecter la casse
            </label>

            <fieldset class="space-y-1 text-sm text-slate-700 dark:text-slate-200">
                <legend class="mb-1 text-xs font-medium text-slate-600 dark:text-slate-300">Portée</legend>
                <label class="flex cursor-pointer items-center gap-2">
                    <input type="radio" value="selection" x-model="$store.adminPanel.fr.scope"
                        @change="$store.adminPanel.fr.report = null" :disabled="$store.adminPanel.selected.length === 0"
                        class="h-4 w-4 border-slate-300 text-violet-600 focus:ring-violet-500">
                    <span>Sélection (<span x-text="$store.adminPanel.selected.length"></span> ligne(s))</span>
                </label>
                <label class="flex cursor-pointer items-center gap-2">
                    <input type="radio" value="list" x-model="$store.adminPanel.fr.scope"
                        @change="$store.adminPanel.fr.report = null"
                        class="h-4 w-4 border-slate-300 text-violet-600 focus:ring-violet-500">
                    <span>Tous les résultats de la liste (recherche, filtres et onglet actifs)</span>
                </label>
            </fieldset>

            <div x-show="$store.adminPanel.fr.report" x-cloak
                class="space-y-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700">
                <p class="font-medium text-slate-800 dark:text-slate-100" x-text="$store.adminPanel.fr.report?.message"></p>

                <div x-show="($store.adminPanel.fr.report?.samples || []).length > 0" class="space-y-1">
                    <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Aperçu</p>
                    <ul class="max-h-48 space-y-1.5 overflow-y-auto">
                        <template x-for="s in $store.adminPanel.fr.report?.samples || []" :key="s.id">
                            <li class="rounded-lg bg-slate-50 p-2 text-xs dark:bg-slate-800">
                                <div class="text-slate-500 dark:text-slate-400" x-text="s.title"></div>
                                <div class="text-slate-500 line-through" x-text="s.from"></div>
                                <div class="font-medium text-emerald-700 dark:text-emerald-300" x-text="s.to"></div>
                            </li>
                        </template>
                    </ul>
                </div>

                <ul class="max-h-32 space-y-1 overflow-y-auto text-xs text-red-700 dark:text-red-300"
                    x-show="($store.adminPanel.fr.report?.failed || []).length > 0">
                    <template x-for="f in $store.adminPanel.fr.report?.failed || []" :key="f.id">
                        <li><span class="font-semibold" x-text="f.title"></span> : <span x-text="f.error"></span></li>
                    </template>
                </ul>

                <p class="text-xs text-amber-700 dark:text-amber-300" x-show="$store.adminPanel.fr.report?.skipped > 0">
                    <span x-text="$store.adminPanel.fr.report?.skipped"></span> enregistrement(s) système ignoré(s).
                </p>
            </div>

            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                <button type="button" @click="$store.adminPanel.frOpen = false" class="<?= $ghostBtn ?>">Fermer</button>
                <button type="button" @click="$store.adminPanel.runFindReplace(true)"
                    :disabled="$store.adminPanel.frBusy || !$store.adminPanel.fr.find" class="<?= $ghostBtn ?>">
                    <i class="fa-solid" :class="$store.adminPanel.frBusy ? 'fa-circle-notch fa-spin' : 'fa-magnifying-glass'"></i> Simuler
                </button>
                <button type="button"
                    @click="$store.adminPanel.ask({ title: 'Appliquer le remplacement ?', text: 'Les modifications seront enregistrées et journalisées.', label: 'Remplacer', danger: false, run: () => $store.adminPanel.runFindReplace(false) })"
                    :disabled="$store.adminPanel.frBusy || !$store.adminPanel.fr.report || !($store.adminPanel.fr.report.matched > 0)"
                    class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-medium text-white hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-50">
                    Appliquer
                </button>
            </div>
        </div>
    </x-modal>

    <!-- ===================== Modal fusion de doublons ===================== -->
    <x-modal id="admin-merge" title="Fusionner des doublons" open="mergeOpen" store="$store.adminPanel" size="md">
        <div class="space-y-4">
            <x-alert variant="warning" :dismissible="false">
                Choisissez la ligne à <b>conserver</b>. Ses champs vides seront complétés avec ceux des autres lignes,
                qui seront ensuite supprimées
                <span x-show="$store.adminPanel.meta?.soft_deletes">(placées dans la corbeille).</span>
                <b x-show="!$store.adminPanel.meta?.soft_deletes">(suppression définitive).</b>
            </x-alert>

            <ul class="space-y-2">
                <template x-for="row in $store.adminPanel.rows.filter((r) => $store.adminPanel.isSelected(r[$store.adminPanel.pk]))"
                    :key="row[$store.adminPanel.pk]">
                    <li>
                        <label
                            class="flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm dark:border-slate-700"
                            :class="$store.adminPanel.merge.target === row[$store.adminPanel.pk] ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-500/10' : 'border-slate-200'">
                            <input type="radio" :value="row[$store.adminPanel.pk]"
                                x-model="$store.adminPanel.merge.target" @change="$store.adminPanel.merge.report = null"
                                class="h-4 w-4 border-slate-300 text-violet-600 focus:ring-violet-500">
                            <span class="truncate font-medium text-slate-800 dark:text-slate-100" x-text="row._title"></span>
                            <span class="text-xs text-slate-500" x-text="'#' + row[$store.adminPanel.pk]"></span>
                            <span x-show="$store.adminPanel.merge.target === row[$store.adminPanel.pk]"
                                class="ml-auto rounded-full bg-indigo-600 px-2 py-0.5 text-[10px] font-semibold text-white">Conservée</span>
                        </label>
                    </li>
                </template>
            </ul>

            <p x-show="$store.adminPanel.merge.report" x-cloak role="status"
                class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-800 ring-1 ring-inset ring-slate-200 dark:bg-slate-800 dark:text-slate-100 dark:ring-slate-700"
                x-text="$store.adminPanel.merge.report?.message"></p>

            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                <button type="button" @click="$store.adminPanel.mergeOpen = false" class="<?= $ghostBtn ?>">Fermer</button>
                <button type="button" @click="$store.adminPanel.runMerge(true)"
                    :disabled="$store.adminPanel.mergeBusy || $store.adminPanel.merge.target === null" class="<?= $ghostBtn ?>">
                    <i class="fa-solid" :class="$store.adminPanel.mergeBusy ? 'fa-circle-notch fa-spin' : 'fa-magnifying-glass'"></i> Simuler
                </button>
                <button type="button"
                    @click="$store.adminPanel.ask({ title: 'Fusionner ces lignes ?', text: 'Les doublons seront supprimés après report de leurs données.', label: 'Fusionner', danger: true, run: () => $store.adminPanel.runMerge(false) })"
                    :disabled="$store.adminPanel.mergeBusy || $store.adminPanel.merge.target === null || !$store.adminPanel.merge.report"
                    class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50">
                    Fusionner
                </button>
            </div>
        </div>
    </x-modal>

</section>