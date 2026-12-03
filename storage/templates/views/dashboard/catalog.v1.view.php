<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$json = static fn(mixed $value): string => htmlspecialchars((string) json_encode($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

/* ---------- Icônes ---------- */
$iconPaths = [
    'plus' => '<path d="M12 5v14M5 12h14"/>',
    'x' => '<path d="M18 6 6 18M6 6l12 12"/>',
    'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
    'folder' => '<path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/>',
    'award' => '<circle cx="12" cy="8" r="6"/><path d="M15.48 12.89 17 22l-5-3-5 3 1.52-9.11"/>',
    'warehouse' => '<path d="M22 8.35V20a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8.35A2 2 0 0 1 3.26 6.5l8-3.2a2 2 0 0 1 1.48 0l8 3.2A2 2 0 0 1 22 8.35Z"/><path d="M6 18h12M6 14h12"/>',
    'package' => '<path d="m7.5 4.27 9 5.15M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5M12 22V12"/>',
    'pencil' => '<path d="M17 3a2.85 2.85 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>',
    'trash' => '<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/>',
    'archive' => '<rect width="20" height="5" x="2" y="3" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8M10 12h4"/>',
    'restore' => '<path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-15-6.7L3 13"/>',
    'external' => '<path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
    'image' => '<rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.09-3.09a2 2 0 0 0-2.82 0L6 21"/>',
    'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
    'video' => '<path d="m16 13 5.22 3.48a.5.5 0 0 0 .78-.42V7.94a.5.5 0 0 0-.78-.42L16 11"/><rect x="2" y="6" width="14" height="12" rx="2"/>',
    'link' => '<path d="M10 13a5 5 0 0 0 7.07 0l3-3a5 5 0 0 0-7.07-7.07l-1.5 1.5"/><path d="M14 11a5 5 0 0 0-7.07 0l-3 3a5 5 0 0 0 7.07 7.07l1.5-1.5"/>',
    'check' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
    'alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.46 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4M12 17h.01"/>',
    'filter' => '<path d="M22 3H2l8 9.46V19l4 2v-8.54Z"/>',
    'left' => '<path d="m15 18-6-6 6-6"/>',
    'right' => '<path d="m9 18 6-6-6-6"/>',
    'images' => '<rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2"/>',
];
$icon = static fn(string $name, string $class = 'h-4 w-4') => '<svg class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($iconPaths[$name] ?? '') . '</svg>';

/* ---------- Permissions ---------- */
$has = static fn(string $permission): bool => in_array($permission, $admin_permissions ?? [], true);
$canCreate = $has('catalog.product.create');
$canUpdate = $has('catalog.product.update');
$canArchive = $has('catalog.product.archive');
$canDelete = $has('catalog.product.delete');
$canManageCategories = $has('catalog.category.manage');
$canManageBrands = $has('catalog.brand.manage');
$canManageMedia = $has('catalog.media.upload');
$canViewDiscounts = $has('inventory.discount.view') || $has('inventory.discount.manage');
$canManageDiscounts = $has('inventory.discount.manage');
$canViewStock = $has('inventory.stock.view');
$canReceiveStock = $has('inventory.stock.receive');
$canIssueStock = $has('inventory.stock.issue');
$canManageStock = $canReceiveStock || $canIssueStock;

$ui = [
    'card' => 'rounded-2xl bg-white p-5 ring-1 ring-slate-900/5 shadow-sm dark:bg-slate-900 dark:ring-white/10',
    'field' => 'mt-1.5 block w-full rounded-xl border-0 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 ring-1 ring-inset ring-slate-200 placeholder:text-slate-400 transition focus:bg-white focus:outline-none focus:ring-2 focus:ring-inset focus:ring-teal-600 dark:bg-slate-950 dark:text-slate-100 dark:ring-slate-700 dark:placeholder:text-slate-500 dark:focus:ring-teal-400',
    'label' => 'block text-sm font-medium text-slate-700 dark:text-slate-300',
    'primary' => 'inline-flex items-center justify-center gap-2 rounded-xl bg-teal-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-teal-500 dark:text-slate-950 dark:hover:bg-teal-400 dark:focus-visible:ring-offset-slate-900',
    'secondary' => 'inline-flex items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-medium text-slate-700 ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 dark:bg-slate-900 dark:text-slate-200 dark:ring-slate-700 dark:hover:bg-slate-800',
    'iconBtn' => 'inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white',
    'th' => 'whitespace-nowrap px-4 py-3 text-xs font-semibold text-slate-500 dark:text-slate-400',
];
$statusLabels = ['draft' => 'En préparation', 'active' => 'Actif', 'archived' => 'Retiré du catalogue'];
$productColumns = [
    ['key' => 'product', 'label' => 'Produit', 'sortable' => false],
    ['key' => 'sku', 'label' => 'Référence', 'sortable' => false],
    ['key' => 'category_name', 'label' => 'Catégorie', 'sortable' => false],
    ['key' => 'brand_name', 'label' => 'Marque', 'sortable' => false],
    ['key' => 'status', 'label' => 'Statut', 'sortable' => false],
    ...($canViewStock ? [['key' => 'stock', 'label' => 'Stock', 'sortable' => false]] : []),
    ['key' => 'price', 'label' => 'Prix indicatif', 'sortable' => false],
    ...($canViewDiscounts ? [['key' => 'discount', 'label' => 'Réduction', 'sortable' => false]] : []),
    ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'sortable' => false],
];
?>
@cdn('scripts', '/dashboard/assets/scripts/catalog-management.js')
@cdn('scripts', '/dashboard/assets/scripts/discount-management.js')
<style>
    [x-cloak] {
        display: none !important;
    }
</style>

<x-container title="" :reduiceable="false" size="xxl" class="my-1" :attributes="['x-data'=>'',
'x-data'=>'$store.catalog.initialize({filters:'. $json($catalog_filters ?? []) .', products: '. $json($catalog_result['items'] ?? []) .', categories:'. $json($catalog_categories ?? []) .', brands: '. $json($catalog_brands ?? []) .', editProduct:'. $json($catalog_product ?? null) .', page: '. (int) ($catalog_result['page'] ?? 1) .', pages: '. (int) ($catalog_result['pages'] ?? 1) .', total: '. (int) ($catalog_result['total'] ?? 0) .', perPage: '. (int) ($catalog_result['per_page'] ?? 5) .', media:'. $json($catalog_media ?? []) .', stockUnits: '. $json($catalog_stock_units ?? []) .', categoryCreationToken: '. $json($catalog_category_creation_token ?? '') .', productCreationToken: '. $json($catalog_creation_token ?? '') .', canArchive: '. ($canArchive ? 'true' : 'false') .', canViewDiscounts: '. ($canViewDiscounts ? 'true' : 'false') .', canViewStock: '. ($canViewStock ? 'true' : 'false') .', canReceiveStock: '. ($canReceiveStock ? 'true' : 'false') .', canIssueStock: '. ($canIssueStock ? 'true' : 'false') .'})',
        'data-can-view-discounts' => $canViewDiscounts ? '1' : '0',
        'data-discount-scope'=>'',
        'aria-labelledby'=>'categories-title',
        ]">
    <x-slot:actions>
        <x-select parent_class="flex flex-col gap-1" xModel="$store.catalog.filters.category_id"
            :attributes="['@change' => '$store.catalog.applyFilters()']"
            :options="['all' => 'Toutes les catégories'] + $catalog_categories" option-value="id" option-label="name"
            :selected="(string) ($catalog_filters['category_id'] ?? 'all')" />
        <x-select parent_class="flex flex-col gap-1" xModel="$store.catalog.filters.brand_id"
            :attributes="['@change' => '$store.catalog.applyFilters()']"
            :options="['all' => 'Toutes les marques'] + $catalog_brands" option-value="id" option-label="name"
            :selected="(string) ($catalog_filters['brand_id'] ?? 'all')" />

        <x-select parent_class="flex flex-col gap-1" xModel="$store.catalog.filters.status"
            :attributes="['@change'=>'$store.catalog.applyFilters()']" :options="[
                    ['label'=>'Tous les status','value'=>'all'],
                    ['label'=>'En préparation','value'=>'draft'],
                    ['label'=>'Actif','value'=>'active'],
                    ['label'=>'Retiré du catalogue','value'=>'archived'],
                ]" />
        <x-select parent_class="flex flex-col gap-1" xModel="$store.catalog.filters.kind"
            :attributes="['@change' => '$store.catalog.applyFilters()']"
            :selected="(string) ($catalog_filters['kind'] ?? 'all')" :options="[
        'all'     => 'Tous les types',
        'goods'   => 'Produits',
        'service' => 'Services',
    ]" />
        <x-input name="search" id="category-search" autocomplete="off" type="search"
            placeholder="Rechercher une catégorie…" parent_class="flex flex-col gap-1"
            :attributes="['x-model'=>'$store.catalog.filters.search', '@input.debounce.300ms'=>'$store.catalog.applyFilters()']" />

        <x-button label="Réinitialiser" class="refresh" icon="refresh" :passed="!$canCreate"
            click="$store.catalog.clearFilters()" />
        <x-button label="Nouveau" class="add" icon="new" :passed="!$canCreate"
            click="$store.catalog.openNewProduct()" />
    </x-slot:actions>
    <x-alert :passed="!($catalog_success ?? '') !== ''" :message="$escape($catalog_success)" variant="success" />
    <x-alert :passed="!($catalog_error ?? '') !== ''" :message="$escape($catalog_error)" variant="warning" />
    <?php if (!empty($catalog_form_errors)): ?>
        <?php
        $catalogFieldLabels = [
            'name' => 'Nom du produit',
            'slug' => 'Slug',
            'description' => 'Description',
            'seo_tags' => 'Tags SEO',
            'kind' => 'Nature',
            'status' => 'Statut',
            'sku' => 'Référence',
            'price' => 'Prix',
            'cost_price' => 'Coût d’achat',
            'currency' => 'Devise',
            'category_id' => 'Catégorie',
            'brand_id' => 'Marque',
            'manufacturer' => 'Fabricant',
            'creation_token' => 'Formulaire',
            'stock_unit_id' => 'Unité de stock',
        ];
        ?>
        <div class="my-4 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200"
            role="alert" aria-live="polite">
            <p class="font-semibold">Corrigez les champs suivants :</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                <?php foreach ($catalog_form_errors as $field => $messages): ?>
                    <?php foreach ((array) $messages as $message): ?>
                        <li><strong><?= $escape($catalogFieldLabels[$field] ?? $field) ?> :</strong>
                            <?= $escape($message) ?></li>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    <x-slot:components>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Tous les produits</h2>
            <span
                class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300"><span
                    x-text="$store.catalog.total"></span> résultat(s)</span>
        </div>
        <div class="mt-5">
            <x-table id="catalog-products" variant="plain" store="catalog" store-rows-key="products"
                store-total-key="total" store-loading-key="loading" store-query-method="query" store-autoload
                :columns="$productColumns" empty-message="Aucun produit" sortable sticky-header
                max-height="60vh" responsive="stack" stack-below="md" :page-size="5" :page-sizes="[5, 10, 25, 50, 100]"
                no-results-message="Aucun résultat trouvé">
                <x-slot:tbody>
                    <template x-for="item in $store.catalog.products" :key="item.id">
                        <tr data-catalog-row class="transition hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3.5">
                                <div class="flex items-center gap-3">
                                    <span
                                        class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400"><?= $icon('package', 'h-4 w-4') ?></span>
                                    <div class="min-w-0">
                                        <span class="font-medium text-slate-900 dark:text-white"
                                            x-text="item.name"></span>
                                        <span x-show="item.kind === 'service'"
                                            class="ml-2 rounded-full bg-violet-50 px-2 py-0.5 text-xs font-medium text-violet-700 ring-1 ring-inset ring-violet-600/20 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-violet-400/20">Service</span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 text-slate-600 dark:text-slate-300" x-text="item.sku || ''"></td>
                            <td class="px-4 py-3.5 text-slate-600 dark:text-slate-300"
                                x-text="item.category_name || '—'"></td>
                            <td class="px-4 py-3.5 text-slate-600 dark:text-slate-300" x-text="item.brand_name || '—'">
                            </td>
                            <td class="px-4 py-3.5">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset"
                                    :class="{
                                    draft: 'bg-slate-50 text-slate-700 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-600',
                                    active: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-400/20',
                                    archived: 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-400/20'
                                }[item.status] || 'bg-slate-50 text-slate-700 ring-slate-500/20'">
                                    <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
                                    <span
                                        x-text="{draft: 'En préparation', active: 'Actif', archived: 'Retiré du catalogue'}[item.status] || item.status"></span>
                                </span>
                            </td>
                            <?php if ($canViewStock): ?>
                                <td class="whitespace-nowrap px-4 py-3.5 text-sm tabular-nums text-slate-600 dark:text-slate-300"
                                    x-text="item.kind !== 'goods' || item.status !== 'active' ? '—' : $store.catalog.stockQuantity(item)"></td>
                            <?php endif; ?>
                            <td class="whitespace-nowrap px-4 py-3.5 tabular-nums text-slate-600 dark:text-slate-300"
                                x-text="item.price === null ? '—' : `${item.price} ${item.currency}`"></td>
                            <?php if ($canViewDiscounts): ?>
                                <td x-init="$store.catalog.loadDiscount(item)"
                                    class="min-w-36 px-4 py-3.5 text-sm font-medium text-teal-800 dark:text-teal-200">
                                    <button x-show="item.kind !== 'service' && $store.catalog.hasDiscount(item)"
                                        type="button" class="underline decoration-dotted underline-offset-4"
                                        @click="$store.catalog.openDiscountPrice(item)"
                                        x-text="`Prix remisé : ${$store.catalog.discountSummary(item)}`"
                                        aria-label="Afficher les prix avec et sans réduction"></button>
                                    <span x-show="item.kind === 'service' || !$store.catalog.hasDiscount(item)"
                                        x-text="$store.catalog.discountSummary(item)" aria-live="polite"></span>
                                </td>
                            <?php endif; ?>
                            <td class="whitespace-nowrap px-4 py-3.5 text-right">
                                <x-action-menu>
                                    <x-button :passed="!$canUpdate" title="Modifier" label="Modifier"
                                        class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-slate-700 transition-colors hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800"
                                        type="button" click="$store.catalog.openProduct(item);" />

                                    <?php if ($canManageStock): ?>
                                        <button x-show="item.kind === 'goods' && item.status === 'active'"
                                        type="button" role="menuitem" class="flex w-full items-center rounded px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800"
                                        @click="$store.catalog.manageStock(item)">Modifier le stock</button>
                                    <?php endif; ?>

                                    <?php if ($has('inventory.discount.manage')): ?>
                                        <button type="button" role="menuitem" class="flex w-full items-center rounded px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800"
                                        data-open-discount-modal
                                        data-discount-target-type="product"
                                        :data-discount-target-id="item.id"
                                        :data-discount-target-name="item.name">Configurer les réductions</button>
                                    <?php endif; ?>

                                    <x-button :passed="!$canManageMedia" title="Gérer les médias" label="Gérer les médias"
                                        class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-slate-700 transition-colors hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800"
                                        type="button" click="$store.catalog.openMediaManager(item)" />

                                    <a x-show="item.status === 'active'" role="menuitem"
                                        class="flex w-full items-center rounded px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800"
                                        :href="`/products/${encodeURIComponent(item.slug)}`" target="_blank"
                                        rel="noopener">Page publique</a>
                                    <?php if (($catalog_sales_statistics_enabled ?? false) && ($has('sales.orders.view') || $has('sales.orders.manage'))): ?>
                                        <a role="menuitem"
                                            class="flex w-full items-center rounded px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800"
                                            :href="`/dashboard/sales/statistics?product_id=${encodeURIComponent(item.id)}`">Statistiques</a>
                                    <?php endif; ?>
                                    <?php if ($canArchive): ?>
                                        <div class="my-1 border-t border-slate-200 dark:border-slate-700"></div>
                                        <button x-show="item.status !== 'archived'" type="button"
                                        role="menuitem" class="flex w-full items-center rounded px-3 py-2 text-left text-sm text-amber-700 hover:bg-amber-50 dark:text-amber-300 dark:hover:bg-amber-500/10"
                                        @click="$store.catalog.setProductStatus(item, 'archived')">Retirer du catalogue</button>
                                        <button x-show="item.status === 'archived'" type="button"
                                        role="menuitem" class="flex w-full items-center rounded px-3 py-2 text-left text-sm text-teal-700 hover:bg-teal-50 dark:text-teal-300 dark:hover:bg-teal-500/10"
                                        @click="$store.catalog.setProductStatus(item, 'active')">Restaurer</button>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <?php if (!$canArchive): ?>
                                        <div class="my-1 border-t border-slate-200 dark:border-slate-700"></div>
                                        <?php endif; ?>
                                        <button type="button" role="menuitem"
                                        class="flex w-full items-center rounded px-3 py-2 text-left text-sm text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-500/10"
                                        @click="$store.catalog.deleteProduct(item)">Supprimer</button><?php endif; ?>
                                </x-action-menu>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="$store.catalog.products.length === 0">
                        <td class="px-4 py-14 text-center text-slate-500 dark:text-slate-400"
                                colspan="<?= count($productColumns) ?>"><span
                                class="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800"><?= $icon('package', 'h-6 w-6') ?></span><?= $canCreate ? 'Aucun produit. Ajoutez votre premier produit.' : 'Aucun produit à afficher.' ?>
                        </td>
                    </tr>
                    <tr
                        x-show="$store.catalog.products.length > 0 && $store.catalog.products.filter(product => $store.catalog.matchesProduct(product)).length === 0">
                        <td class="px-4 py-14 text-center text-slate-500 dark:text-slate-400"
                            colspan="<?= count($productColumns) ?>">Aucun produit
                            ne correspond aux filtres.</td>
                    </tr>
                </x-slot:tbody>
            </x-table>
        </div>
    </x-slot:components>
    <x-slot:components :passed="!$canManageMedia">
        <div x-show="$store.catalog.mediaManagerOpen" x-cloak @click.self="$store.catalog.closeMediaManager()"
            @keydown.escape.stop.prevent="$store.catalog.closeMediaManager()"
            class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/60 p-4">
            <section role="dialog" aria-modal="true" aria-labelledby="catalog-media-modal-title" tabindex="-1"
                class="max-h-[90vh] w-full max-w-5xl space-y-5 overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl ring-1 ring-slate-900/10 dark:bg-slate-900 dark:ring-white/10 sm:p-6">
                <header class="flex items-start justify-between gap-4">
                    <div class="flex min-w-0 items-start gap-3">
                        <span
                            class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-violet-50 text-violet-700 ring-1 ring-violet-600/15 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-violet-400/20"><?= $icon('images', 'h-5 w-5') ?></span>
                        <div class="min-w-0">
                            <h2 id="catalog-media-modal-title"
                                class="text-lg font-semibold text-slate-900 dark:text-white">
                                Médias de <span
                                    x-text="$store.catalog.selectedMediaProduct?.name || 'ce produit'"></span>
                            </h2>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Images et vidéos MP4/WebM, 10 Mo
                                maximum par fichier. Les liens externes doivent être en HTTPS.</p>
                        </div>
                    </div>
                    <button type="button" class="<?= $ui['iconBtn'] ?> shrink-0" aria-label="Fermer"
                        @click="$store.catalog.closeMediaManager()"><?= $icon('x') ?></button>
                </header>

                <div class="flex flex-wrap gap-2">
                    <button type="button" class="<?= $ui['primary'] ?>" :disabled="$store.catalog.mediaLoading"
                        @click="$store.catalog.openMediaUpload($store.catalog.selectedMediaProduct.id)"><?= $icon('upload') ?>Téléverser
                        un fichier</button>
                    <button type="button" class="<?= $ui['secondary'] ?>" :disabled="$store.catalog.mediaLoading"
                        @click="$store.catalog.openMediaLink($store.catalog.selectedMediaProduct.id)"><?= $icon('link') ?>Ajouter
                        un lien</button>
                </div>

                <div x-show="$store.catalog.mediaError" role="alert"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900 ring-1 ring-red-600/20 dark:bg-red-500/10 dark:text-red-200 dark:ring-red-400/20">
                    <span x-text="$store.catalog.mediaError"></span>
                    <button type="button" class="<?= $ui['secondary'] ?> !px-3 !py-2"
                        @click="$store.catalog.loadMediaManager()">Réessayer</button>
                </div>

                <div x-show="$store.catalog.mediaLoading" role="status"
                    class="py-10 text-center text-sm text-slate-500 dark:text-slate-400">Chargement des médias…</div>

                <ul x-show="!$store.catalog.mediaLoading && !$store.catalog.mediaError && $store.catalog.media.length > 0"
                    class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <template x-for="media in $store.catalog.media" :key="media.id">
                        <li
                            class="overflow-hidden rounded-2xl bg-slate-50 ring-1 ring-slate-900/5 dark:bg-slate-950/50 dark:ring-white/10">
                            <img x-show="media.media_type === 'image'" :src="media.url"
                                :alt="media.caption || $store.catalog.selectedMediaProduct?.name || 'Image du produit'"
                                class="h-44 w-full object-cover" loading="lazy">
                            <a x-show="media.media_type !== 'image' && Boolean(media.external_url)" :href="media.url"
                                target="_blank" rel="noopener noreferrer"
                                class="flex h-44 items-center justify-center gap-2 bg-slate-950 font-semibold text-white transition hover:bg-slate-900"><?= $icon('video', 'h-5 w-5') ?>Voir
                                la vidéo liée</a>
                            <video x-show="media.media_type !== 'image' && !media.external_url" :src="media.url"
                                controls preload="metadata" class="h-44 w-full bg-slate-950"></video>
                            <div class="flex items-center justify-between gap-2 p-3">
                                <p class="truncate text-sm text-slate-700 dark:text-slate-300"
                                    x-text="media.caption || media.original_name || media.external_url"></p>
                                <button type="button"
                                    class="<?= $ui['iconBtn'] ?> shrink-0 hover:!bg-red-50 hover:!text-red-700 dark:hover:!bg-red-500/10 dark:hover:!text-red-300"
                                    aria-label="Supprimer ce média"
                                    @click="$store.catalog.deleteMedia(media.id, $store.catalog.selectedMediaProduct.id)"><?= $icon('trash') ?></button>
                            </div>
                        </li>
                    </template>
                </ul>
                <div x-show="!$store.catalog.mediaLoading && !$store.catalog.mediaError && $store.catalog.media.length === 0"
                    class="rounded-2xl border border-dashed border-slate-300 px-4 py-10 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400">
                    <span
                        class="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800"><?= $icon('image', 'h-6 w-6') ?></span>
                    Aucun média pour le moment. Téléversez une image ou ajoutez un lien.
                </div>
            </section>
        </div>
    </x-slot:components>
    <x-slot:components :passed="!$canViewDiscounts">
        <?php if ($canViewDiscounts): ?>
            <div x-show="$store.catalog.discountModalData" x-cloak @click.self="$store.catalog.closeDiscountPrice()"
                @keydown.escape.window="$store.catalog.closeDiscountPrice()"
                class="fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/60 p-4">
                <section role="dialog" aria-modal="true" aria-labelledby="catalog-discount-price-title"
                    class="w-full max-w-md rounded-2xl bg-white p-5 text-slate-900 shadow-2xl ring-1 ring-slate-900/10 dark:bg-slate-900 dark:text-slate-100 dark:ring-white/10">
                    <header class="flex items-start justify-between gap-4">
                        <div>
                            <h2 id="catalog-discount-price-title" class="text-lg font-semibold">Prix du produit</h2>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400"
                                x-text="$store.catalog.discountModalData?.productName"></p>
                        </div>
                        <button type="button" class="<?= $ui['iconBtn'] ?>" aria-label="Fermer"
                            @click="$store.catalog.closeDiscountPrice()"><?= $icon('x') ?></button>
                    </header>
                    <dl class="mt-5 space-y-3">
                        <div class="flex items-center justify-between gap-4 rounded-xl bg-slate-50 px-4 py-3 dark:bg-slate-800">
                            <dt class="text-sm text-slate-600 dark:text-slate-300">Sans réduction</dt>
                            <dd class="font-semibold tabular-nums"
                                x-text="`${$store.catalog.discountModalData?.original_price} ${$store.catalog.discountModalData?.currency}`"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 rounded-xl bg-teal-50 px-4 py-3 text-teal-900 dark:bg-teal-500/10 dark:text-teal-200">
                            <dt class="text-sm font-medium">Avec réduction</dt>
                            <dd class="text-lg font-bold tabular-nums"
                                x-text="`${$store.catalog.discountModalData?.final_price} ${$store.catalog.discountModalData?.currency}`"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-1 text-sm">
                            <dt class="text-slate-500 dark:text-slate-400">Économie</dt>
                            <dd class="font-medium tabular-nums"
                                x-text="`${$store.catalog.discountModalData?.total_saving} ${$store.catalog.discountModalData?.currency}`"></dd>
                        </div>
                    </dl>
                </section>
            </div>
        <?php endif; ?>
    </x-slot:components>
    <x-slot:components :passed="!$canManageDiscounts">
        <?php if ($has('inventory.discount.manage')): ?>
            <dialog data-discount-modal aria-labelledby="product-discounts-title"
                class="m-auto max-h-[90vh] w-[calc(100%-2rem)] max-w-2xl overflow-y-auto rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/60 dark:bg-slate-900 dark:text-slate-100">
                <div class="space-y-5 p-5 sm:p-6">
                    <header class="flex items-start justify-between gap-4">
                        <div>
                            <h2 id="product-discounts-title" class="text-lg font-semibold">Réductions du produit</h2>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" data-discount-target-name></p>
                        </div>
                        <button type="button" data-discount-close class="<?= $ui['iconBtn'] ?>"
                            aria-label="Fermer">×</button>
                    </header>
                    <div class="space-y-3" data-discount-list aria-live="polite"></div>
                    <button type="button" data-discount-new class="<?= $ui['primary'] ?>">Ajouter une réduction</button>
                    <section data-discount-editor hidden class="border-t border-slate-200 pt-5 dark:border-slate-700">
                        <h3 data-discount-editor-title class="mb-4 font-semibold"></h3>
                        <form data-discount-form class="grid gap-4 sm:grid-cols-2">
                            <input type="hidden" name="discount_id">
                            <label class="<?= $ui['label'] ?>">Type
                                <select name="discount_type" data-discount-type required class="<?= $ui['field'] ?>">
                                    <option value="percentage">Pourcentage</option>
                                    <option value="fixed">Montant fixe</option>
                                </select>
                            </label>
                            <label class="<?= $ui['label'] ?>">Taux / montant
                                <input name="value" type="number" min="0.01" step="0.01" required
                                    class="<?= $ui['field'] ?>" placeholder="15.00">
                            </label>
                            <label data-discount-currency hidden class="<?= $ui['label'] ?>">Devise
                                <input name="currency" maxlength="3" pattern="[A-Z]{3}" class="<?= $ui['field'] ?>"
                                    placeholder="MAD">
                            </label>
                            <label class="<?= $ui['label'] ?>">Début (heure locale)
                                <input name="starts_at" type="datetime-local" step="1" required class="<?= $ui['field'] ?>">
                            </label>
                            <label class="<?= $ui['label'] ?>">Fin (heure locale)
                                <input name="ends_at" type="datetime-local" step="1" required class="<?= $ui['field'] ?>">
                            </label>
                            <label
                                class="flex items-center gap-2 text-sm font-medium text-slate-700 dark:text-slate-300 sm:col-span-2">
                                <input name="is_active" type="checkbox" value="1" checked> Réduction activée
                            </label>
                            <div class="flex justify-end gap-2 sm:col-span-2">
                                <button type="button" data-discount-cancel class="<?= $ui['secondary'] ?>">Annuler</button>
                                <button type="submit" class="<?= $ui['primary'] ?>">Enregistrer</button>
                            </div>
                        </form>
                    </section>
                </div>
            </dialog>
        <?php endif; ?>
    </x-slot:components>
</x-container>