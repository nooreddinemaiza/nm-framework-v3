@cdn('scripts','/dashboard/assets/scripts/groups-management.js')
@if($canInvite)
@cdn('scripts','/dashboard/assets/scripts/groups-invites.js')
@endif
@cdn('scripts','/dashboard/assets/scripts/form.js')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeJson = static fn(mixed $value): string => htmlspecialchars(
    json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$allGroupPermissionIds = [];
foreach ($permissions as $permissionGroup) {
    foreach ($permissionGroup as $permission) {
        $allGroupPermissionIds[] = (int) $permission->getKey();
    }
}
$reservedGroupPermissionIds = array_map('intval', $reservedPermissionIds);
$selectableGroupPermissionIds = array_values(array_diff($allGroupPermissionIds, $reservedGroupPermissionIds));
?>
<section x-cloak x-data x-init="$store.groupManagement.initialize($el)" data-groups="<?= $safeJson($groups) ?>"
    data-filters="<?= $safeJson($filters) ?>" data-pagination="<?= $safeJson($pagination) ?>"
    data-csrf="<?= $escape($csrf_token) ?>"
    data-capabilities="<?= $safeJson([
                            'create' => $canCreate,
                            'edit' => $canEdit,
                            'delete' => $canDelete,
                            'setAdmin' => $canSetAdmin,
                            'setMember' => $canSetMember,
                            'managePermissions' => $canManagePermissions,
                            'sendNotification' => $canSendNotification,
                            'invite' => $canInvite,
                            'updateImage' => $canUpdateImage,
                            'superAdmin' => $isSuperAdmin,
                        ]) ?>"
    data-app-roles="<?= $safeJson(array_map(static fn($role): array => [
                        'id' => (int) $role->getKey(),
                        'name' => (string) $role->getAttribute('name'),
                        'slug' => (string) $role->getAttribute('slug'),
                        'level' => (int) $role->getAttribute('level'),
                    ], $appRoles)) ?>"
    data-permission-grantable-ids="<?= $safeJson($groupPermissionGrantableIds) ?>"
    data-reserved-permission-ids="<?= $safeJson($reservedGroupPermissionIds) ?>"
    data-public-registration-groups="<?= $safeJson($publicRegistrationSettings['groups']) ?>"
    data-public-registration-group-id="<?= (int) $publicRegistrationSettings['group_id'] ?>"
    data-current-user-id="<?= (int) $currentUserId ?>" class="mx-auto max-w-7xl space-y-5 px-2 pb-6 sm:px-4 lg:px-6">
    <?php if (
        !$canCreate
        && !$canEdit
        && !$canDelete
        && !$canSetAdmin
        && !$canSetMember
        && !$canManagePermissions
        && !$canManagePublicRegistrationGroup
    ): ?>
        <x-alert variant="info"
            message="Consultation seule : aucune permission de modification des groupes ou de leurs membres n’est accordée." />
    <?php endif;
    $groupColumns = [
        ['key' => 'name', 'label' => 'Groupe', 'sortable' => false],
        ['key' => 'owner_name', 'label' => 'Propriétaire', 'sortable' => false],
        ['key' => 'is_private', 'label' => 'Visibilité', 'sortable' => false],
        ['key' => 'created_at', 'label' => 'Créé', 'format' => 'relative', 'sortable' => false],
        ['key' => 'actions', 'label' => 'Actions', 'sortable' => false, 'align' => 'right'],
    ];
    $canMembers = $canSetAdmin || $canSetMember || $canSendNotification;
    $canInviteLink = $canMembers || $canInvite;
    $hasNonDestructive = $canManagePermissions || $canMembers || $canInviteLink || $canUpdateImage || $canEdit;
    $hasActions = $hasNonDestructive || $canDelete;
    $menuItemClass = 'flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm transition-colors';
    ?>

    <?php if ($canManagePublicRegistrationGroup): ?>
        <x-container :reduiceable="false" size="xxl" title="Groupe d’inscription publique" class="my-1">
            <div class="space-y-4">
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    Les nouveaux comptes créés par l’inscription publique seront ajoutés à ce groupe.
                    <?php if ($publicRegistrationSettings['enabled']): ?>
                        <span class="font-medium text-emerald-700 dark:text-emerald-300">L’inscription publique est activée.</span>
                    <?php else: ?>
                        <span class="font-medium text-slate-500 dark:text-slate-400">L’inscription publique est désactivée.</span>
                    <?php endif; ?>
                </p>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <label class="flex-1 text-sm font-medium text-slate-700 dark:text-slate-200">
                        Groupe
                        <select x-model.number="$store.groupManagement.publicRegistrationGroupId"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800">
                            <option value="0">Aucun groupe sélectionné</option>
                            <template x-for="group in $store.groupManagement.publicRegistrationGroups" :key="group.id">
                                <option :value="Number(group.id)" x-text="group.name"></option>
                            </template>
                        </select>
                    </label>
                    <button type="button" @click="$store.groupManagement.savePublicRegistrationGroup()"
                        :disabled="$store.groupManagement.publicRegistrationSaving"
                        class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-medium text-white hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-50">
                        <span x-show="!$store.groupManagement.publicRegistrationSaving">Enregistrer</span>
                        <span x-show="$store.groupManagement.publicRegistrationSaving"><i class="fa-solid fa-spinner fa-spin mr-1"></i>Enregistrement…</span>
                    </button>
                </div>
            </div>
        </x-container>
    <?php endif; ?>

    <x-container :reduiceable="false" size="xxl" title="" class="my-1">
        <x-slot:actions>
            <x-input name="search" type="search" placeholder="Nom, identifiant ou description" :attributes="['x-model' => '$store.groupManagement.filters.q',
                '@input.debounce.400ms' => '$store.groupManagement.applyFilters()']" />
            <x-button :passed="!$canCreate" parent_class="mr-1" label="Nouveau" class="add" type="button"
                click="$store.groupManagement.new()" icon="<i class='fa-solid fa-plus text-[11px]'></i>" />
            {{--<x-button :passed="!$canInviteLink" parent_class="mr-1" title="Gérer les invitations et demandes"
                label="Modération" class="delete" type="button"
                click="$store.groupInvitations.openFor()" icon="shield" />--}}
            <x-button parent_class="mr-1" label="Actualiser" class="link" type="button"
                loadingExpr="$store.groupManagement.loading" click="$store.groupManagement.load();" />
        </x-slot:actions>
    </x-container>

    <x-container :reduiceable="false" size="xxl" class="my-1" :padded="false">
        <x-table id="groups-table" variant="plain" store="groupManagement" store-rows-key="list"
            store-total-key="totalItems" store-loading-key="loading" store-query-method="query" store-autoload
            :columns="$groupColumns" sortable sticky-header max-height="340px" :page-size="10"
            :page-sizes="[5, 10, 25, 50, 100]" empty-message="Aucun groupe"
            no-results-message="Aucun groupe ne correspond à la recherche">

            <x-slot:cell-name>
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-violet-100 text-sm font-semibold text-violet-700 dark:bg-violet-500/10 dark:text-violet-300">
                        <template x-if="row.image_url">
                            <img :src="row.image_url" :alt="row.name" class="h-full w-full object-cover">
                        </template>
                        <template x-if="!row.image_url">
                            <span x-text="$store.groupManagement.initials(row.name)"></span>
                        </template>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <div class="truncate text-sm font-medium text-gray-900 dark:text-gray-100" x-text="row.name"></div>
                            <template x-if="row.pending_requests > 0">
                                <span @click="$store.groupInvitations.open(row); $store.groupInvitations.tab = 'requests'"
                                    class="cursor-pointer inline-flex items-center gap-1 rounded-full bg-indigo-600 px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white"
                                    :title="row.pending_requests + ' demande(s) d’adhésion en attente'">
                                    <i class="fa-solid fa-user-clock text-[9px]"></i>
                                    <span x-text="row.pending_requests"></span>
                                </span>
                            </template>
                        </div>
                        <code class="text-xs text-gray-500 dark:text-gray-400" x-text="row.slug"></code>
                    </div>
                </div>
            </x-slot:cell-name>

            <x-slot:cell-owner_name>
                <span class="text-sm text-gray-600 dark:text-gray-300" x-text="row.owner_name"></span>
            </x-slot:cell-owner_name>

            <x-slot:cell-is_private>
                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium" :class="row.is_private
                    ? 'bg-amber-100 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300'
                    : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300'"
                    x-text="row.is_private ? 'Privé' : 'Public'"></span>
            </x-slot:cell-is_private>

            <x-slot:cell-created_at>
                <span x-text="display(row, col)" :title="new Date(row.created_at).toLocaleString('fr-FR')"></span>
            </x-slot:cell-created_at>

            <x-slot:cell-actions>
                <div class="flex items-center justify-end gap-1">
                    <x-button title="Voir" label=""
                        class="cursor-pointer rounded-lg p-1.5 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-gray-200"
                        type="button" click="$store.groupManagement.openDetails(row)" :icon="['name' => 'view']" />

                    <?php if ($hasActions): ?>
                        <div x-data="{
                        open: false, top: 0, left: 0, width: 224,
                        toggle() {
                            if (this.open) { this.open = false; return; }
                            this.place(); this.open = true;
                            this.$nextTick(() => this.place());
                        },
                        place() {
                            const r = this.$refs.btn.getBoundingClientRect();
                            const h = this.$refs.menu ? this.$refs.menu.offsetHeight : 0;
                            const gap = 4;
                            this.left = Math.max(8, Math.min(r.right - this.width, window.innerWidth - this.width - 8));
                            const below = r.bottom + gap;
                            this.top = (below + h > window.innerHeight - 8 && r.top - gap - h > 8) ? r.top - gap - h : below;
                        },
                        close() { this.open = false; }
                    }" @keydown.escape.window="close()" @scroll.window.capture="close()" @resize.window="close()"
                            @click.window="if (open && !$refs.btn.contains($event.target) && !($refs.menu && $refs.menu.contains($event.target))) close()"
                            class="relative">

                            <button x-ref="btn" type="button" @click="toggle()" :aria-expanded="open" aria-haspopup="true"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500/40 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                                Actions
                                <svg class="h-4 w-4 transition-transform" :class="open && 'rotate-180'"
                                    xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd"
                                        d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z"
                                        clip-rule="evenodd" />
                                </svg>
                            </button>

                            <template x-teleport="body">
                                <div x-ref="menu" x-show="open" x-cloak x-transition.opacity @click="close()" role="menu"
                                    :style="`top:${top}px;left:${left}px;width:${width}px`"
                                    class="fixed z-[9999] flex flex-col overflow-hidden rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-800">

                                    <?php if ($canEdit): ?>
                                        <x-button parent_class="block w-full" title="Modifier" label="Modifier"
                                            class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-indigo-600 transition-colors hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-500/10"
                                            type="button" click="$store.groupManagement.edit(row)" :icon="['name' => 'edit']" />
                                    <?php endif; ?>

                                    <?php if ($canManagePermissions): ?>
                                        <x-button parent_class="block w-full" title="Permissions" label="Permissions"
                                            class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-violet-700 transition-colors hover:bg-violet-50 dark:text-violet-300 dark:hover:bg-violet-500/10"
                                            type="button" click="$store.groupManagement.openPermissions(row)"
                                            :icon="['name' => 'shield']" />
                                    <?php endif; ?>

                                    <?php if ($canMembers): ?>
                                        <x-button parent_class="block w-full" title="Membres" label="Membres"
                                            class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-violet-700 transition-colors hover:bg-violet-50 dark:text-violet-300 dark:hover:bg-violet-500/10"
                                            type="button" click="$store.groupManagement.openMembers(row)"
                                            :icon="['name' => 'users']" />
                                        <x-button parent_class="block w-full" title="Notifier" label="Notifier"
                                            class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700"
                                            type="button" click="$store.groupManagement.openNotification(row)"
                                            :icon="['name' => 'notification']" />
                                    <?php endif; ?>

                                    <?php if ($canInviteLink): ?>
                                        <x-button parent_class="block w-full" title="Invitation" label="Invitation"
                                            class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-violet-700 transition-colors hover:bg-violet-50 dark:text-violet-300 dark:hover:bg-violet-500/10"
                                            type="button" click="$store.groupInvitations.open(row)"
                                            :icon="['name' => 'link']" />
                                    <?php endif; ?>

                                    <?php if ($canUpdateImage): ?>
                                        <x-button parent_class="block w-full" title="Image du groupe" label="Image du groupe"
                                            class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-teal-700 transition-colors hover:bg-teal-50 dark:text-teal-300 dark:hover:bg-teal-500/10"
                                            type="button" click="$store.groupManagement.openImage(row)"
                                            :icon="['name' => 'image-plus']" />
                                    <?php endif; ?>

                                    <?php if ($canDelete): ?>
                                        <?php if ($hasNonDestructive): ?>
                                            <div class="my-1 border-t border-gray-200 dark:border-gray-700"></div>
                                        <?php endif; ?>
                                        <x-button parent_class="block w-full" title="Supprimer" label="Supprimer"
                                            class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-red-600 transition-colors hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/20"
                                            type="button" click="$store.groupManagement.confirmDelete(row)"
                                            :icon="['name' => 'trash']" />
                                    <?php endif; ?>
                                </div>
                            </template>
                        </div>
                    <?php endif; ?>
                </div>
            </x-slot:cell-actions>
        </x-table>
    </x-container>

    <!-- ===================== Modal « Voir » ===================== -->
    <x-modal id="group-details" title="Détails du groupe" open="detailsOpen" store="$store.groupManagement" size="md">
        <div class="space-y-5" x-show="$store.groupManagement.activeGroup">
            <div class="flex items-center gap-4">
                <div
                    class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden  bg-violet-100 text-2xl font-semibold text-violet-700 ring-1 ring-slate-200 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-slate-700">
                    <template x-if="$store.groupManagement.activeGroup?.image_url">
                        <img :src="$store.groupManagement.activeGroup.image_url"
                            :alt="$store.groupManagement.activeGroup.name" class="h-full w-full object-cover">
                    </template>
                    <template x-if="!$store.groupManagement.activeGroup?.image_url">
                        <span x-text="$store.groupManagement.initials($store.groupManagement.activeGroup?.name)"></span>
                    </template>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="truncate text-lg font-semibold text-slate-900 dark:text-white"
                        x-text="$store.groupManagement.activeGroup?.name"></h3>
                    <code class="text-xs text-slate-500 dark:text-slate-400"
                        x-text="$store.groupManagement.activeGroup?.slug"></code>
                    <div class="mt-2">
                        <span class="inline-flex rounded-full px-2 py-1 text-xs font-medium"
                            :class="$store.groupManagement.activeGroup?.is_private ? 'bg-amber-100 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300'"
                            x-text="$store.groupManagement.activeGroup?.is_private ? 'Privé' : 'Public'"></span>
                    </div>
                </div>
            </div>
            <dl
                class="divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-slate-700 dark:border-slate-700">
                <div class="flex items-start justify-between gap-4 px-4 py-3">
                    <dt class="text-slate-500 dark:text-slate-400">Description</dt>
                    <dd class="max-w-[65%] text-right text-slate-800 dark:text-slate-100"
                        x-text="$store.groupManagement.activeGroup?.description || 'Aucune description'"></dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-slate-500 dark:text-slate-400">Propriétaire</dt>
                    <dd class="text-slate-800 dark:text-slate-100"
                        x-text="$store.groupManagement.activeGroup?.owner_name"></dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-slate-500 dark:text-slate-400">Membres</dt>
                    <dd class="text-slate-800 dark:text-slate-100" x-text="$store.groupManagement.memberTotal"></dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-slate-500 dark:text-slate-400">Les membres peuvent quitter</dt>
                    <dd class="text-slate-800 dark:text-slate-100"
                        x-text="$store.groupManagement.activeGroup?.is_leaveable ? 'Oui' : 'Non'"></dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-slate-500 dark:text-slate-400">Créé le</dt>
                    <dd class="text-slate-800 dark:text-slate-100"
                        x-text="$store.groupManagement.activeGroup?.created_at || '—'"></dd>
                </div>
            </dl>
            <div class="flex justify-end gap-1">
                <x-button :passed="!$canUpdateImage"
                    :attributes="['@click'=>'$store.groupManagement.detailsOpen = false; $store.groupManagement.openImage($store.groupManagement.activeGroup)']"
                    title="Image du groupe" :icon="['name' => 'image-plus']" label=""
                    class="cursor-pointer rounded-lg px-2.5 py-1.5 text-teal-700 hover:bg-teal-50 dark:text-teal-300 dark:hover:bg-teal-500/10" />

                <x-button :passed="!$canEdit"
                    :attributes="['@click'=>'$store.groupManagement.detailsOpen = false; $store.groupManagement.edit($store.groupManagement.activeGroup)']"
                    title="Modifier" :icon="['name' => 'edit']" label=""
                    class="cursor-pointer rounded px-2 py-1 text-indigo-600 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-500/10" />
                <x-button :attributes="['@click'=>'$store.groupManagement.detailsOpen = false;']" title="Fermer"
                    :icon="['name' => 'x']" label=""
                    class="cursor-pointer rounded-lg px-2.5 py-1.5 text-teal-700 hover:bg-teal-50 dark:text-teal-300 dark:hover:bg-teal-500/10" />
            </div>
        </div>
    </x-modal>
    <!-- ===================== Modal image du groupe ===================== -->
    <x-modal :passed="!$canUpdateImage" id="group-image" title="Image du groupe" open="imageOpen"
        store="$store.groupManagement" size="sm">
        <div class="space-y-4">
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Image de <strong x-text="$store.groupManagement.activeGroup?.name"></strong>.
                Formats : JPG, PNG, GIF ou WebP (5 Mo maximum).
            </p>
            <div class="flex justify-center">
                <div
                    class="flex h-40 w-40 items-center justify-center overflow-hidden  bg-violet-100 text-4xl font-semibold text-violet-700 ring-1 ring-slate-200 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-slate-700">
                    <template x-if="$store.groupManagement.imagePreview">
                        <img :src="$store.groupManagement.imagePreview" alt="Aperçu" class="h-full w-full object-cover">
                    </template>
                    <template x-if="!$store.groupManagement.imagePreview">
                        <span x-text="$store.groupManagement.initials($store.groupManagement.activeGroup?.name)"></span>
                    </template>
                </div>
            </div>
            <input type="file" accept="image/jpeg,image/png,image/gif,image/webp"
                @change="$store.groupManagement.onImageSelected($event)"
                class="block w-full text-sm text-slate-600 file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-violet-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-violet-700 hover:file:bg-violet-100 dark:text-slate-300 dark:file:bg-violet-500/10 dark:file:text-violet-300">
            <div class="flex items-center justify-between gap-2">
                <button type="button" title="Retirer l’image" @click="$store.groupManagement.removeImage()"
                    x-show="$store.groupManagement.activeGroup?.image" :disabled="$store.groupManagement.imageSaving"
                    class="cursor-pointer rounded-lg px-2.5 py-2 text-red-600 hover:bg-red-50 disabled:opacity-50 dark:text-red-300 dark:hover:bg-red-500/10">
                    <i class="fa-solid fa-trash"></i>
                </button>
                <div class="ml-auto flex gap-2">
                    <button type="button" @click="$store.groupManagement.imageOpen = false"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">
                        Fermer
                    </button>
                    <button type="button" @click="$store.groupManagement.saveImage()"
                        :disabled="!$store.groupManagement.imageFile || $store.groupManagement.imageSaving"
                        class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-medium text-white hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-50">
                        <span x-show="!$store.groupManagement.imageSaving">Enregistrer</span>
                        <span x-show="$store.groupManagement.imageSaving"><i
                                class="fa-solid fa-spinner fa-spin mr-1"></i>Envoi…</span>
                    </button>
                </div>
            </div>
        </div>
    </x-modal>

    <x-modal :passed="!$canManagePermissions" id="group-permissions" title="Permissions du groupe"
        open="permissionsOpen" store="$store.groupManagement" size="xxl" :closable="false">
        <x-container :reduiceable="true" open size="xxl" title="" maxHeight="340px" class="my-1">
            <x-slot:actions>
                <div class="flex flex-wrap items-center gap-2">
                    <input type="search" x-model="$store.groupManagement.permissionSearch"
                        placeholder="Nom, description ou catégorie…"
                        class="min-w-56 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-700">
                    <button type="button"
                        @click="$store.groupManagement.setPermissions(@json($groupPermissionGrantableIds), true)"
                        class="rounded-lg border border-blue-200 px-3 py-2 text-sm font-medium text-blue-700 hover:bg-blue-50 dark:border-blue-800 dark:text-blue-300 dark:hover:bg-blue-900/30">
                        Tout accorder
                    </button>
                    <button type="button"
                        @click="$store.groupManagement.setPermissions(@json($allGroupPermissionIds), false)"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700">
                        Tout retirer
                    </button>
                    <button type="button" @click="$store.groupManagement.resetPermissions()"
                        :disabled="$store.groupManagement.permissionsMatchInitial()"
                        :class="$store.groupManagement.permissionsMatchInitial() ? 'cursor-not-allowed opacity-50' : 'hover:bg-amber-50 dark:hover:bg-amber-900/30'"
                        class="rounded-lg border border-amber-200 px-3 py-2 text-sm font-medium text-amber-700 dark:border-amber-800 dark:text-amber-300">
                        Réinitialiser
                    </button>
                </div>
            </x-slot:actions>
            <x-alert variant="warning"
                message="Les permissions marquées comme réservées ne peuvent pas être accordées à un groupe." />
            <x-alert variant="warning">
                Les permissions sélectionnées seront accordées à tous les membres de
                <strong x-text="$store.groupManagement.permissionGroup?.name"></strong>.
                <p>Vos permissions actuelles limitent les nouveaux droits que vous pouvez accorder.</p>
            </x-alert>
            <div x-show="$store.groupManagement.permissionsLoading" class="py-8 text-center text-sm text-slate-500">
                <i class="fa-solid fa-spinner fa-spin mr-2"></i>Chargement des permissions…
            </div>
        </x-container>
        <x-container :reduiceable="false" :scrollable="true" size="xxl" title="" maxHeight="50vh" class="my-1">
            <div class="space-y-4">
                <div x-show="!$store.groupManagement.permissionsLoading" class="space-y-3">
                    <div
                        class="sticky top-0 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="checkbox"
                                :checked="$store.groupManagement.permsAllSelected(@json($selectableGroupPermissionIds))"
                                x-effect="$el.indeterminate = $store.groupManagement.permsSomeSelected(@json($selectableGroupPermissionIds))"
                                @change="$store.groupManagement.setGrantablePermissions(@json($allGroupPermissionIds), $event.target.checked)">
                            Tout sélectionner (hors permissions réservées)
                        </label>
                        <span><span x-text="$store.groupManagement.selectedPermissions.length"></span> /
                            <?= count($allGroupPermissionIds) ?> sélectionnée(s)
                        </span>
                    </div>
                    <div class="space-y-2 overflow-y-auto pr-1">
                        @foreach($permissions as $permissionGroupName => $permissionGroup)
                        <?php
                        $permissionGroupIds = array_map(
                            static fn($permission) => (int) $permission->getKey(),
                            $permissionGroup
                        );
                        $selectablePermissionGroupIds = array_values(array_diff(
                            $permissionGroupIds,
                            $reservedGroupPermissionIds
                        ));
                        $permissionSearchItems = array_map(
                            static fn($permission) => [
                                'name' => (string) $permission->name,
                                'description' => (string) ($permission->description ?? ''),
                            ],
                            $permissionGroup
                        );
                        ?>
                        <section
                            x-show="$store.groupManagement.permissionGroupMatches(@json($permissionGroupName), @json($permissionSearchItems))"
                            class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                            <div class="mb-3 flex items-center justify-between gap-2">
                                <h3
                                    class="text-sm font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                    <?= $escape($permissionGroupName) ?>
                                </h3>
                                <label
                                    class="flex cursor-pointer items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                                    <input type="checkbox"
                                        :checked="$store.groupManagement.permsAllSelected(@json($selectablePermissionGroupIds))"
                                        x-effect="$el.indeterminate = $store.groupManagement.permsSomeSelected(@json($selectablePermissionGroupIds))"
                                        @change="$store.groupManagement.setGrantablePermissions(@json($permissionGroupIds), $event.target.checked)">
                                    Tout le groupe
                                </label>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @foreach($permissionGroup as $permission)
                                <?php
                                $permissionName = (string) $permission->name;
                                $permissionDescription = (string) ($permission->description ?? '');
                                ?>
                                <label
                                    x-show="$store.groupManagement.permissionMatches(@json($permissionGroupName), @json($permissionName), @json($permissionDescription))"
                                    class="group/permission relative flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 transition-colors hover:border-violet-300 hover:bg-violet-50/50 has-[:checked]:border-violet-400 has-[:checked]:bg-violet-50 dark:border-slate-700 dark:bg-slate-800 dark:hover:border-violet-500/50 dark:hover:bg-slate-800 dark:has-[:checked]:border-violet-500/60 dark:has-[:checked]:bg-violet-500/10">
                                    <input type="checkbox" :value="<?= (int) $permission->getKey() ?>"
                                        x-model.number="$store.groupManagement.selectedPermissions"
                                        :disabled="($store.groupManagement.isReservedPermission(<?= (int) $permission->getKey() ?>) && !$store.groupManagement.selectedPermissions.includes(<?= (int) $permission->getKey() ?>)) || (!$store.groupManagement.isInitialPermission(<?= (int) $permission->getKey() ?>) && !$store.groupManagement.canGrantPermission(<?= (int) $permission->getKey() ?>))"
                                        class="h-4 w-4 shrink-0 cursor-pointer rounded border-slate-300 text-violet-600 focus:ring-violet-500 disabled:cursor-not-allowed disabled:opacity-50">
                                    <span class="text-sm font-medium text-slate-800 dark:text-slate-100">
                                        <?= $escape($permissionName) ?>
                                    </span>
                                    <?php if (in_array((int) $permission->getKey(), $reservedGroupPermissionIds, true)): ?>
                                        <span
                                            class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
                                            Non attribuable à un groupe
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($permissionDescription !== ''): ?>
                                        <span
                                            class="pointer-events-none absolute bottom-full left-1/2 z-50 mb-2 w-max max-w-xs -translate-x-1/2 rounded-md bg-slate-900 px-2.5 py-1.5 text-xs text-white opacity-0 shadow-lg transition-opacity group-hover/permission:opacity-100 dark:bg-slate-700">
                                            <?= $escape($permissionDescription) ?>
                                        </span>
                                    <?php endif; ?>
                                </label>
                                @endforeach
                            </div>
                        </section>
                        @endforeach
                    </div>
                </div>
            </div>
        </x-container>
        <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
            <button type="button" @click="$store.groupManagement.permissionsOpen = false"
                class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">
                Fermer
            </button>
            <button type="button" @click="$store.groupManagement.savePermissions()"
                :disabled="$store.groupManagement.permissionsLoading || $store.groupManagement.permissionsSaving"
                class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-medium text-white hover:bg-violet-700 disabled:opacity-50">
                <span x-show="!$store.groupManagement.permissionsSaving">Enregistrer</span>
                <span x-show="$store.groupManagement.permissionsSaving"><i
                        class="fa-solid fa-spinner fa-spin mr-1"></i>Enregistrement…</span>
            </button>
        </div>

    </x-modal>

    <!-- ===================== Modal membres ===================== -->
    <x-modal id="group-members" title="Groupe: <strong x-text='$store.groupManagement.activeGroup?.name'></strong>"
        open="membersOpen" store="$store.groupManagement" size="xl">
        <x-container :reduiceable="false" size="xxl" title=" " class="my-1">
            <x-slot:actions>
                <x-input name="search" label="" type="text" placeholder="Ajouter un utilisateur…" :attributes="['x-model'=>'$store.groupManagement.userSearch',
                    '@input.debounce.300m'=>'$store.groupManagement.searchUsers()',]" />
                <x-button :passed="!$canSendNotification" :icon="['name' => 'notification',]"
                    parent_class="flex items-right my-3 px-3" label="Notifier" class="success" type="button"
                    click="$store.groupManagement.openNotification($store.groupManagement.activeGroup);" />
            </x-slot:actions>
            <x-slot:components class="my-1">
                <div class="max-h-40 space-y-1.5 overflow-y-auto"
                    x-show="$store.groupManagement.userResults.length > 0">
                    <p class="text-xs text-slate-500" x-text="$store.groupManagement.userSearchMessage"></p>
                    <template x-for="candidate in $store.groupManagement.userResults" :key="candidate.id">
                        <div
                            class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50/60 p-2 dark:border-slate-700 dark:bg-slate-900/40">
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-700 dark:bg-violet-500/10 dark:text-violet-300"
                                x-text="$store.groupManagement.initials(candidate.name)"></div>
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium text-slate-800 dark:text-slate-100"
                                    x-text="candidate.name"></div>
                                <div class="truncate text-xs text-slate-500" x-text="`@${candidate.username}`"></div>
                            </div>
                            <div class="flex gap-1">
                                <?php if ($canSetMember): ?>
                                    <button type="button" title="Ajouter comme membre"
                                        @click="$store.groupManagement.changeMembership(candidate, 'setMember')"
                                        class="cursor-pointer rounded-lg px-2.5 py-1.5 text-slate-700 hover:bg-slate-200 dark:text-slate-200 dark:hover:bg-slate-700">
                                        <i class="fa-solid fa-user-plus"></i>
                                    </button>
                                <?php endif; ?>
                                <?php if ($canSetAdmin && $isSuperAdmin): ?>
                                    <button type="button" title="Ajouter comme administrateur"
                                        @click="$store.groupManagement.changeMembership(candidate, 'setAdmin')"
                                        class="cursor-pointer rounded-lg px-2.5 py-1.5 text-indigo-700 hover:bg-indigo-100 dark:text-indigo-300 dark:hover:bg-indigo-500/10">
                                        <i class="fa-solid fa-user-shield"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </template>
                </div>
            </x-slot:components>
            <x-slot:components>
                <x-container stickyFooter :reduiceable="false" :scrollable="true" maxHeight="44vh" size="xxl">
                    <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                        <template x-for="member in $store.groupManagement.members" :key="member.id">
                            <li class="flex items-center gap-3 px-2 py-3">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-violet-100 text-sm font-semibold text-violet-700 dark:bg-violet-500/10 dark:text-violet-300"
                                    x-text="$store.groupManagement.initials(member.name)"></div>
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-medium text-slate-800 dark:text-slate-100"
                                        x-text="member.name"></div>
                                    <div class="truncate text-xs text-slate-500"
                                        x-text="`@${member.username} · ${member.app_role?.name || 'Sans rôle'}`"></div>
                                </div>

                                <!-- Rôle dans le groupe + promotion / rétrogradation -->
                                <span x-show="member.is_owner"
                                    class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
                                    <i class="fa-solid fa-crown text-[10px]"></i>Propriétaire
                                </span>
                                <?php if ($canSetAdmin || $canSetMember): ?>
                                    <div x-show="!member.is_owner" x-data="{ open: false, top: 0, left: 0 }"
                                        @click.outside="open = false" @scroll.window.capture="open = false">
                                        <button type="button" title="Changer le rôle dans le groupe"
                                            @click="const r = $el.getBoundingClientRect(); top = r.bottom + 4; left = r.left; open = !open"
                                            :class="member.role === 'admin' ? 'bg-indigo-100 text-indigo-800 ring-indigo-200 dark:bg-indigo-500/10 dark:text-indigo-300 dark:ring-indigo-500/30' : 'bg-slate-100 text-slate-700 ring-slate-200 dark:bg-slate-700 dark:text-slate-200 dark:ring-slate-600'"
                                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset">
                                            <span x-text="member.role === 'admin' ? 'Administrateur' : 'Membre'"></span>
                                            <i class="fa-solid fa-chevron-down text-[9px]"></i>
                                        </button>
                                        <div x-show="open" x-cloak x-transition.opacity
                                            :style="`top:${top}px;left:${left}px`"
                                            class="fixed z-[70] w-48 rounded-xl border border-slate-200 bg-white p-1 shadow-lg dark:border-slate-700 dark:bg-slate-800">
                                            <button type="button"
                                                :disabled="member.role === 'admin' || !($store.groupManagement.capabilities.superAdmin || Number(member.app_role?.level || 0) >= 80)"
                                                <?= $canSetAdmin ? '' : 'disabled' ?>
                                                @click="open = false; $store.groupManagement.changeMembership(member, 'setAdmin')"
                                                class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-50 dark:text-slate-200 dark:hover:bg-slate-700">
                                                Administrateur
                                                <i class="fa-solid fa-check text-xs text-indigo-600"
                                                    x-show="member.role === 'admin'"></i>
                                            </button>
                                            <button type="button" :disabled="member.role !== 'admin'" <?= $canSetMember ? '' : 'disabled' ?>
                                                @click="open = false; $store.groupManagement.changeMembership(member, 'setMember')"
                                                class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-50 dark:text-slate-200 dark:hover:bg-slate-700">
                                                Membre
                                                <i class="fa-solid fa-check text-xs text-indigo-600"
                                                    x-show="member.role !== 'admin'"></i>
                                            </button>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <span x-show="!member.is_owner"
                                        class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700 dark:bg-slate-700 dark:text-slate-200"
                                        x-text="member.role === 'admin' ? 'Administrateur' : 'Membre'"></span>
                                <?php endif; ?>

                                <!-- Quitter -->
                                <button type="button" title="Quitter le groupe"
                                    x-show="!member.is_owner && member.is_current_user && member.can_leave"
                                    @click="$store.groupManagement.leaveGroup(member)"
                                    class="cursor-pointer rounded-lg px-2.5 py-1.5 text-amber-700 hover:bg-amber-50 dark:text-amber-300 dark:hover:bg-amber-500/10">
                                    <i class="fa-solid fa-right-from-bracket"></i>
                                </button>

                                <!-- Liste d'actions (trois points) : transfert de propriété + retirer -->
                                <div x-show="!member.is_owner && (<?= $canSetMember ? 'true' : 'false' ?> || $store.groupManagement.canTransfer())"
                                    x-data="{ open: false, top: 0, left: 0 }" @click.outside="open = false"
                                    @scroll.window.capture="open = false">
                                    <button type="button" title="Plus d’actions"
                                        @click="const r = $el.getBoundingClientRect(); top = r.bottom + 4; left = r.right; open = !open"
                                        class="cursor-pointer rounded-lg px-2.5 py-1.5 text-slate-500 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </button>
                                    <div x-show="open" x-cloak x-transition.opacity
                                        :style="`top:${top}px;left:${left}px`"
                                        class="fixed z-[70] flex -translate-x-full gap-1 rounded-xl border border-slate-200 bg-white p-1 shadow-lg dark:border-slate-700 dark:bg-slate-800">
                                        <button type="button" title="Transférer la propriété"
                                            x-show="$store.groupManagement.canTransfer()"
                                            @click="open = false; $store.groupManagement.transferOwnership(member)"
                                            class="cursor-pointer rounded-lg px-2.5 py-1.5 text-violet-700 hover:bg-violet-50 dark:text-violet-300 dark:hover:bg-violet-500/10">
                                            <i class="fa-solid fa-right-left"></i>
                                        </button>
                                        <?php if ($canSetMember): ?>
                                            <button type="button" title="Retirer du groupe"
                                                @click="open = false; $store.groupManagement.changeMembership(member, 'removeMember')"
                                                class="cursor-pointer rounded-lg px-2.5 py-1.5 text-red-600 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-500/10">
                                                <i class="fa-solid fa-user-minus"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </li>
                        </template>
                        <li x-show="!$store.groupManagement.members.length"
                            class="px-3 py-8 text-center text-sm text-slate-500">
                            Aucun membre à afficher.
                        </li>
                    </ul>
                </x-container>
            </x-slot:components>
            <x-slot:footer>
                <!-- Pagination -->
                <x-pagination type="store" store="groupManagement" store-last-page-key="memberPages"
                    store-total-key="memberTotal" store-per-page-key="memberPage" :show-first-last="false"
                    :show-summary="true" color="blue" variant="chip" :show-labels="true" />
            </x-slot:footer>
        </x-container>
    </x-modal>

    <x-modal id="group-delete" title="Supprimer définitivement ?" open="deleteOpen" store="$store.groupManagement"
        size="sm">
        <div class="space-y-4">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                Choisissez ce qu’il adviendra des personnes du groupe
                <strong x-text="$store.groupManagement.deleteName"></strong>.
            </p>
            <label class="flex items-start gap-2 rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700">
                <input type="radio" name="delete-group-members" value="keep"
                    x-model="$store.groupManagement.deleteMembersMode" class="mt-1">
                <span>Supprimer le groupe et ses adhésions, mais conserver les comptes des membres.</span>
            </label>
            <?php if ($canDeleteUsers): ?>
                <label class="flex items-start gap-2 rounded-lg border border-red-200 p-3 text-sm dark:border-red-900">
                    <input type="radio" name="delete-group-members" value="accounts"
                        x-model="$store.groupManagement.deleteMembersMode" class="mt-1">
                    <span>
                        Supprimer aussi définitivement les comptes membres de niveau inférieur au vôtre
                        (sauf votre propre compte). Cette option nécessite <code>users.delete</code>.
                    </span>
                </label>
            <?php endif; ?>
            <p class="text-xs text-red-600 dark:text-red-300">
                La suppression du groupe est irréversible. Les comptes supprimés ne pourront pas être récupérés.
            </p>
            <div class="flex justify-end gap-2">
                <button type="button" @click="$store.groupManagement.deleteOpen = false"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">
                    Annuler
                </button>
                <button type="button" @click="$store.groupManagement.deleteGroup()"
                    :disabled="$store.groupManagement.submitting"
                    class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50">
                    Supprimer définitivement
                </button>
            </div>
        </div>
    </x-modal>

    <x-modal id="group-notification" title="Notifier les membres" open="notificationOpen" store="$store.groupManagement"
        size="md">
        <form id="group-notification-form" class="space-y-4"
            @submit.prevent="$store.groupManagement.sendNotification()">
            <p class="text-sm text-slate-600 dark:text-slate-300">
                La notification sera envoyée aux membres actifs de <strong
                    x-text="$store.groupManagement.activeGroup?.name"></strong>.
            </p>
            <label class="flex flex-col gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                Titre
                <input required maxlength="150" x-model="$store.groupManagement.notification.title"
                    class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-600 dark:bg-gray-700">
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                Message
                <textarea required maxlength="5000" rows="4" x-model="$store.groupManagement.notification.message"
                    class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-600 dark:bg-gray-700"></textarea>
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" @click="$store.groupManagement.notificationOpen = false"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">Annuler</button>
                <button type="submit" :disabled="$store.groupManagement.submitting"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white disabled:opacity-50">
                    <i class="fa-solid fa-paper-plane mr-1"></i> Envoyer
                </button>
            </div>
        </form>
    </x-modal>

    <x-modal id="group-invites" title="Invitations et demandes d’adhésion" open="isOpen" store="$store.groupInvitations" size="xl">
        <div x-data="{ get s() { return $store.groupInvitations } }" class="space-y-4">

            <!-- ═════════ Onglets ═════════ -->
            <div class="flex items-center justify-between gap-2 border-b border-slate-200 dark:border-slate-700">
                <div class="-mb-px flex gap-1" role="tablist">
                    <template x-for="t in [
                    { id: 'requests', label: 'Demandes', icon: 'fa-user-clock', badge: 'bg-indigo-600' },
                    { id: 'invitations', label: 'Liens', icon: 'fa-link', badge: 'bg-violet-600' }
                ]" :key="t.id">
                        <button type="button" role="tab" @click="s.switchTab(t.id)"
                            :aria-selected="(s.tab === t.id).toString()"
                            class="flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            :class="s.tab === t.id
                            ? 'border-indigo-600 text-indigo-700 dark:border-indigo-400 dark:text-indigo-300'
                            : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'">
                            <i class="fa-solid text-xs" :class="t.icon"></i>
                            <span x-text="t.label"></span>
                            <span x-show="s.counts[t.id] > 0"
                                class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white"
                                :class="t.badge" x-text="s.counts[t.id]"></span>
                        </button>
                    </template>
                </div>
                <button type="button" @click="s.refresh()" title="Actualiser" aria-label="Actualiser"
                    class="mb-1 flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                    <i class="fa-solid fa-rotate" :class="s.loading ? 'fa-spin' : ''"></i>
                </button>
            </div>

            <!-- ═════════ Lien tout juste créé (affiché une seule fois) ═════════ -->
            <div x-show="s.createdLink" x-cloak x-transition.opacity
                class="rounded-2xl bg-emerald-50 p-4 ring-1 ring-inset ring-emerald-200 dark:bg-emerald-500/10 dark:ring-emerald-500/30 sm:p-5">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
                    <div class="flex min-w-0 flex-1 flex-col gap-3">
                        <p class="flex items-start gap-2 text-sm font-semibold text-emerald-900 dark:text-emerald-200">
                            <i class="fa-solid fa-circle-check mt-0.5"></i>
                            <span>Lien créé. Copiez-le ou partagez son code QR maintenant.</span>
                        </p>
                        <div class="flex gap-2">
                            <input type="text" readonly :value="s.createdLink" @focus="$el.select()" aria-label="Lien d’invitation"
                                class="min-w-0 flex-1 rounded-lg border border-emerald-200 bg-white px-3 py-2 font-mono text-xs text-slate-800 dark:border-emerald-500/30 dark:bg-slate-900 dark:text-slate-100">
                            <button type="button" @click="s.copy(s.createdLink)"
                                class="inline-flex shrink-0 items-center gap-2 rounded-lg bg-emerald-600 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-700">
                                <i class="fa-solid" :class="s.copied ? 'fa-check' : 'fa-copy'"></i>
                                <span x-text="s.copied ? 'Copié' : 'Copier'"></span>
                            </button>
                        </div>
                        <div class="flex items-center justify-between gap-2 text-xs text-emerald-800 dark:text-emerald-300">
                            <span x-text="'Expire ' + s.relative(s.createdExpiry)"></span>
                            <button type="button" @click="s.createdLink = null; s.createdQrCode = null"
                                class="font-medium underline-offset-2 hover:underline">Masquer</button>
                        </div>
                    </div>
                    <div x-show="s.createdQrCode || s.qrDownloaded" class="flex shrink-0 items-center gap-3 rounded-xl border border-emerald-200 bg-white p-3 dark:border-emerald-500/30 dark:bg-slate-900">
                        <img x-show="s.createdQrCode" :src="s.createdQrCode" alt="Code QR du lien d’invitation"
                            class="h-24 w-24 rounded-lg bg-white p-1">
                        <div class="flex flex-col gap-2">
                            <button type="button" x-show="s.createdQrCode" @click="s.downloadQrCode()"
                                class="inline-flex items-center justify-center gap-2 rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-700 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                <i class="fa-solid fa-download"></i>
                                Télécharger le QR
                            </button>
                            <span x-show="s.qrDownloaded" class="text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                <i class="fa-solid fa-check mr-1"></i> QR téléchargé
                            </span>
                            <span x-show="s.createdQrCode" class="max-w-32 text-[10px] leading-4 text-slate-500 dark:text-slate-400">
                                Téléchargement disponible une seule fois. Le QR n’est pas stocké sur le serveur.
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ═════════ Barre de filtres ═════════ -->
            <div class="flex flex-wrap items-center gap-2">
                <select x-show="s.availableGroups.length > 1" x-model="s.filters.group_id"
                    @change="s.setGroup($event.target.value)" aria-label="Groupe"
                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                    <option value="all">Tous les groupes</option>
                    <template x-for="g in s.availableGroups" :key="g.id">
                        <option :value="String(g.id)" x-text="g.name"></option>
                    </template>
                </select>

                <div class="relative min-w-[180px] flex-1">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400"></i>
                    <input type="search" x-model="s.filters.q" @input.debounce.300ms="s.applyFilters()"
                        placeholder="Rechercher…" aria-label="Rechercher"
                        class="w-full rounded-lg border border-slate-300 bg-white py-1.5 pl-8 pr-3 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                </div>

                <select x-model="s.filters.status" @change="s.applyFilters()" aria-label="Statut"
                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                    <template x-for="opt in s.statusOptions" :key="opt.value">
                        <option :value="opt.value" x-text="opt.label" :selected="opt.value === s.filters.status"></option>
                    </template>
                </select>

                <button type="button" x-show="s.tab === 'invitations'" @click="s.toggleForm()"
                    class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-3.5 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                    <i class="fa-solid" :class="s.formOpen ? 'fa-xmark' : 'fa-plus'"></i>
                    <span x-text="s.formOpen ? 'Fermer' : 'Nouveau lien'"></span>
                </button>
            </div>

            <!-- ═════════ Formulaire de création ═════════ -->
            <div x-show="s.formOpen && s.tab === 'invitations'" x-cloak x-transition.opacity
                class="space-y-3 rounded-xl bg-slate-50 p-4 ring-1 ring-inset ring-slate-200 dark:bg-slate-800/60 dark:ring-slate-700">
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                        Type d’invitation
                        <select x-model="s.form.account_type"
                            @change="if (s.form.account_type === 'create_account') s.loadCreationRoles()"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                            <option value="create_account">Créer un compte membre</option>
                            <option value="existing">Compte déjà existant</option>
                        </select>
                    </label>
                    <div x-show="s.form.account_type === 'create_account'"
                        class="flex flex-col justify-end rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
                        <span class="font-semibold">Compte membre</span>
                        <span>Aucun droit administratif</span>
                    </div>
                    <label x-show="s.scope === 'all'"
                        class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300 sm:col-span-3">
                        Groupe
                        <select x-model="s.form.group_id" required
                            class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                            <option value="">Choisir un groupe…</option>
                            <template x-for="g in s.availableGroups" :key="g.id">
                                <option :value="String(g.id)" x-text="g.name"></option>
                            </template>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300 sm:col-span-3">
                        Nom du lien (facultatif)
                        <input type="text" maxlength="100" x-model="s.form.label" placeholder="Ex. : Promo 2026, équipe marketing…"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                        Durée de validité
                        <select x-model.number="s.form.ttl_minutes"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                            <template x-for="p in s.ttlPresets" :key="p.value">
                                <option :value="p.value" x-text="p.label" :selected="p.value === s.form.ttl_minutes"></option>
                            </template>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                        Utilisations max.
                        <input type="number" min="1" step="1" x-model="s.form.max_uses"
                            :required="s.form.account_type === 'create_account'"
                            :placeholder="s.form.account_type === 'create_account' ? 'Obligatoire' : 'Illimité'"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                    </label>
                    <div class="flex items-end text-xs text-slate-500 dark:text-slate-400">
                        <span x-show="s.form.account_type === 'existing'"
                            x-text="s.form.emails.trim() ? 'Lien réservé aux adresses listées.' : 'Lien pour les comptes déjà existants.'"></span>
                        <span x-show="s.form.account_type === 'create_account'">Le lien permet de créer un compte avec le rôle choisi et expire après le nombre d’utilisations indiqué. La restriction par e-mail est réservée aux comptes existants.</span>
                    </div>
                    <label x-show="s.form.account_type === 'existing'"
                        class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300 sm:col-span-3">
                        Restreindre à des e-mails (facultatif)
                        <textarea rows="2" x-model="s.form.emails" placeholder="Une adresse par ligne, ou séparées par des virgules"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/15 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"></textarea>
                    </label>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="s.formOpen = false"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">Annuler</button>
                    <button @click="s.create()" :disabled="s.creating"
                        class="inline-flex items-center gap-2 rounded-lg bg-violet-600 px-4 py-2 text-sm font-medium text-white hover:bg-violet-700 disabled:opacity-50">
                        <i class="fa-solid" :class="s.creating ? 'fa-circle-notch fa-spin' : 'fa-link'"></i>
                        Générer le lien
                    </button>
                </div>
            </div>

            <!-- ═════════ Barre de sélection ═════════ -->
            <div x-show="s.currentRows.length > 0" class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 dark:text-slate-400">
                <span><span x-text="s.selected.length"></span> sélectionné(s) sur <span x-text="s.total"></span></span>
                <div class="flex items-center gap-2">
                    <button type="button" @click="s.toggleAll()"
                        class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
                        <i class="fa-solid fa-check-double mr-1"></i>
                        <span x-text="s.allSelected ? 'Tout désélectionner' : 'Tout sélectionner (page)'"></span>
                    </button>
                    <button type="button" x-show="s.selected.length > 0" @click="s.bulkDelete()" :disabled="s.busyId !== null"
                        class="rounded-lg bg-red-600 px-2.5 py-1.5 font-semibold text-white hover:bg-red-700 disabled:opacity-50">
                        <i class="fa-solid fa-trash mr-1"></i>Supprimer (<span x-text="s.selected.length"></span>)
                    </button>
                </div>
            </div>

            <!-- ═════════ Chargement / vide ═════════ -->
            <p x-show="s.loading && !s.currentRows.length"
                class="flex items-center justify-center gap-2 py-10 text-sm text-slate-500">
                <i class="fa-solid fa-circle-notch fa-spin"></i> Chargement…
            </p>
            <div x-show="!s.loading && !s.currentRows.length" class="px-4 py-10 text-center">
                <i class="fa-solid mb-3 text-3xl text-slate-300 dark:text-slate-600"
                    :class="s.tab === 'requests' ? 'fa-inbox' : 'fa-link-slash'"></i>
                <p class="text-sm text-slate-500 dark:text-slate-400"
                    x-text="s.tab === 'requests' ? 'Aucune demande d’adhésion pour ce filtre.' : 'Aucun lien d’invitation pour ce filtre.'"></p>
            </div>

            <!-- ═════════ DEMANDES ═════════ -->
            <div x-show="s.tab === 'requests' && s.requests.length > 0" class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
                <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-700">
                    <thead class="bg-slate-50 text-left text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <tr>
                            <th class="w-10 px-3 py-2">
                                <input type="checkbox" :checked="s.allSelected" @change="s.toggleAll()" aria-label="Tout sélectionner"
                                    class="rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                            </th>
                            <th class="px-3 py-2">Demandeur</th>
                            <th x-show="s.scope === 'all'" class="px-3 py-2">Groupe</th>
                            <th class="px-3 py-2">Message</th>
                            <th class="px-3 py-2">Statut</th>
                            <th class="px-3 py-2">Date</th>
                            <th class="px-3 py-2 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-for="r in s.requests" :key="r.id">
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="px-3 py-2">
                                    <input type="checkbox" :checked="s.isSelected(r.id)" @change="s.toggleRow(r.id)"
                                        class="rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                                </td>
                                <td class="px-3 py-2">
                                    <div class="flex items-center gap-2">
                                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-gradient-to-br from-indigo-500 to-violet-500 text-xs font-semibold uppercase text-white"
                                            x-text="(r.name || '?').charAt(0)"></span>
                                        <span class="font-medium text-slate-900 dark:text-slate-100"
                                            x-text="r.name || ('Utilisateur n° ' + r.user_id)"></span>
                                    </div>
                                </td>
                                <td x-show="s.scope === 'all'" class="px-3 py-2">
                                    <span class="inline-flex rounded-full bg-violet-50 px-2 py-0.5 text-xs font-medium text-violet-700 dark:bg-violet-500/10 dark:text-violet-300"
                                        x-text="r.group_name || ('Groupe n° ' + r.group_id)"></span>
                                </td>
                                <td class="max-w-xs px-3 py-2">
                                    <div class="truncate text-slate-600 dark:text-slate-300" :title="r.message" x-text="r.message || '—'"></div>
                                </td>
                                <td class="px-3 py-2">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="s.statusMeta(r.status).badge" x-text="s.statusLabel(r.status)"></span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-xs text-slate-500 dark:text-slate-400"
                                    x-text="s.relative(r.created_at, true)" :title="s.formatDate(r.created_at)"></td>
                                <td class="px-3 py-2">
                                    <div class="flex justify-end gap-1">
                                        <template x-if="r.status === 'pending'">
                                            <div class="flex gap-1">
                                                <button type="button" @click="s.review(r, 'approve')" :disabled="s.busyId !== null"
                                                    title="Accepter" aria-label="Accepter"
                                                    class="flex h-8 w-8 items-center justify-center rounded-lg text-emerald-600 hover:bg-emerald-50 disabled:opacity-50 dark:text-emerald-300 dark:hover:bg-emerald-500/10">
                                                    <i class="fa-solid" :class="s.busyId === 'r' + r.id ? 'fa-circle-notch fa-spin' : 'fa-check'"></i>
                                                </button>
                                                <button type="button" @click="s.review(r, 'reject')" :disabled="s.busyId !== null"
                                                    title="Refuser" aria-label="Refuser"
                                                    class="flex h-8 w-8 items-center justify-center rounded-lg text-amber-600 hover:bg-amber-50 disabled:opacity-50 dark:text-amber-300 dark:hover:bg-amber-500/10">
                                                    <i class="fa-solid fa-xmark"></i>
                                                </button>
                                            </div>
                                        </template>
                                        <button type="button" @click="s.deleteOne('request', r)" :disabled="s.busyId !== null"
                                            title="Supprimer" aria-label="Supprimer"
                                            class="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50 disabled:opacity-50 dark:text-red-300 dark:hover:bg-red-500/10">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <!-- ═════════ LIENS ═════════ -->
            <div x-show="s.tab === 'invitations' && s.invitations.length > 0" class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <tr>
                            <th class="w-10 px-3 py-2">
                                <input type="checkbox" :checked="s.allSelected" @change="s.toggleAll()" aria-label="Tout sélectionner"
                                    class="rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                            </th>
                            <th x-show="s.scope === 'all'" class="px-3 py-2">Groupe</th>
                            <th class="px-3 py-2">Lien</th>
                            <th class="px-3 py-2">Statut</th>
                            <th class="px-3 py-2">Utilisations</th>
                            <th class="px-3 py-2">Expiration</th>
                            <th class="px-3 py-2 text-right">Actions</th>
                        </tr>
                    </thead>

                    <!-- Un <tbody> par lien : ligne principale + ligne de détails -->
                    <template x-for="i in s.invitations" :key="i.id">
                        <tbody class="border-t border-slate-100 dark:border-slate-800">
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="px-3 py-2">
                                    <input type="checkbox" :checked="s.isSelected(i.id)" @change="s.toggleRow(i.id)"
                                        class="rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                                </td>
                                <td x-show="s.scope === 'all'" class="px-3 py-2">
                                    <span class="inline-flex rounded-full bg-violet-50 px-2 py-0.5 text-xs font-medium text-violet-700 dark:bg-violet-500/10 dark:text-violet-300"
                                        x-text="i.group_name || ('Groupe n° ' + i.group_id)"></span>
                                </td>
                                <td class="px-3 py-2">
                                    <div class="flex items-center gap-2">
                                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full" :class="s.statusMeta(i.status).icon_class">
                                            <i class="fa-solid text-xs" :class="s.statusMeta(i.status).icon"></i>
                                        </span>
                                        <div class="min-w-0">
                                            <div class="truncate font-medium text-slate-900 dark:text-slate-100"
                                                x-text="i.label || ('Lien n° ' + i.id)"></div>
                                            <div x-show="i.restricted" class="text-xs text-amber-700 dark:text-amber-300">
                                                <i class="fa-solid fa-lock text-[10px]"></i>
                                                <span x-text="i.emails.length + ' e-mail(s)'"></span>
                                            </div>
                                            <div x-show="i.registration_role" class="text-xs text-indigo-700 dark:text-indigo-300"
                                                x-text="'Création de compte · ' + i.registration_role"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="s.statusMeta(i.status).badge" x-text="s.statusLabel(i.status)"></span>
                                </td>
                                <td class="min-w-[110px] px-3 py-2 text-slate-600 dark:text-slate-300">
                                    <span x-text="i.max_uses === null ? (i.uses_count + ' utilisation(s)') : (i.uses_count + ' / ' + i.max_uses)"></span>
                                    <div x-show="i.max_uses !== null" class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"
                                        role="progressbar" :aria-valuenow="i.uses_count" aria-valuemin="0" :aria-valuemax="i.max_uses">
                                        <div class="h-full rounded-full transition-all"
                                            :class="i.uses_count >= i.max_uses ? 'bg-amber-500' : 'bg-indigo-500'"
                                            :style="`width:${s.usagePercent(i)}%`"></div>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-xs text-slate-500 dark:text-slate-400"
                                    x-text="s.relative(i.expires_at)" :title="s.formatDate(i.expires_at)"></td>
                                <td class="px-3 py-2">
                                    <div class="flex justify-end gap-0.5">
                                        <button type="button" @click="s.toggleDetails(i)" title="Détails" aria-label="Détails"
                                            :aria-expanded="(s.expandedId === i.id).toString()"
                                            class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                                            <i class="fa-solid" :class="s.expandedId === i.id ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                                        </button>
                                        <button type="button" @click="s.duplicate(i)" title="Réutiliser ces réglages" aria-label="Réutiliser ces réglages"
                                            class="flex h-8 w-8 items-center justify-center rounded-lg text-indigo-600 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-500/10">
                                            <i class="fa-regular fa-clone"></i>
                                        </button>
                                        <button type="button" x-show="i.status === 'active'" @click="s.revoke(i)" :disabled="s.busyId !== null"
                                            title="Révoquer" aria-label="Révoquer"
                                            class="flex h-8 w-8 items-center justify-center rounded-lg text-amber-600 hover:bg-amber-50 disabled:opacity-50 dark:text-amber-300 dark:hover:bg-amber-500/10">
                                            <i class="fa-solid" :class="s.busyId === 'i' + i.id ? 'fa-circle-notch fa-spin' : 'fa-ban'"></i>
                                        </button>
                                        <button type="button" @click="s.deleteOne('invitation', i)" :disabled="s.busyId !== null"
                                            title="Supprimer" aria-label="Supprimer"
                                            class="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50 disabled:opacity-50 dark:text-red-300 dark:hover:bg-red-500/10">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Détails -->
                            <tr x-show="s.expandedId === i.id" x-cloak class="bg-slate-50/60 dark:bg-slate-800/30">
                                <td colspan="7" class="px-4 py-3">
                                    <dl class="grid gap-2 text-xs sm:grid-cols-3">
                                        <div>
                                            <dt class="text-slate-500 dark:text-slate-400">Créé le</dt>
                                            <dd class="text-slate-800 dark:text-slate-100" x-text="s.formatDate(i.created_at)"></dd>
                                        </div>
                                        <div>
                                            <dt class="text-slate-500 dark:text-slate-400">Expire le</dt>
                                            <dd class="text-slate-800 dark:text-slate-100" x-text="s.formatDate(i.expires_at)"></dd>
                                        </div>
                                        <div>
                                            <dt class="text-slate-500 dark:text-slate-400">Accès</dt>
                                            <dd class="text-slate-800 dark:text-slate-100"
                                                x-text="i.restricted ? 'Adresses autorisées uniquement' : 'Toute personne connectée'"></dd>
                                        </div>
                                        <div x-show="i.restricted" class="sm:col-span-3">
                                            <dt class="mb-1 text-slate-500 dark:text-slate-400">Adresses autorisées</dt>
                                            <dd class="flex flex-wrap gap-1.5">
                                                <template x-for="mail in i.emails" :key="mail">
                                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-700 dark:bg-slate-800 dark:text-slate-200" x-text="mail"></span>
                                                </template>
                                            </dd>
                                        </div>
                                    </dl>
                                    <p class="mt-2 text-[11px] text-slate-400 dark:text-slate-500">
                                        Le lien en clair n’est jamais conservé : pour en obtenir un nouveau, générez-en un autre.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </template>
                </table>
            </div>

            <!-- ═════════ Pagination ═════════ -->
            <div x-show="s.total > 0" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-3 dark:border-slate-700">
                <div class="text-xs text-slate-500 dark:text-slate-400">
                    Page <span x-text="s.page"></span> / <span x-text="s.lastPage"></span>
                    — <span x-text="s.total"></span> élément(s)
                </div>
                <div class="flex items-center gap-1">
                    <button type="button" @click="s.goTo(1)" :disabled="s.page <= 1" aria-label="Première page"
                        class="rounded border border-slate-300 px-2 py-1 text-xs disabled:opacity-40 dark:border-slate-600 dark:text-slate-200"><i class="fa-solid fa-angles-left"></i></button>
                    <button type="button" @click="s.goTo(s.page - 1)" :disabled="s.page <= 1" aria-label="Page précédente"
                        class="rounded border border-slate-300 px-2 py-1 text-xs disabled:opacity-40 dark:border-slate-600 dark:text-slate-200"><i class="fa-solid fa-angle-left"></i></button>
                    <select x-model.number="s.perPage" @change="s.applyFilters()" aria-label="Éléments par page"
                        class="rounded border border-slate-300 bg-white px-2 py-1 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                        <option value="10">10 / page</option>
                        <option value="25">25 / page</option>
                        <option value="50">50 / page</option>
                        <option value="100">100 / page</option>
                    </select>
                    <button type="button" @click="s.goTo(s.page + 1)" :disabled="s.page >= s.lastPage" aria-label="Page suivante"
                        class="rounded border border-slate-300 px-2 py-1 text-xs disabled:opacity-40 dark:border-slate-600 dark:text-slate-200"><i class="fa-solid fa-angle-right"></i></button>
                    <button type="button" @click="s.goTo(s.lastPage)" :disabled="s.page >= s.lastPage" aria-label="Dernière page"
                        class="rounded border border-slate-300 px-2 py-1 text-xs disabled:opacity-40 dark:border-slate-600 dark:text-slate-200"><i class="fa-solid fa-angles-right"></i></button>
                </div>
            </div>
        </div>
    </x-modal>
</section>