<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$encodedResources = htmlspecialchars(
    json_encode($resources, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
?>
<section class="mx-auto max-w-7xl space-y-6 px-3 pb-8 sm:px-6"
    x-data="statsDashboard" x-init="initialize($el)"
    data-resources="<?= $encodedResources ?>"
    data-base="<?= $escape($baseUrl) ?>"
    data-csrf="<?= $escape($csrf_token) ?>">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900 dark:text-white">Statistiques</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Explorez les indicateurs des ressources déclarées.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <select aria-label="Ressource" x-model="resource" @change="updateUrl(); load()"
                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                <template x-for="item in resources" :key="item.slug">
                    <option :value="item.slug" x-text="item.label"></option>
                </template>
            </select>
            <select aria-label="Période" x-model="period" @change="updateUrl(); load()"
                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                <option value="today">Aujourd'hui</option>
                <option value="last_7_days">7 derniers jours</option>
                <option value="last_30_days">30 derniers jours</option>
                <option value="this_month">Mois en cours</option>
                <option value="last_month">Mois précédent</option>
                <option value="this_year">Année en cours</option>
                <option value="custom">Personnalisée</option>
            </select>
            <template x-if="period === 'custom'">
                <span class="flex gap-2">
                    <input type="date" aria-label="Date de début" x-model="fromDate" @change="updateUrl(); load()"
                        class="rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                    <input type="date" aria-label="Date de fin" x-model="toDate" @change="updateUrl(); load()"
                        class="rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </span>
            </template>
            <select aria-label="Granularité" x-model="granularity" @change="updateUrl(); load()"
                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                <option value="hour">Heure</option><option value="day">Jour</option>
                <option value="week">Semaine</option><option value="month">Mois</option><option value="year">Année</option>
            </select>
            <button type="button" @click="refresh()" :disabled="loading" x-show="selectedResource()?.refreshable"
                class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:hover:bg-slate-800">
                Rafraîchir
            </button>
            <label class="inline-flex items-center gap-2 px-2 text-sm text-slate-600 dark:text-slate-300">
                <input type="checkbox" x-model="compare" @change="updateUrl(); load()" class="rounded border-slate-300 text-indigo-600">
                Comparer
            </label>
            <template x-for="column in selectedResource()?.filters || []" :key="column">
                <label class="flex items-center gap-1 text-xs text-slate-600 dark:text-slate-300">
                    <span x-text="column"></span>
                    <select x-model="filterValues[column].operator" @change="updateUrl(); load()"
                        class="rounded border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                        <option value="eq">=</option><option value="in">Parmi</option>
                        <option value="between">Entre</option><option value="null">Non défini</option>
                        <option value="not_null">Défini</option><option value="boolean">Booléen</option>
                    </select>
                    <input x-show="!['null','not_null'].includes(filterValues[column].operator)" type="text"
                        x-model="filterValues[column].value" @change="updateUrl(); load()"
                        :aria-label="'Filtre ' + column" placeholder="Valeur"
                        class="w-28 rounded border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                </label>
            </template>
            <a x-show="selectedResource()?.exportable" :href="exportUrl('csv')" class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700">CSV</a>
            <a x-show="selectedResource()?.exportable" :href="exportUrl('json')" class="rounded-lg border border-indigo-600 px-3 py-2 text-sm font-medium text-indigo-700 dark:text-indigo-300">JSON</a>
            <a x-show="selectedResource()?.exportable" :href="exportUrl('pdf')" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 dark:border-slate-700 dark:text-slate-200">PDF</a>
        </div>
    </header>

    <p x-show="loading" role="status" class="text-sm text-slate-500">Chargement des statistiques…</p>
    <p x-show="pageError" x-text="pageError" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/30 dark:text-red-300"></p>
    <p x-show="!loading && resources.length === 0" class="rounded-lg border border-slate-200 p-5 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-300">
        Aucune ressource statistique n’est enregistrée.
    </p>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <template x-for="widget in selectedWidgets()" :key="widget.key">
            <article class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900/60">
                <h2 class="font-semibold text-slate-900 dark:text-white" x-text="widget.label"></h2>
                <a x-show="selectedResource()?.exportable" :href="exportWidgetUrl(widget.key, 'csv')"
                    class="mt-2 inline-block text-xs font-medium text-indigo-700 underline dark:text-indigo-300">Exporter ce widget</a>
                <a x-show="selectedResource()?.exportable" :href="exportWidgetUrl(widget.key, 'pdf')"
                    class="ml-3 mt-2 inline-block text-xs font-medium text-indigo-700 underline dark:text-indigo-300">PDF</a>
                <p x-show="errors[widget.key]" x-text="errors[widget.key]" role="alert" class="mt-3 text-sm text-red-600"></p>
                <template x-if="results[widget.key] && results[widget.key].type === 'kpi'">
                    <div class="mt-3">
                        <p class="text-3xl font-semibold tabular-nums text-slate-900 dark:text-white" x-text="format(results[widget.key].value)"></p>
                        <p x-show="results[widget.key].delta !== undefined" class="mt-2 text-sm text-slate-500">
                            <span x-text="trend(results[widget.key].trend)"></span>
                            <span x-text="format(results[widget.key].delta)"></span>
                            <span x-show="results[widget.key].delta_percent !== null" x-text="'(' + results[widget.key].delta_percent + ' %)'"></span>
                        </p>
                    </div>
                </template>
                <template x-if="results[widget.key] && results[widget.key].type === 'timeseries'">
                    <div class="mt-4 overflow-x-auto">
                        <svg viewBox="0 0 600 100" role="img" :aria-label="'Graphique : ' + widget.label"
                            class="mb-3 h-24 w-full text-indigo-600" preserveAspectRatio="none">
                            <polyline :points="linePoints(results[widget.key].points)" fill="none" stroke="currentColor"
                                stroke-width="3" vector-effect="non-scaling-stroke"></polyline>
                        </svg>
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only" x-text="widget.label"></caption>
                            <thead><tr class="text-slate-500"><th class="py-2">Date</th><th class="py-2 text-right">Valeur</th></tr></thead>
                            <tbody><template x-for="point in results[widget.key].points" :key="point.t">
                                <tr class="border-t border-slate-100 dark:border-slate-800"><td class="py-2" x-text="point.t"></td><td class="py-2 text-right tabular-nums" x-text="format(point.v)"></td></tr>
                            </template></tbody>
                        </table>
                        <p x-show="results[widget.key].empty" class="py-4 text-sm text-slate-500">Aucune donnée sur cette période</p>
                    </div>
                </template>
                <template x-if="results[widget.key] && results[widget.key].type === 'breakdown'">
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only" x-text="widget.label"></caption>
                            <thead><tr class="text-slate-500"><th class="py-2">Groupe</th><th class="py-2 text-right">Valeur</th></tr></thead>
                            <tbody><template x-for="(group, index) in results[widget.key].groups" :key="String(group.k) + index">
                                <tr class="border-t border-slate-100 dark:border-slate-800">
                                    <td class="py-2">
                                        <span x-text="group.label"></span>
                                        <span class="mt-1 block h-1.5 rounded bg-indigo-500/80" :style="'width:' + barWidth(group.v, results[widget.key].groups)"></span>
                                    </td>
                                    <td class="py-2 text-right tabular-nums" x-text="format(group.v)"></td>
                                </tr>
                            </template></tbody>
                        </table>
                        <p x-show="results[widget.key].empty" class="py-4 text-sm text-slate-500">Aucune donnée sur cette période</p>
                    </div>
                </template>
                <p x-show="!loading && !errors[widget.key] && !results[widget.key]" class="mt-3 text-sm text-slate-500">Aucune donnée sur cette période</p>
                <p x-show="results[widget.key]?.period" class="mt-3 text-xs text-slate-400"
                    x-text="results[widget.key]?.period?.from + ' — ' + results[widget.key]?.period?.to"></p>
            </article>
        </template>
    </div>
</section>
@cdn('scripts','/dashboard/assets/scripts/stats.js')
