@cdn('scripts','/dashboard/assets/scripts/roles-management.js')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeJson = static fn(mixed $value): string => htmlspecialchars(
    json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$selectablePermissionIds = array_values(array_diff($allPermissionIds, $reservedPermissionIds));
?>
<section x-cloak x-data x-init="$store.roleManagement.initialize($el)" data-roles="<?= $safeJson($roles) ?>"
    data-reserved-permission-ids="<?= $safeJson($reservedPermissionIds) ?>" data-csrf="<?= $escape($csrf_token) ?>"
    class="mx-auto max-w-7xl space-y-5 px-2 pb-6 sm:px-4 lg:px-6">
    <x-alert variant="info"
        message="Les rôles système sont protégés. Les permissions du rôle super-admin sont toujours complètes et ne peuvent pas être personnalisées." />
    <x-container :reduiceable="false" size="xxl" title="Gestion des rôles" class="my-1">
        <x-slot:actions>
            <span class="text-sm text-slate-500 dark:text-slate-400">
                <span x-text="$store.roleManagement.list.length"></span> rôle(s)
                <i x-show="$store.roleManagement.loading" class="fa-solid fa-spinner fa-spin ml-1"
                    aria-label="Chargement"></i>
            </span>
            <x-button :passed="!in_array('roles.create',$admin_permissions)" label="Nouveau rôle"
                class="cursor-pointer rounded px-2 py-1 text-violet-700 hover:bg-violet-50 dark:text-violet-300 dark:hover:bg-violet-500/10"
                type="button" click="$store.roleManagement.openNew()" :icon="['name' => 'add']" />
        </x-slot:actions>
        <x-slot:components>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-700">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-900 dark:text-slate-400">
                        <tr>
                            <th class="px-4 py-3">Rôle</th>
                            <th class="px-4 py-3">Niveau</th>
                            <th class="px-4 py-3">Utilisateurs</th>
                            <th class="px-4 py-3">Permissions</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white dark:divide-slate-700 dark:bg-slate-800">
                        <template x-for="role in $store.roleManagement.list" :key="role.id">
                            <tr class="transition-colors hover:bg-slate-50 dark:hover:bg-slate-700/50">
                                <td class="max-w-xl px-4 py-3">
                                    <div
                                        class="flex flex-wrap items-center gap-2 font-semibold text-slate-900 dark:text-white">
                                        <span x-text="role.name"></span>
                                        <span x-show="role.protected"
                                            class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-medium text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">Système</span>
                                    </div>
                                    <code class="text-xs text-slate-500 dark:text-slate-400" x-text="role.slug"></code>
                                    <p class="mt-1 truncate text-slate-500 dark:text-slate-400"
                                        x-text="role.description || 'Aucune description'"></p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span
                                        class="rounded-full bg-slate-100 px-2 py-1 text-xs font-medium text-slate-700 dark:bg-slate-700 dark:text-slate-200"
                                        x-text="role.level"></span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-300"
                                    x-text="role.user_count"></td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-300">
                                    <span
                                        x-text="role.permissions_locked ? 'Toutes (système)' : role.permission_count"></span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">

                                    <x-button :passed="!in_array('roles.update',$admin_permissions)" title="Permissions"
                                        label=""
                                        class="cursor-pointer rounded px-2 py-1 text-violet-700 hover:bg-violet-50 dark:text-violet-300 dark:hover:bg-violet-500/10"
                                        type="button" click="$store.roleManagement.openPermissions(role)"
                                        :icon="['name' => 'shield']" />

                                    <x-button :passed="!in_array('roles.update',$admin_permissions)" title="Modifier"
                                        label=""
                                        class="cursor-pointer rounded px-2 py-1 text-indigo-600 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-500/10"
                                        type="button" click="$store.roleManagement.openEdit(role)"
                                        :icon="['name' => 'edit']" />

                                    <x-button :passed="!in_array('roles.delete',$admin_permissions)"
                                        :attributes="['x-show'=>'!role.protected']" title="Supprimer" label=""
                                        class="cursor-pointer rounded px-2 py-1 text-red-600 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-500/10"
                                        type="button" click="$store.roleManagement.confirmDelete(role)"
                                        :icon="['name' => 'delete']" />
                                    <span x-show="role.protected"
                                        class="px-2 py-1 text-xs text-slate-400">Protégé</span>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="$store.roleManagement.list.length === 0 && !$store.roleManagement.loading">
                            <td colspan="5" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                Aucun rôle n’est configuré.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </x-slot:components>
    </x-container>

    <x-modal id="role-editor" title="Rôle" open="editorOpen" store="$store.roleManagement" size="md">
        <form id="role-editor-form" class="space-y-4" @submit.prevent="$store.roleManagement.save()">
            <label class="flex flex-col gap-1 text-sm font-medium text-slate-700 dark:text-slate-200">
                Nom
                <input required maxlength="100" x-model="$store.roleManagement.form.name"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-600 dark:bg-slate-700">
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium text-slate-700 dark:text-slate-200">
                Identifiant (slug)
                <input required maxlength="100" pattern="[a-z][a-z0-9\-]*"
                    :readonly="$store.roleManagement.form.id !== null" x-model="$store.roleManagement.form.slug"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 read-only:bg-slate-100 dark:border-slate-600 dark:bg-slate-700 dark:read-only:bg-slate-800">
                <span class="text-xs font-normal text-slate-500">Stable une fois le rôle créé; minuscules, chiffres et
                    tirets.</span>
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium text-slate-700 dark:text-slate-200">
                Description
                <textarea maxlength="500" rows="3" x-model="$store.roleManagement.form.description"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-600 dark:bg-slate-700"></textarea>
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium text-slate-700 dark:text-slate-200">
                Niveau hiérarchique
                <input type="number" required min="0" max="100" :readonly="$store.roleManagement.form.protected"
                    x-model.number="$store.roleManagement.form.level"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 read-only:bg-slate-100 dark:border-slate-600 dark:bg-slate-700 dark:read-only:bg-slate-800">
                <span class="text-xs font-normal text-slate-500">Les rôles personnalisés utilisent un niveau de 0 à 99.
                    Les niveaux système sont réservés.</span>
            </label>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                <button type="button" @click="$store.roleManagement.closeEditor()"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">Annuler</button>
                <button type="submit" :disabled="$store.roleManagement.submitting"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50">
                    <span x-show="!$store.roleManagement.submitting"
                        x-text="$store.roleManagement.form.id ? 'Enregistrer' : 'Créer le rôle'"></span>
                    <span x-show="$store.roleManagement.submitting"><i
                            class="fa-solid fa-spinner fa-spin mr-1"></i>Enregistrement…</span>
                </button>
            </div>
        </form>
    </x-modal>

    <x-modal id="role-permissions" title="Permissions du rôle" open="permissionsOpen" store="$store.roleManagement"
        size="xxl" :closable="true">
        <div class="space-y-4">
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Configuration des permissions accordées au rôle
                <strong x-text="$store.roleManagement.permissionRole?.name"></strong>.
            </p>
            <x-alert variant="warning"
                message="Les permissions marquées comme réservées ne peuvent pas être attribuées à un rôle." />
            <div x-show="$store.roleManagement.permissionLocked"
                class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                Le rôle super-admin dispose toujours de toutes les permissions. Ce comportement système ne peut pas être
                modifié.
            </div>
            <div x-show="$store.roleManagement.permissionsLoading" class="py-8 text-center text-sm text-slate-500">
                <i class="fa-solid fa-spinner fa-spin mr-2"></i>Chargement des permissions…
            </div>
            <div x-show="!$store.roleManagement.permissionsLoading" class="space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <input type="search" x-model="$store.roleManagement.permissionSearch"
                        placeholder="Nom, description ou catégorie…"
                        class="min-w-56 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-700">
                    <button type="button" :disabled="$store.roleManagement.permissionLocked"
                        @click="$store.roleManagement.setPermissions(@json($selectablePermissionIds), true)"
                        class="rounded-lg border border-blue-200 px-3 py-2 text-sm font-medium text-blue-700 hover:bg-blue-50 disabled:opacity-50 dark:border-blue-800 dark:text-blue-300 dark:hover:bg-blue-900/30">
                        Tout sélectionner (hors permissions réservées)
                    </button>
                    <button type="button" :disabled="$store.roleManagement.permissionLocked"
                        @click="$store.roleManagement.setPermissions(@json($allPermissionIds), false)"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700">
                        Tout désélectionner
                    </button>
                    <button type="button"
                        :disabled="$store.roleManagement.permissionLocked || $store.roleManagement.permissionsMatchInitial()"
                        @click="$store.roleManagement.resetPermissions()"
                        class="rounded-lg border border-amber-200 px-3 py-2 text-sm font-medium text-amber-700 disabled:opacity-50 dark:border-amber-800 dark:text-amber-300">
                        Réinitialiser
                    </button>
                </div>
                <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                    <label class="flex cursor-pointer items-center gap-2">
                        <input type="checkbox" :disabled="$store.roleManagement.permissionLocked"
                            :checked="$store.roleManagement.permsAllSelected(@json($selectablePermissionIds))"
                            x-effect="$el.indeterminate = $store.roleManagement.permsSomeSelected(@json($selectablePermissionIds))"
                            @change="$store.roleManagement.setPermissions($event.target.checked ? @json($selectablePermissionIds) : @json($allPermissionIds), $event.target.checked)">
                        Toutes les permissions
                    </label>
                    <span><span x-text="$store.roleManagement.selectedPermissions.length"></span> /
                        <?= count($selectablePermissionIds) ?> sélectionnable(s)</span>
                </div>
                <div class="max-h-[55vh] space-y-2 overflow-y-auto pr-1">
                    @foreach($permissions as $groupName => $permissionGroup)
                    <?php
                    $groupIds = array_map(
                        static fn($permission): int => (int) $permission->getKey(),
                        $permissionGroup
                    );
                    $selectableGroupIds = array_values(array_diff($groupIds, $reservedPermissionIds));
                    $searchItems = array_map(
                        static fn($permission): array => [
                            'name' => (string) $permission->getName(),
                            'description' => (string) ($permission->getAttribute('description') ?? ''),
                        ],
                        $permissionGroup
                    );
                    ?>
                    <section
                        x-show="$store.roleManagement.permissionGroupMatches(@json($groupName), @json($searchItems))"
                        class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                        <div class="mb-3 flex items-center justify-between gap-2">
                            <h3
                                class="text-sm font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                <?= $escape($groupName) ?>
                            </h3>
                            <label
                                class="flex cursor-pointer items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                                <input type="checkbox" :disabled="$store.roleManagement.permissionLocked"
                                    :checked="$store.roleManagement.permsAllSelected(@json($selectableGroupIds))"
                                    x-effect="$el.indeterminate = $store.roleManagement.permsSomeSelected(@json($selectableGroupIds))"
                                    @change="$store.roleManagement.setPermissions(@json($groupIds), $event.target.checked)">
                                Tout le groupe
                            </label>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @foreach($permissionGroup as $permission)
                            <?php
                            $permissionName = (string) $permission->getName();
                            $permissionDescription = (string) ($permission->getAttribute('description') ?? '');
                            ?>
                            <label
                                x-show="$store.roleManagement.permissionMatches(@json($groupName), @json($permissionName), @json($permissionDescription))"
                                class="group/permission relative flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 transition-colors hover:border-violet-300 hover:bg-violet-50/50 has-[:checked]:border-violet-400 has-[:checked]:bg-violet-50 dark:border-slate-700 dark:bg-slate-800 dark:has-[:checked]:border-violet-500/60 dark:has-[:checked]:bg-violet-500/10">
                                <input type="checkbox" value="<?= (int) $permission->getKey() ?>"
                                    x-model.number="$store.roleManagement.selectedPermissions"
                                    :disabled="$store.roleManagement.permissionLocked || ($store.roleManagement.isReservedPermission(<?= (int) $permission->getKey() ?>) && !$store.roleManagement.selectedPermissions.includes(<?= (int) $permission->getKey() ?>))"
                                    class="h-4 w-4 shrink-0 rounded border-slate-300 text-violet-600 focus:ring-violet-500 disabled:cursor-not-allowed disabled:opacity-50">
                                <span class="text-sm font-medium text-slate-800 dark:text-slate-100">
                                    <?= $escape($permissionName) ?>
                                </span>
                                <?php if (in_array((int) $permission->getKey(), $reservedPermissionIds, true)): ?>
                                    <span
                                        class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
                                        Non attribuable à un rôle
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
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                <button type="button" @click="$store.roleManagement.permissionsOpen = false"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">Fermer</button>
                <button type="button" x-show="!$store.roleManagement.permissionLocked"
                    @click="$store.roleManagement.savePermissions()"
                    :disabled="$store.roleManagement.permissionsLoading || $store.roleManagement.permissionsSaving"
                    class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-medium text-white hover:bg-violet-700 disabled:opacity-50">
                    <span x-show="!$store.roleManagement.permissionsSaving">Enregistrer</span>
                    <span x-show="$store.roleManagement.permissionsSaving"><i
                            class="fa-solid fa-spinner fa-spin mr-1"></i>Enregistrement…</span>
                </button>
            </div>
        </div>
    </x-modal>

    <x-modal id="role-delete" title="Supprimer le rôle" open="deleteOpen" store="$store.roleManagement" size="md">
        <div class="space-y-4">
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Le rôle <strong x-text="$store.roleManagement.deleteRole?.name"></strong> sera supprimé définitivement.
                Les rôles système sont protégés.
            </p>
            <div x-show="($store.roleManagement.deleteRole?.user_count || 0) > 0" class="space-y-2">
                <p class="text-sm font-medium text-amber-800 dark:text-amber-300">
                    <span x-text="$store.roleManagement.deleteRole?.user_count"></span> utilisateur(s) détiennent encore
                    ce rôle.
                    Ils doivent être réaffectés avant la suppression.
                </p>
                <label class="flex flex-col gap-1 text-sm font-medium text-slate-700 dark:text-slate-200">
                    Réaffecter ces utilisateurs au rôle
                    <select required x-model="$store.roleManagement.replacementRoleId"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-600 dark:bg-slate-700">
                        <option value="">Sélectionner un rôle</option>
                        <template x-for="role in $store.roleManagement.replacementRoles()" :key="role.id">
                            <option :value="String(role.id)" x-text="`${role.name} (niveau ${role.level})`"></option>
                        </template>
                    </select>
                    <span class="text-xs font-normal text-slate-500">Les autres rôles des comptes concernés seront
                        conservés. Le rôle super-admin ne peut pas être choisi comme destination.</span>
                </label>
            </div>
            <p x-show="($store.roleManagement.deleteRole?.user_count || 0) > 0 && !$store.roleManagement.replacementRoles().length"
                class="text-sm text-red-600 dark:text-red-400">
                Aucun rôle de remplacement disponible. Créez un autre rôle avant de poursuivre.
            </p>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                <button type="button" @click="$store.roleManagement.deleteOpen = false"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">Annuler</button>
                <button type="button" @click="$store.roleManagement.deleteSelectedRole()"
                    :disabled="$store.roleManagement.submitting || (($store.roleManagement.deleteRole?.user_count || 0) > 0 && !$store.roleManagement.replacementRoleId)"
                    class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50">
                    <span x-show="!$store.roleManagement.submitting">Réaffecter et supprimer</span>
                    <span x-show="$store.roleManagement.submitting"><i
                            class="fa-solid fa-spinner fa-spin mr-1"></i>Traitement…</span>
                </button>
            </div>
        </div>
    </x-modal>
</section>