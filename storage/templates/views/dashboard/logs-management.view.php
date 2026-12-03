@cdn('scripts','/dashboard/assets/scripts/logs-management.js')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeJson = static fn(mixed $value): string => htmlspecialchars(
    json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
?>
<section x-cloak x-data x-init="$store.logManagement.initialize($el)" x-on:beforeunload.window="$store.logManagement.stopAutoRefresh()"
    data-files="<?= $safeJson($files) ?>" data-csrf="<?= $escape($csrf_token) ?>"
    class="mx-auto max-w-7xl space-y-5 px-2 pb-6 sm:px-4 lg:px-6">

    <x-container :reduiceable="false" size="xxl" title="" class="my-1" :padded="false">
        <x-slot:components>
            <x-container :reduiceable="true" title="Gestion des logs" :open="true">
                <x-slot:actions>
                    <!-- Fichier -->
                    <select x-model="$store.logManagement.selectedKey"
                        @change="$store.logManagement.selectFile($event.target.value)"
                        class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-700"
                        aria-label="Fichier de log">
                        <template x-for="file in $store.logManagement.files" :key="file.key">
                            <option :value="file.key" :selected="file.key === $store.logManagement.selectedKey"
                                x-text="`${file.type === 'archive' ? '📦 ' : ''}${file.name} (${file.size_formatted})`"></option>
                        </template>
                    </select>

                    <!-- Recherche -->
                    <x-input name="search" type="search" placeholder="Rechercher dans le log"
                        parent_class="flex flex-col gap-1" :attributes="['x-model'=>'$store.logManagement.filters.q',
                    '@input.debounce.400ms'=>'$store.logManagement.applyFilters()',]" />

                    <!-- Lignes par page -->
                    <x-select parent_class="flex col" name="perPage" xModel="$store.logManagement.itemsPerPage"
                        :attributes="['@change'=>'$store.logManagement.setPerPage($event.target.value)']" :options="[
                    ['label'=>'25 lignes','value'=>'25'],
                    ['label'=>'50 lignes','value'=>'50','selected'=>true],
                    ['label'=>'100 lignes','value'=>'100'],
                    ['label'=>'200 lignes','value'=>'200'],
                ]" />

                    <x-button parent_class="flex flex-col gap-1" label="" title="Actualiser" class="refresh"
                        type="button" :attributes="['@click' => '$store.logManagement.refreshAll()']"
                        :icon="['name' => 'refresh']" />

                    <label class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300"
                        :class="$store.logManagement.isArchive() ? 'opacity-40' : ''">
                        <input type="checkbox" x-model="$store.logManagement.autoRefresh"
                            :disabled="$store.logManagement.isArchive()"
                            @change="$store.logManagement.toggleAutoRefresh()"
                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        Suivi en direct
                    </label>

                    <!-- Archiver / vider (fichier actif) -->
                    <x-button title="Archiver ce fichier" label=""
                        class="cursor-pointer p-1.5 rounded-lg text-amber-600 dark:text-amber-400 transition-colors"
                    type="button" :icon="['name' => 'calendar']"
                    :attributes="['@click' => '$store.logManagement.ask(\'rotate\')']"
                    show="$store.logManagement.current && !$store.logManagement.isArchive()" />
                    <x-button title="Vider ce fichier" label=""
                        class="cursor-pointer p-1.5 rounded-lg text-red-600 dark:text-red-400 transition-colors"
                    type="button" :icon="['name' => 'trash']"
                    :attributes="['@click' => '$store.logManagement.ask(\'clear\')']"
                    show="$store.logManagement.current && !$store.logManagement.isArchive()" />
                    <!-- Supprimer (archive) -->
                    <x-button title="Supprimer cette archive" label=""
                        class="cursor-pointer p-1.5 rounded-lg text-red-600 dark:text-red-400 transition-colors"
                    type="button" :icon="['name' => 'trash']"
                    :attributes="['@click' => '$store.logManagement.ask(\'delete\')']"
                    show="$store.logManagement.isArchive()" />
                </x-slot:actions>

                <!-- Compteurs par niveau -->
                <x-slot:components class="grid grid-cols-3 gap-3 md:grid-cols-5 lg:grid-cols-9">
                    <template x-for="card in $store.logManagement.levelCards()" :key="card.key || 'all'">
                        <button type="button" @click="$store.logManagement.setLevel(card.key)"
                            class="rounded-xl border bg-white p-3 text-left shadow-sm transition hover:shadow dark:bg-slate-800"
                            :class="$store.logManagement.filters.level === card.key
                ? 'border-blue-500 ring-1 ring-blue-500' : 'border-slate-200 dark:border-slate-700'">
                            <div class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400"
                                x-text="card.label"></div>
                            <div class="mt-1 text-xl font-semibold text-slate-900 dark:text-white" x-text="card.value">
                            </div>
                        </button>
                    </template>
                </x-slot:components>

                <!-- Filtres de dates -->
                <x-slot:components
                    class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800 sm:grid-cols-3">
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">Du
                        <input type="date" x-model="$store.logManagement.filters.date_from"
                            @change="$store.logManagement.applyFilters()"
                            class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-700">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">Au
                        <input type="date" x-model="$store.logManagement.filters.date_to"
                            @change="$store.logManagement.applyFilters()"
                            class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-700">
                    </label>
                    <div class="flex items-end">
                        <button type="button" @click="$store.logManagement.resetFilters()"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700">
                            Réinitialiser les filtres
                        </button>
                    </div>
                </x-slot:components>
            </x-container>
        </x-slot:components>
    </x-container>

    <!-- Entrées -->
    <x-container :reduiceable="false" :scrollable="true" maxHeight="600px" size="xxl" title="">
        <x-slot:components>
            <table class="min-w-full text-left text-sm">
                <thead
                    class="sticky top-0 bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-900 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Niveau</th>
                        <th class="px-4 py-3">Message</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white dark:divide-slate-700 dark:bg-slate-800">
                    <template x-for="entry in $store.logManagement.entries" :key="entry.line">
                        <tr x-data="{ open: false }" @click="open = !open"
                            class="cursor-pointer align-top transition-colors hover:bg-slate-50 dark:hover:bg-slate-700/50">
                            <td class="whitespace-nowrap px-4 py-2 text-xs text-slate-400" x-text="entry.line"></td>
                            <td class="whitespace-nowrap px-4 py-2 text-slate-600 dark:text-slate-300"
                                x-text="entry.timestamp || ''"></td>
                            <td class="px-4 py-2">
                                <span class="rounded px-2 py-0.5 text-xs font-medium"
                                    :class="$store.logManagement.levelClass(entry.level)"
                                    x-text="$store.logManagement.levelLabel(entry.level)"></span>
                            </td>
                            <td class="max-w-0 w-full px-4 py-2 font-mono text-xs text-slate-800 dark:text-slate-200"
                                :class="open ? 'whitespace-pre-wrap break-all' : 'truncate'">
                                <span x-text="entry.message"></span>
                                <span x-show="entry.truncated && open" class="text-slate-400"> … (ligne tronquée)</span>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="!$store.logManagement.current && !$store.logManagement.loading">
                        <td colspan="4" class="px-4 py-12 text-center text-slate-500">Aucun fichier de log disponible.</td>
                    </tr>
                    <tr x-show="$store.logManagement.current && $store.logManagement.entries.length === 0 && !$store.logManagement.loading">
                        <td colspan="4" class="px-4 py-12 text-center text-slate-500">Aucune entrée trouvée.</td>
                    </tr>
                </tbody>
            </table>
        </x-slot:components>
    </x-container>

    <x-container :reduiceable="false" size="xl" class="my-1">
        <x-pagination type="store" store="logManagement" store-last-page-key="totalPages"
            store-total-key="totalItems" store-per-page-key="itemsPerPage" :show-first-last="false" show-summary
            color="blue" variant="chip" :show-labels="true" />
    </x-container>

    <!-- Confirmation (archiver / vider / supprimer) -->
    <x-modal id="log-confirm" title="Confirmation" open="confirmOpen" store="$store.logManagement" size="sm">
        <div class="space-y-4">
            <p class="text-sm font-semibold text-gray-800 dark:text-gray-100"
                x-text="$store.logManagement.confirmTitle"></p>
            <p class="text-sm text-gray-600 dark:text-gray-300" x-text="$store.logManagement.confirmText"></p>
            <div class="card-actions justify-end">
                <x-button class="cancel" label="Annuler" type="button" :icon="['name' => 'cancel']"
                    :attributes="['@click'=>'$store.logManagement.confirmOpen = false']" />
                <x-button class="delete" label="Confirmer" :icon="['name' => 'trash']" type="button"
                    :attributes="['@click'=>'$store.logManagement.confirm()']" />
            </div>
        </div>
    </x-modal>
</section>