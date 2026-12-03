<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$json = static fn(mixed $value): string => htmlspecialchars((string) json_encode($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$storeData = [
    'services' => $services ?? [],
    'pagination' => [
        'current_page' => (int) ($page ?? 1),
        'per_page' => (int) ($per_page ?? 6),
        'total' => (int) ($total ?? 0),
        'total_pages' => (int) ($total_pages ?? 0),
    ],
    'search' => (string) ($search ?? ''),
    'discovery' => (bool) ($service_discovery ?? false),
    'registry_enabled' => (bool) ($registry_enabled ?? false),
    'registry_last_sync' => $registry_last_sync ?? null,
];

$statusFilters = $storeData['discovery']
    ? [
        ['value' => 'all', 'label' => 'Tous les services'],
        ['value' => 'installed', 'label' => 'Installés'],
        ['value' => 'not_installed', 'label' => 'Non installés'],
        ['value' => 'enabled', 'label' => 'Activés'],
        ['value' => 'disabled', 'label' => 'Désactivés'],
    ]
    : [
        ['value' => 'installed', 'label' => 'Tous les services installés'],
        ['value' => 'enabled', 'label' => 'Activés'],
        ['value' => 'disabled', 'label' => 'Désactivés'],
    ];

$card = 'rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900/60';
$button = 'inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-indigo-500 dark:hover:bg-indigo-400 dark:focus-visible:ring-offset-gray-900 [&[hidden]]:hidden';
$field = 'mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-white';

?>

<x-container :reducable="false" :title="$storeData['discovery'] ? 'Découvrir des services' : 'Gestion des services'" :scrollable="true" class="mx-auto w-full" maxHeight="80vh"
    size="xl" :padded="false">
    <x-slot:components class="mx-3 my-4">
        @cdn('scripts', '/dashboard/assets/scripts/settings-client.js')
        @cdn('scripts', '/dashboard/assets/scripts/services-management.js')

        <nav class="mb-5 flex flex-wrap gap-2" aria-label="Navigation des services">
            <a href="/dashboard/settings/services"
                aria-current="<?= !$storeData['discovery'] ? 'page' : 'false' ?>"
                class="<?= !$storeData['discovery'] ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-950' : 'bg-white text-gray-700 hover:bg-gray-100 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800' ?> inline-flex items-center rounded-lg px-4 py-2.5 text-sm font-semibold transition">
                Services installés
            </a>
            <a href="/dashboard/settings/services/discover"
                aria-current="<?= $storeData['discovery'] ? 'page' : 'false' ?>"
                class="<?= $storeData['discovery'] ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-950' : 'bg-white text-gray-700 hover:bg-gray-100 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800' ?> inline-flex items-center rounded-lg px-4 py-2.5 text-sm font-semibold transition">
                Découvrir des services
            </a>
        </nav>
        <?php if (!empty($service_configuration_message)): ?>
            <p role="status" class="mb-4 rounded-lg border px-4 py-3 text-sm <?= ($service_configuration_variant ?? '') === 'success'
                ? 'border-green-200 bg-green-50 text-green-800 dark:border-green-800 dark:bg-green-900/20 dark:text-green-200'
                : 'border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-200' ?>">
                <?= $escape($service_configuration_message) ?>
            </p>
        <?php endif; ?>

        <?php if ($storeData['discovery']): ?>
        <section class="<?= $card ?> mb-8 overflow-hidden">
            <div class="border-b border-gray-200 px-5 py-5 dark:border-gray-800 sm:px-6">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p
                            class="text-xs font-semibold uppercase tracking-[0.18em] text-indigo-600 dark:text-indigo-300">
                            Catalogue distant
                        </p>
                        <h2 class="mt-1 text-xl font-semibold text-gray-950 dark:text-white">Services installables</h2>
                        <p class="mt-2 max-w-3xl text-sm leading-relaxed text-gray-600 dark:text-gray-400">
                            Les paquets sont téléchargés depuis le registre, vérifiés par empreinte et signature, puis
                            installés désactivés. Un service activé exécute du code PHP dans le processus du framework.
                        </p>
                    </div>
                    <button type="button" @click="$store.services.syncRegistry()"
                        :disabled="$store.services.loading.sync || !$store.services.registryEnabled"
                        class="<?= $button ?> w-full sm:w-56">
                        <span x-show="!$store.services.loading.sync">Synchroniser le catalogue</span>
                        <span x-show="$store.services.loading.sync" class="flex items-center justify-center gap-2">
                            <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                    stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                </path>
                            </svg>
                            Synchronisation...
                        </span>
                    </button>
                </div>
                <?php if (!$storeData['registry_enabled']): ?>
                    <p
                        class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                        Le registre distant est désactivé. Configurez son URL HTTPS et activez-le dans
                        <code>config/service_registry.php</code>.
                    </p>
                <?php elseif (!empty($storeData['registry_last_sync'])): ?>
                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                        Dernière synchronisation réussie :
                        <time datetime="<?= $escape($storeData['registry_last_sync']) ?>"
                            x-text="new Date(<?= $json($storeData['registry_last_sync']) ?>).toLocaleString('fr-FR')"></time>
                    </p>
                <?php endif; ?>
            </div>
        </section>
        <?php else: ?>
            <p class="mb-5 max-w-3xl text-sm leading-relaxed text-gray-600 dark:text-gray-400">
                Gérez ici les services déjà installés. Pour parcourir le catalogue et installer de nouveaux services,
                consultez <a class="font-semibold text-indigo-600 underline-offset-4 hover:underline dark:text-indigo-300"
                    href="/dashboard/settings/services/discover">la page de découverte</a>.
            </p>
        <?php endif; ?>

        <section class="<?= $card ?> overflow-visible">
            <header class="border-b border-gray-200 px-5 py-5 dark:border-gray-800 sm:px-6">
                <h2 class="text-xl font-semibold text-gray-950 dark:text-white">
                    <?= $storeData['discovery'] ? 'Catalogue des services' : 'Services installés' ?>
                </h2>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    <?= $storeData['discovery']
                        ? 'Parcourez et gérez tous les services du catalogue, qu’ils soient installés ou non.'
                        : 'Activez, mettez à jour ou supprimez les services indépendants installés.' ?>
                </p>
                <?php if ($storeData['discovery']): ?>
                <details
                    class="mt-4 rounded-xl border border-amber-200 bg-amber-50/80 text-sm text-amber-950 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100">
                    <summary
                        class="cursor-pointer px-4 py-3 font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-amber-500">
                        Comment installer un service ?
                    </summary>
                    <div class="space-y-3 border-t border-amber-200 px-4 py-3 leading-relaxed dark:border-amber-500/30">
                        <p>
                            Le registre doit être activé et sa clé de signature approuvée dans
                            <code>config/service_registry.php</code>. Les paquets signés peuvent être installés ici
                            ou depuis la console.
                        </p>
                        <ol class="list-inside list-decimal space-y-1">
                            <li>Synchronisez le catalogue avec le bouton ci-dessus.</li>
                            <li>
                                Installez le service désactivé depuis son menu Actions.
                            </li>
                            <li>
                                Exécutez migrations et seeders depuis Actions, s’ils sont déclarés.
                            </li>
                            <li>
                                Activez-le depuis Actions. Les seeders sont également vérifiés à l’activation.
                            </li>
                        </ol>
                        <p>
                            La console propose les commandes équivalentes <code>service:sync</code>,
                            <code>service:install</code>, <code>service:migrate</code> et <code>service:enable</code>.
                            Consultez <code>docs/independent-services.md</code> pour la configuration et la confiance
                            accordée aux paquets.
                        </p>
                    </div>
                </details>
                <?php endif; ?>
                <div class="mt-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_14rem]">
                    <label class="sr-only" for="services-search">Rechercher un service</label>
                    <input id="services-search" type="search" value="<?= $escape($storeData['search']) ?>"
                        placeholder="Rechercher un service..." class="<?= $field ?>" x-model="$store.services.search"
                        @input.debounce.300ms="$store.services.pagination.current_page = 1; $store.services.fetchServices()">
                    <label class="sr-only" for="services-status">Filtrer par état</label>
                    <select id="services-status" class="<?= $field ?>" x-model="$store.services.filters.status"
                        @change="$store.services.pagination.current_page = 1; $store.services.fetchServices()">
                        <?php foreach ($statusFilters as $filter): ?>
                            <option value="<?= $escape($filter['value']) ?>"><?= $escape($filter['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </header>

            <div class="grid gap-4 p-4 sm:p-5 lg:grid-cols-2">
                <template x-for="service in $store.services.services" :key="service.id">
                    <article
                        class="relative rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-800 dark:bg-gray-950/40">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 class="font-semibold text-gray-950 dark:text-white" x-text="service.name"></h3>
                                <p class="mt-1 break-all text-xs text-gray-500 dark:text-gray-400">
                                    <span x-text="service.id"></span>
                                    <span aria-hidden="true"> · </span>
                                    v<span x-text="service.version"></span>
                                    <template x-if="service.installed">
                                        <span> · installée v<span x-text="service.installed_version"></span></span>
                                    </template>
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold"
                                    :class="service.installed && service.legacy
                                        ? 'bg-gray-200 text-gray-700 dark:bg-gray-800 dark:text-gray-300'
                                        : (!service.installed
                                            ? 'bg-sky-100 text-sky-800 dark:bg-sky-500/10 dark:text-sky-300'
                                            : (service.update_available
                                                ? 'bg-amber-100 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300'
                                                : (service.enabled
                                                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300'
                                                    : 'bg-gray-200 text-gray-700 dark:bg-gray-800 dark:text-gray-300')))"
                                    x-text="$store.services.getStatusBadge(service).label"></span>
                                <details class="relative" @click.outside="$el.open = false"
                                    @keydown.escape="$el.open = false">
                                    <summary
                                        class="inline-flex cursor-pointer list-none items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 [&::-webkit-details-marker]:hidden">
                                        Actions
                                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path fill-rule="evenodd"
                                                d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.09 1.032l-4.25 4.5a.75.75 0 01-1.09 0l-4.25-4.5a.75.75 0 01.02-1.052z"
                                                clip-rule="evenodd"></path>
                                        </svg>
                                    </summary>
                                    <div
                                        class="absolute right-0 z-30 mt-2 max-h-72 w-60 overflow-y-auto rounded-xl border border-gray-200 bg-white p-1.5 shadow-xl dark:border-gray-700 dark:bg-gray-900">
                                        <template x-for="action in $store.services.availableActions(service)"
                                            :key="action.value">
                                            <div class="contents">
                                                <template x-if="action.isExternal">
                                                    <a :href="action.url" target="_blank" rel="noopener noreferrer"
                                                        @click="$el.closest('details').open = false"
                                                        class="block rounded-lg px-3 py-2 text-sm text-gray-700 transition hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:text-gray-200 dark:hover:bg-gray-800 dark:focus:bg-gray-800"
                                                        x-text="action.label"></a>
                                                </template>
                                                <template x-if="!action.isExternal">
                                                    <button type="button"
                                                        :class="action.value === 'remove'
                                                            ? 'block w-full rounded-lg px-3 py-2 text-left text-sm text-red-700 transition hover:bg-red-50 focus:bg-red-50 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 dark:text-red-300 dark:hover:bg-red-500/10 dark:focus:bg-red-500/10'
                                                            : 'block w-full rounded-lg px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-100 focus:bg-gray-100 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 dark:text-gray-200 dark:hover:bg-gray-800 dark:focus:bg-gray-800'"
                                                        :disabled="$store.services.loading.action[service.id]"
                                                        @click="$el.closest('details').open = false; $store.services.handleAction(service.id, action.value, service)"
                                                        x-text="action.label"></button>
                                                </template>
                                            </div>
                                        </template>
                                        <template
                                            x-if="service.enabled && $store.services.configurationServices.includes(service.id)">
                                            <button type="button"
                                                class="block w-full rounded-lg px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:text-gray-200 dark:hover:bg-gray-800 dark:focus:bg-gray-800"
                                                @click="$el.closest('details').open = false; $store.services.openConfiguration(service.id)">
                                                Configurer le service
                                            </button>
                                        </template>
                                        <template x-if="service.enabled && service.id === 'cash-register'">
                                            <a class="block rounded-lg px-3 py-2 text-sm text-gray-700 transition hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:text-gray-200 dark:hover:bg-gray-800 dark:focus:bg-gray-800"
                                                href="/dashboard/cash" @click="$el.closest('details').open = false">
                                                Configurer les caisses
                                            </a>
                                        </template>
                                        <template x-if="service.enabled && service.id === 'online-payments'">
                                            <a class="block rounded-lg px-3 py-2 text-sm text-gray-700 transition hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:text-gray-200 dark:hover:bg-gray-800 dark:focus:bg-gray-800"
                                                href="/dashboard/online-payments"
                                                @click="$el.closest('details').open = false">
                                                Configurer le paiement en ligne
                                            </a>
                                        </template>
                                    </div>
                                </details>
                            </div>
                        </div>
                        <p class="mt-3 text-sm leading-relaxed text-gray-600 dark:text-gray-400"
                            x-text="service.description"></p>
                        <p x-show="service.legacy && !service.installed" x-cloak
                            class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            Identifiant historique réservé : l’installation depuis ce catalogue n’est pas autorisée.
                        </p>
                        <p x-show="service.legacy && service.installed" x-cloak
                            class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            Ce service historique est géré séparément et ne peut pas être administré depuis cette liste.
                        </p>
                    </article>
                </template>

                <p x-show="$store.services.loading.list" class="text-sm text-gray-500 dark:text-gray-400 lg:col-span-2">
                    Chargement des services...</p>
                <p x-show="!$store.services.loading.list && $store.services.services.length === 0"
                    class="rounded-xl border border-dashed border-gray-300 px-4 py-8 text-center text-sm text-gray-600 dark:border-gray-700 dark:text-gray-400 lg:col-span-2">
                    Aucun service ne correspond aux filtres. Synchronisez le catalogue pour obtenir les services
                    installables.
                </p>
            </div>
        </section>

        <div id="services-store-hydrate" class="my-3" data-services="<?= $json($storeData['services']) ?>"
            data-pagination="<?= $json($storeData['pagination']) ?>" data-search="<?= $escape($storeData['search']) ?>"
            data-configuration-services="<?= $json($service_configuration_ids ?? []) ?>"
            data-installed-only="<?= $storeData['discovery'] ? 'false' : 'true' ?>"
            data-registry-enabled="<?= $storeData['registry_enabled'] ? 'true' : 'false' ?>"
            data-registry-last-sync="<?= $escape($storeData['registry_last_sync'] ?? '') ?>">
            <x-pagination type="store" store="services" :storePageKey="'pagination.current_page'"
                :storeLastPageKey="'pagination.total_pages'" :storeTotalKey="'pagination.total'"
                :storePerPageKey="'pagination.per_page'" :maxVisible="5" :showSummary="true" :showFirstLast="true"
                :showPrevNext="true" :attributes="[
                    'x-show' => '$store.services.pagination.total_pages > 1',
                    'x-cloak' => true
                ]" />
        </div>

        <?= implode('', $service_configuration_views ?? []) ?>

        <style>
            [x-cloak] {
                display: none !important;
            }
        </style>
    </x-slot:components>
</x-container>