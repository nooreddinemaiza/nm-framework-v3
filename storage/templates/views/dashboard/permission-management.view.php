@cdn('scripts','/dashboard/assets/scripts/permissions-management.js')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeJson = static fn(mixed $value): string => htmlspecialchars(
    json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
?>
<section x-cloak x-data x-init="$store.permissionManagement.initialize($el)"
    data-permissions="<?= $safeJson($permissions) ?>" data-filters="<?= $safeJson($filters) ?>"
    data-pagination="<?= $safeJson($pagination) ?>" data-csrf="<?= $escape($csrf_token) ?>">
    <x-alert :passed="$canCreate && $canEdit && $canDelete" variant="info"
        message="Consultation seule : aucune permission de création, modification ou suppression n’est accordée." />
    <x-container :reduiceable="false" size="xxl" title="" class="my-1" :padded="false">
        <x-slot:actions>
            <!-- Recherche -->
            <x-input name="search" type="text" placeholder="Nom ou description" parent_class="flex flex-col gap-1"
                :attributes="['x-model'=>'$store.permissionManagement.filters.q',
                    '@input.debounce.400ms'=>'$store.permissionManagement.applyFilters()',]" />
            <!-- Lignes par page -->
            <x-select parent_class="flex col items-right my-3 px-3" name="perPage"
                xModel="$store.permissionManagement.itemsPerPage"
                :attributes="['@change'=>'$store.permissionManagement.setPerPage($event.target.value)']" :options="[
                    ['label'=>'5 lignes/page','value'=>'5'],
                    ['label'=>'10 lignes/page','value'=>'10'],
                    ['label'=>'25 lignes/page','value'=>'25'],
                    ['label'=>'50 lignes/page','value'=>'50'],
                    ['label'=>'100 lignes/page','value'=>'100'],
                ]">
            </x-select>

            <x-button :passed="!$canCreate" parent_class="flex flex-col gap-1" label="Nouvelle" class="add"
                type="button" click="$store.permissionManagement.openNew()"
                icon="<i class='fa-solid fa-plus text-[11px]'></i>" />
            <x-button parent_class="flex flex-col gap-1" label="Réinitialiser" class="refresh" type="button"
                click="$store.permissionManagement.resetFilters()" />
        </x-slot:actions>
    </x-container>

    <x-container :reduiceable="false" :scrollable="true" maxHeight="360px" size="xxl" class="my-1"
        title="Catalogue des permissions"
        subtitle="Gérez le catalogue des permissions disponibles pour les rôles et les comptes.">
        <x-slot:actions>
            <span class="text-sm text-slate-500 dark:text-slate-400">
                <span x-text="$store.permissionManagement.totalItems"></span> résultat(s)
                <i x-show="$store.permissionManagement.loading" class="fa-solid fa-spinner fa-spin ml-1"
                    aria-label="Chargement"></i>
            </span>
        </x-slot:actions>
        <x-slot:components>
            <table class="min-w-full divide-slate-200 text-left text-sm dark:divide-slate-700">
                <thead
                    class="sticky top-0 bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-900 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">Permission</th>
                        <th class="px-4 py-3">Description</th>
                        <th class="px-4 py-3">Créée</th>
                        <?php if ($canEdit || $canDelete): ?>
                            <th class="px-4 py-3 text-right">Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white dark:divide-slate-700 dark:bg-slate-800">
                    <template x-for="permission in $store.permissionManagement.list" :key="permission.id">
                        <tr class="transition-colors hover:bg-slate-50 dark:hover:bg-slate-700/50">
                            <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold text-slate-900 dark:text-white"
                                x-text="permission.name"></td>
                            <td class="min-w-64 px-4 py-3 text-slate-600 dark:text-slate-300"
                                x-text="permission.description || '—'"></td>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-500 dark:text-slate-400"
                                x-text="permission.created_at || '—'"></td>
                            <?php if ($canEdit || $canDelete): ?>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <x-button :passed="!$canEdit" title="Modifier" label="" class="cursor-pointer p-1.5 rounded-lg text-blue-600 hover:bg-blue-50
           dark:text-blue-400 dark:hover:bg-blue-900/20 transition-colors" type="button"
                                        click="$store.permissionManagement.openEdit(permission)" icon="<svg class='w-4 h-4' fill='none' stroke='currentColor' viewBox='0 0 24 24'>
                                                <path stroke-linecap='round' stroke-linejoin='round' stroke-width='2'
                                                    d='M15.75 5.25a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z M4.5 20.25a7.5 7.5 0 0115 0 M14.25 8.25l6 6 M18 11.25l2.25-2.25 M16.5 13.5l-2.25 2.25' />
                                            </svg>" />
                                    <x-button :passed="!$canDelete" title="Supprimer" label=""
                                        class="cursor-pointer p-1.5 rounded-lg text-red-600 hover:bg-red-50" type="button"
                                        click="$store.permissionManagement.confirmDelete(permission)" icon="<svg class='w-4 h-4' fill='none' stroke='currentColor' viewBox='0 0 24 24'>
                                                <path stroke-linecap='round' stroke-linejoin='round' stroke-width='2'
                                                    d='M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16' />
                                            </svg>" />
                                </td>
                            <?php endif; ?>
                        </tr>
                    </template>
                    <tr x-show="!$store.permissionManagement.loading && !$store.permissionManagement.list.length">
                        <td colspan="<?= ($canEdit || $canDelete) ? '4' : '3' ?>"
                            class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                            Aucune permission ne correspond à la recherche.
                        </td>
                    </tr>
                </tbody>
            </table>
        </x-slot:components>
    </x-container>
    <x-pagination type="store" store="permissionManagement" store-page-key="currentPage"
        store-last-page-key="totalPages" store-total-key="totalItems" store-per-page-key="itemsPerPage"
        :show-first-last="false" show-summary />

    <x-modal id="permission-editor" title="Permission" open="editorOpen" store="$store.permissionManagement" size="md">
        <form id="permission-editor-form" class="space-y-4" @submit.prevent="$store.permissionManagement.save()">
            <label class="flex flex-col gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                Nom technique
                <input type="text" required maxlength="100" autocomplete="off"
                    pattern="[a-z][a-z0-9_\-]*\.[a-z][a-zA-Z0-9_\-]*" title="Format attendu : ressource.action."
                    x-model="$store.permissionManagement.form.name" placeholder="exemple.action"
                    class="rounded-lg border border-gray-300 bg-white px-3 py-2 font-mono dark:border-gray-600 dark:bg-gray-700">
                <span class="text-xs font-normal text-gray-500">Format : ressource.action (action peut utiliser le
                    camelCase).</span>
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                Description
                <textarea maxlength="500" rows="3" x-model="$store.permissionManagement.form.description"
                    class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-600 dark:bg-gray-700"></textarea>
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" @click="$store.permissionManagement.closeEditor()"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">
                    Annuler
                </button>
                <button type="submit" :disabled="$store.permissionManagement.submitting"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50">
                    <span x-show="!$store.permissionManagement.submitting"
                        x-text="$store.permissionManagement.form.id ? 'Enregistrer' : 'Créer'"></span>
                    <span x-show="$store.permissionManagement.submitting"><i
                            class="fa-solid fa-spinner fa-spin mr-1"></i> Enregistrement…</span>
                </button>
            </div>
        </form>
    </x-modal>

    <x-modal id="permission-delete" title="Supprimer définitivement ?" open="deleteOpen"
        store="$store.permissionManagement" size="sm">
        <div class="space-y-4">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                La permission <strong class="font-mono" x-text="$store.permissionManagement.deleteName"></strong>
                sera supprimée définitivement ainsi que ses attributions aux rôles et aux utilisateurs. Cette action est
                irréversible.
            </p>
            <div class="flex justify-end gap-2">
                <button type="button" @click="$store.permissionManagement.deleteOpen = false"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">
                    Annuler
                </button>
                <x-button title="Supprimer" label="" class="cursor-pointer p-1.5 rounded-lg text-red-600 hover:bg-red-50
               dark:text-red-400 dark:hover:bg-red-900/20 transition-colors" type="button" :attributes="['@click'=>'$store.permissionManagement.deletePermission();',
                    ':disabled'=>'$store.permissionManagement.submitting;']" icon="<svg class='w-4 h-4' fill='none' stroke='currentColor' viewBox='0 0 24 24'>
                                                <path stroke-linecap='round' stroke-linejoin='round' stroke-width='2'
                                                    d='M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16' />
                                            </svg>" />
            </div>
        </div>
    </x-modal>
</section>