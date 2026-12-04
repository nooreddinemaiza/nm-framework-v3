<div x-show="!$store.users.loading">
    <x-modal title="Modifier les permissions" :passed="!in_array('permissions.manage',$admin_permissions)"
        open="permissionModal" store="$store.users" size="xxl" :closable="true" style="z-index: 820;"
        id="permissions-modal">
        <?php
        $allPermissionIds = [];
        foreach ($permissions as $groupItems) {
            foreach ($groupItems as $p) {
                $allPermissionIds[] = (int) (is_array($p) ? $p['id'] : $p->id);
            }
        }
        $reservedPermissionIds = array_map('intval', $reserved_permission_ids);
        $singleAdminPermissionIds = array_map('intval', $single_admin_permission_ids);
        $selectablePermissionIds = array_values(array_diff($allPermissionIds, $reservedPermissionIds));
        ?>
        <div x-init="$store.users.reservedPermissionIds = @json($reservedPermissionIds)">
            <x-alert :passed="$permissions" message="La liste des permissions est vide!" :dismissible="false" />
            <x-container :passed="!$permissions" :reduiceable="false" :scrollable="true" maxHeight="280px" size="xxl"
                class="my-1" radius="rounded-xl">
                <x-slot:actions>
                    <!-- Recherche -->
                    <x-input name="search" type="search" placeholder="Nom, description ou catégorie…"
                        parent_class="flex flex-col gap-1" :attributes="['x-model'=>'$store.users.permissionSearch']" />
                    <button type="button" @click="$store.users.setPermissions(@json($selectablePermissionIds), true)"
                        class="rounded-lg border border-blue-200 px-3 py-1.5 text-sm font-medium text-blue-700 hover:bg-blue-50 dark:border-blue-800 dark:text-blue-300 dark:hover:bg-blue-900/30">
                        Tout sélectionner (hors permissions réservées)
                    </button>
                    <button type="button" @click="$store.users.setPermissions(@json($allPermissionIds), false)"
                        class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                        Tout désélectionner
                    </button>
                    <button type="button" @click="$store.users.resetPermissions()"
                        :disabled="$store.users.permissionsMatchInitial()"
                        :class="$store.users.permissionsMatchInitial() ? 'cursor-not-allowed opacity-50' : 'hover:bg-amber-50 dark:hover:bg-amber-900/30'"
                        class="rounded-lg border border-amber-200 px-3 py-1.5 text-sm font-medium text-amber-700 dark:border-amber-800 dark:text-amber-300">
                        Réinitialiser
                    </button>
                </x-slot:actions>
                <x-slot:components>
                    <div
                        class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-500/10 dark:text-amber-200">
                        Les permissions marquées « Super-admin uniquement » sont réservées au rôle super-admin et ne
                        peuvent pas être accordées à un utilisateur.
                        Les droits marqués « Un seul administrateur » ne peuvent être accordés qu’à un compte
                        administrateur non super-admin, et à un seul compte à la fois.
                    </div>
                    <label
                        class="my-1 flex cursor-pointer items-center gap-2 px-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                        <input type="checkbox" class="h-4 w-4 cursor-pointer rounded border-gray-300 text-blue-600"
                            :checked="$store.users.permsAllSelected(@json($selectablePermissionIds))"
                            x-effect="$el.indeterminate = $store.users.permsSomeSelected(@json($selectablePermissionIds))"
                            @change="$store.users.setPermissions($event.target.checked ? @json($selectablePermissionIds) : @json($allPermissionIds), $event.target.checked)">
                        Tout sélectionner (hors permissions réservées)
                    </label>
                    @foreach($permissions as $name => $group)
                    <?php
                    $groupItems = is_array($group) ? array_values($group) : iterator_to_array($group, false);
                    $groupIds = array_map(
                        static fn($permission) => (int) (is_array($permission) ? $permission['id'] : $permission->id),
                        $groupItems
                    );
                    $selectableGroupIds = array_values(array_diff($groupIds, $reservedPermissionIds));
                    $groupSearchItems = array_map(
                        static fn($permission) => [
                            'name' => is_array($permission) ? ($permission['name'] ?? '') : $permission->name,
                            'description' => is_array($permission) ? ($permission['description'] ?? '') : ($permission->description ?? ''),
                        ],
                        $groupItems
                    );
                    ?>
                    <div x-show="$store.users.permissionGroupMatches(@json($name), @json($groupSearchItems))"
                        class="overflow-y-auto rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900 my-1">
                        <div class="mb-3 flex items-center justify-between">
                            <h3
                                class="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                {{ $name }}
                            </h3>
                            <label
                                class="flex cursor-pointer items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                                <input type="checkbox"
                                    class="h-4 w-4 cursor-pointer rounded border-gray-300 text-blue-600"
                                    :checked="$store.users.permsAllSelected(@json($selectableGroupIds))"
                                    x-effect="$el.indeterminate = $store.users.permsSomeSelected(@json($selectableGroupIds))"
                                    @change="$store.users.setPermissions(@json($groupIds), $event.target.checked)">
                                Tout le groupe
                            </label>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @foreach($groupItems as $permission)
                            <?php
                            $permissionName = is_array($permission) ? ($permission['name'] ?? '') : $permission->name;
                            $permissionDescription = is_array($permission) ? ($permission['description'] ?? '') : ($permission->description ?? '');
                            $permissionId = (int) (is_array($permission) ? $permission['id'] : $permission->id);
                            $isSuperAdminOnly = in_array($permissionId, $reservedPermissionIds, true);
                            $isSingleAdminOnly = in_array($permissionId, $singleAdminPermissionIds, true);
                            ?>
                            <label
                                x-show="$store.users.permissionMatches(@json($name), @json($permissionName), @json($permissionDescription))"
                                class="group/perm relative flex cursor-pointer items-center gap-2 rounded-lg border border-gray-200
                          bg-white px-3 py-2 transition-all duration-150
                          hover:border-blue-300 hover:bg-blue-50/50
                          has-[:checked]:border-blue-400 has-[:checked]:bg-blue-50
                          dark:border-gray-700 dark:bg-gray-800/50
                          dark:hover:border-blue-500/50 dark:hover:bg-gray-800
                          dark:has-[:checked]:border-blue-500/60 dark:has-[:checked]:bg-blue-500/10">

                                <input type="checkbox" name="permission" value="<?= $permissionId ?>"
                                    x-model.number="$store.users.selectedPermissions"
                                    :disabled="<?= $isSuperAdminOnly ? 'true' : 'false' ?> && !$store.users.selectedPermissions.includes(<?= $permissionId ?>)"
                                    class="h-4 w-4 shrink-0 cursor-pointer rounded border-gray-300 text-blue-600 focus:ring-2 focus:ring-blue-500/20 dark:border-gray-600 dark:bg-gray-700 dark:text-blue-500 dark:focus:ring-offset-gray-800 dark:focus:ring-blue-500/30">

                                <span class="whitespace-nowrap text-sm font-medium text-gray-800
                             group-hover/perm:text-blue-700
                             dark:text-gray-100 dark:group-hover/perm:text-blue-300">
                                    {{ $permissionName }}
                                </span>
                                <?php if ($isSuperAdminOnly): ?>
                                    <span
                                        class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
                                        Super-admin uniquement
                                    </span>
                                <?php endif; ?>
                                <?php if ($isSingleAdminOnly): ?>
                                    <span
                                        class="rounded-full bg-violet-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-violet-800 dark:bg-violet-500/10 dark:text-violet-300">
                                        Un seul administrateur
                                    </span>
                                <?php endif; ?>

                                @if(!empty($permissionDescription))
                                <span class="pointer-events-none absolute bottom-full left-1/2 z-50 mb-2 w-max max-w-xs
                             -translate-x-1/2 scale-95 rounded-md bg-gray-900 px-2.5 py-1.5 text-xs text-white
                             opacity-0 shadow-lg transition-all duration-150
                             group-hover/perm:scale-100 group-hover/perm:opacity-100
                             dark:bg-gray-700">
                                    {{ $permissionDescription }}
                                    <span class="absolute left-1/2 top-full -translate-x-1/2 border-4 border-transparent
                                 border-t-gray-900 dark:border-t-gray-700"></span>
                                </span>
                                @endif
                            </label>
                            @endforeach
                        </div>
                    </div>
                    @endforeach
                </x-slot:components>
                <x-slot:footer>
                    <x-button class="cancel" html="Fermer"
                        :attributes="['@click'=>'$store.users.permissionModal = false;']" />
                    <x-button html="Modifier" class="approve" type="button" loadingExpr="$store.users.permissionLoading"
                        :attributes="['@click'=>'$store.users.changePermissions();']" />
                </x-slot:footer>
            </x-container>
        </div>
    </x-modal>
    <?php
    // Colonnes : `sortable` est activé globalement (prop du composant), on le coupe où il n'a pas de sens.
    $userColumns = [
        ['key' => 'id', 'label' => 'ID', 'width' => '5rem'],
        ['key' => 'name', 'label' => 'Utilisateur', 'mobile' => 'hide'],
        ['key' => 'role', 'label' => 'Rôle', 'sortable' => false],
        ['key' => 'status', 'label' => 'Statut', 'sortable' => false],
        ['key' => 'actions', 'label' => 'Action', 'sortable' => false, 'align' => 'right'],
    ];
    $canNotify = in_array('notifications.send', $admin_permissions) && in_array('notifications.create', $admin_permissions);
    $canSuspend = in_array('users.suspend', $admin_permissions);
    $canAssignRole = in_array('roles.assign', $admin_permissions);
    $canForceLogout = in_array('users.suspend', $admin_permissions);
    $selectClass = 'rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-blue-500 focus:outline-none dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100';
    ?>
    @inlineScript("const roles = ".html_entity_decode(json_encode($authorized_roles ?? [])))
    <x-container :reduiceable=" true" size="xxl" title="" class="my-1">
        <x-slot:actions>

            <?php if (!empty($can_manage_public_registration_group)): ?>
                @include("partials.dashboard.public-registration-settings", [
                'public_registration_settings' => $public_registration_settings,
                'can_manage_public_registration_group' => $can_manage_public_registration_group,
                'can_manage_public_registration' => $can_manage_public_registration,
                'return_to' => 'users',
                ])
            <?php endif; ?>
            @if($can_view_user_groups && $group_management_groups)
            <label class="flex flex-col gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                <select x-model="$store.users.filters.groupId"
                    @change="$store.users.applyGroupFilter($event.target.value)" class="{{ $selectClass }}">
                    <option value="">Tous les groupes</option>
                    @foreach($group_management_groups as $group)
                    <option value="{{ $group['value'] }}">{{ $group['label'] }}</option>
                    @endforeach
                </select>
            </label>
            @endif
            <!-- Recherche -->
            <x-input id="usersSearch" name="search" type="search" placeholder="Nom, username, email…" :attributes="['x-model'=>'$store.users.filters.search',
                'x-ref'=>'usersSearch',
                '@input.debounce.300ms'=>'$store.users.onSearchInput()']" />
            <x-button :passed="!$canNotify" parent_class="mr-1" label="Notifier" class="submit" type="button"
                :attributes="['x-show' => '$store.users.selectedCount === 0', '@click' => '$store.users.notify(\'all\')']"
                :icon="['name' => 'notification']" />
            <x-button parent_class="mr-1" label="Actualiser" class="link" type="button"
                loadingExpr="$store.users.loading" click="$store.users.load();" />
        </x-slot:actions>
        <div class="p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
            <label class="flex flex-col gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                <select @change="$store.users.sortByOnline($event.target.value)" class="{{ $selectClass }}">
                    <option value="all">Toutes les présences</option>
                    <option value="connected">En ligne</option>
                    <option value="disconnected">Hors ligne</option>
                </select>
            </label>

            <label class="flex flex-col gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                <select @change="$store.users.sortByRole($event.target.value)" class="{{ $selectClass }}">
                    <option value="all">Tous les rôles</option>
                    @foreach($authorized_roles as $slug => $role)
                    <option value="{{ $slug }}">{{ $role }}</option>
                    @endforeach
                </select>
            </label>

            <label class="flex flex-col gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                <select @change="$store.users.sortByStatus($event.target.value)" class="{{ $selectClass }}">
                    <option value="all">Tous les statuts</option>
                    <option value="actif">Actif</option>
                    <option value="inactif">Inactif</option>
                </select>
            </label>
        </div>
        <div class="p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
            <x-input type="date" label="Date début" :attributes="['x-model'=>'$store.users.filters.dateFrom',
                    '@change'=>'$store.users.applyDateFilter()']" />
            <x-input type="date" label="Date fin" :attributes="['x-model'=>'$store.users.filters.dateTo',
                    '@change'=>'$store.users.applyDateFilter()']" />
        </div>

    </x-container>
    <x-table id="users-table" variant="plain" store="users" store-rows-key="list" store-total-key="totalItems"
        store-loading-key="loading" store-query-method="query" store-autoload :columns="$userColumns" sortable
        selectable sticky-header max-height="60vh" responsive="stack" stack-below="md" :page-size="5"
        :page-sizes="[5, 10, 25, 50, 100]" empty-message="Aucun utilisateur" no-results-message="Aucun résultat trouvé">
        <x-slot:bulk>
            <x-button :passed="!$canNotify" parent_class="mr-1" label="Notifier la sélection" class="submit"
                type="button" :attributes="['@click' => '$store.users.notify(\'selection\',selectedRows.map(r=>r.id))']"
                :icon="['name' => 'notification']" />
        </x-slot:bulk>
        <x-slot:cell-name>
            <div class="min-w-0">
                <div class="flex items-center gap-1.5 text-gray-500 dark:text-gray-400">
                    <span class="truncate text-sm font-medium text-gray-900 dark:text-gray-100"
                        x-text="row.name"></span>
                    <span class="w-2 h-2 rounded-full shrink-0"
                        :class="row.is_online ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600'"
                        :title="row.is_online ? 'En ligne' : 'Hors ligne'"></span>
                </div>
                <div class="flex items-center gap-1.5 text-gray-500 dark:text-gray-400">
                    <span x-text="row.email"></span>
                    <i class="fa-solid fa-circle-check text-green-500 text-xs" title="Vérifié"
                        x-show="row.email_verified_at"></i>
                    <i class="fa-solid fa-circle-exclamation text-red-400 text-xs" title="Non vérifié"
                        x-show="!row.email_verified_at"></i>
                </div>
                <div class="truncate text-xs text-gray-500 dark:text-gray-400" x-text="'@' + row.username">
                </div>
            </div>
        </x-slot:cell-name>

        <x-slot:cell-role>
            @if($canAssignRole)
            <select x-model="row.role_slug" @change="$store.users.toggleRole(row, $event.target.value)"
                class="cursor-pointer rounded-lg border border-gray-300 bg-white px-2 py-1 text-xs font-medium text-gray-800 focus:outline-none focus:ring-2 focus:ring-indigo-400 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100">
                {{-- Option "Non assigné" : uniquement si la ligne n'a pas de rôle --}}
                <template x-if="row.role_slug === null || row.role_slug === ''">
                    <option value="">Non assigné</option>
                </template>

                @foreach($authorized_roles as $slug => $role)
                <option value="{{ $slug }}">{{ $role }}</option>
                @endforeach
            </select>
            @else
            <span
                class="rounded-lg border border-gray-300 bg-white px-2 py-1 text-xs font-medium text-gray-800 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100"
                x-text="row.role"></span>
            @endif
        </x-slot:cell-role>

        <x-slot:cell-status>
            @if($canSuspend)
            <button type="button" @click="$store.users.toggleStatus(row)"
                class="cursor-pointer rounded-full px-2 py-0.5 text-xs font-medium transition-colors"
                :class="row.is_active
                            ? 'bg-green-100 text-green-700 hover:bg-green-200 dark:bg-green-900/40 dark:text-green-300 dark:hover:bg-green-900/60'
                            : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600'" x-text="row.is_active ? 'Actif' : 'Inactif'"></button>
            @else
            <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="row.is_active
                            ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300'
                            : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'"
                x-text="row.is_active ? 'Actif' : 'Inactif'"></span>
            @endif
        </x-slot:cell-status>

        <x-slot:cell-actions>
            @php
            $perms = $admin_permissions ?? []; // évite l'erreur de in_array() si la valeur est null

            $canEdit = in_array('users.update', $perms, true);
            $canNotify = (bool) ($canNotify ?? false);
            $canPerms = in_array('permissions.manage', $perms, true);
            $canGroups = (bool) ($can_view_user_groups ?? false);
            $canLogout = (bool) ($canForceLogout ?? false);
            $canDelete = in_array('users.delete', $perms, true);

            $hasNonDestructive = $canEdit || $canNotify || $canPerms || $canGroups || $canLogout;
            $hasActions = $hasNonDestructive || $canDelete;
            @endphp

            <div class="flex items-center justify-end gap-1">
                <x-button :passed="!in_array('conversations.start', $perms, true)" title="Message" label=""
                    class="cursor-pointer rounded-lg p-1.5 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-gray-200"
                    type="button" click="$store.users.messageMember(row);"
                    :icon="['name' => 'chat-bubble-left-right']" />

                <x-button :passed="!in_array('users.view', $perms, true)" title="Voir" label=""
                    class="cursor-pointer rounded-lg p-1.5 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-gray-200"
                    type="button" click="$store.users.viewUser(row);" :icon="['name' => 'view']" />

                @if($hasActions)
                <div x-data="{
                        open: false,
                        top: 0,
                        left: 0,
                        width: 224, // = w-56
                        toggle() {
                            if (this.open) { this.open = false; return; }
                            this.place();
                            this.open = true;
                            // Re-position une fois le menu rendu, pour pouvoir l'ouvrir vers le haut si besoin
                            this.$nextTick(() => this.place());
                        },
                        place() {
                            const r = this.$refs.btn.getBoundingClientRect();
                            const h = this.$refs.menu ? this.$refs.menu.offsetHeight : 0;
                            const gap = 4;
                            // alignement à droite du bouton, sans sortir de l'écran
                            this.left = Math.max(8, Math.min(r.right - this.width, window.innerWidth - this.width - 8));
                            // vers le bas par défaut, vers le haut si ça dépasse
                            const below = r.bottom + gap;
                            this.top = (below + h > window.innerHeight - 8 && r.top - gap - h > 8)
                                ? r.top - gap - h
                                : below;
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
                            class="fixed z-[9999] overflow-hidden rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-800">

                            @if($canEdit)
                            <x-button title="Modifier" label="Modifier"
                                class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-blue-600 transition-colors hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-900/20"
                                type="button" click="$store.users.editUser(row);" :icon="['name' => 'edit']" />
                            <button x-show="!row.email_verified_at" type="button" @click="$store.users.verifyEmail(row)"
                                class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-emerald-700 transition-colors hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-900/20">
                                Vérifier l’adresse après contrôle
                            </button>
                            @endif

                            @if($canNotify)
                            <x-button title="Notifier" label="Notifier"
                                class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700"
                                type="button" click="$store.users.notify(row);" :icon="['name' => 'notification']" />
                            @endif
                            <x-button :passed="!in_array('conversations.start', $perms, true)" title="Message"
                                label="Message"
                                class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700"
                                type="button" click="$store.users.messageMember(row);" icon="chat-bubble-left-right" />
                            @if($canPerms)
                            <x-button title="Modifier les permissions" label="Permissions"
                                class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-blue-600 transition-colors hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-900/20"
                                type="button" click="$store.users.togglePermissionModal(row);"
                                :icon="['name' => 'shield']" />
                            @endif

                            @if($canGroups)
                            <x-button title="Gérer les groupes" label="Gérer les groupes"
                                class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-violet-600 transition-colors hover:bg-violet-50 dark:text-violet-400 dark:hover:bg-violet-900/20"
                                type="button" click="$store.users.openUserGroups(row);" :icon="['name' => 'users']" />
                            @endif

                            @if($canLogout)
                            <x-button title="Forcer la déconnexion" label="Forcer la déconnexion"
                                class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-red-600 transition-colors hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/20"
                                type="button" click="$store.users.forceLogout(row);" :icon="['name' => 'logout']" />
                            @endif

                            @if($canDelete)
                            @if($hasNonDestructive)
                            <div class="my-1 border-t border-gray-200 dark:border-gray-700"></div>
                            @endif
                            <x-button title="Supprimer" label="Supprimer"
                                class="flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm text-red-600 transition-colors hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/20"
                                type="button" click="$store.users.removeOne(row);" :icon="['name' => 'trash']" />
                            @endif

                        </div>
                    </template>
                </div>
                @endif
            </div>
        </x-slot:cell-actions>
    </x-table>
    </x-container>
    @if($can_view_user_groups)
    <div x-show="$store.users.userGroupsModal" x-cloak x-transition.opacity
        class="fixed inset-0 flex items-center justify-center bg-black/50 px-4 py-6 backdrop-blur-sm"
        @click.self="$store.users.userGroupsModal = false" @keydown.escape.window="$store.users.userGroupsModal = false"
        style="z-index: 820;">
        <section
            class="flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden  border border-gray-200 bg-white shadow-2xl dark:border-gray-700 dark:bg-gray-800">

            <!-- En-tête -->
            <header class="flex items-start justify-between gap-4 px-6 pt-5 pb-4">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-base font-semibold text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300"
                        x-text="($store.users.groupUser?.name || '?').charAt(0).toUpperCase()"></div>
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Groupes de l’utilisateur</h2>
                        <p class="truncate text-sm text-gray-500 dark:text-gray-400"
                            x-text="$store.users.groupUser?.name || ''"></p>
                    </div>
                </div>
                <button type="button" @click="$store.users.userGroupsModal = false"
                    class="rounded-lg p-2 text-gray-400 transition hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-700 dark:hover:text-gray-200"
                    aria-label="Fermer">
                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                        <path
                            d="M4.3 4.3a1 1 0 011.4 0L10 8.6l4.3-4.3a1 1 0 111.4 1.4L11.4 10l4.3 4.3a1 1 0 01-1.4 1.4L10 11.4l-4.3 4.3a1 1 0 01-1.4-1.4L8.6 10 4.3 5.7a1 1 0 010-1.4z" />
                    </svg>
                </button>
            </header>

            <!-- Recherche + filtres -->
            <div class="space-y-3 border-b border-gray-200 px-6 pb-4 dark:border-gray-700">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"
                        viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd"
                            d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.9 3.5l4.3 4.3a1 1 0 01-1.4 1.4l-4.3-4.3A6 6 0 012 8z"
                            clip-rule="evenodd" />
                    </svg>
                    <input type="search" x-model.debounce.150ms="$store.users.groupSearch"
                        placeholder="Rechercher un groupe…"
                        class="w-full rounded-xl border border-gray-300 bg-gray-50 py-2.5 pl-10 pr-10 text-sm text-gray-800 placeholder-gray-400 transition focus:border-indigo-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 dark:focus:bg-gray-700" />
                    <button type="button" x-show="$store.users.groupSearch" @click="$store.users.groupSearch = ''"
                        class="absolute right-2 top-1/2 -translate-y-1/2 rounded-md p-1 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"
                        aria-label="Effacer la recherche">✕</button>
                </div>

                <div class="flex flex-wrap gap-2">
                    <template x-for="f in [
                    { key: 'all', label: 'Tous' },
                    { key: 'member', label: 'Déjà membre' },
                    { key: 'admin', label: 'Administrateur' },
                    { key: 'none', label: 'Non membre' }
                ]" :key="f.key">
                        <button type="button" @click="$store.users.groupFilter = f.key"
                            :class="$store.users.groupFilter === f.key
                            ? 'bg-indigo-600 text-white shadow-sm'
                            : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600'"
                            class="inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-sm font-medium transition">
                            <span x-text="f.label"></span>
                            <span class="rounded-full px-1.5 text-xs"
                                :class="$store.users.groupFilter === f.key ? 'bg-white/20' : 'bg-white text-gray-500 dark:bg-gray-800 dark:text-gray-400'"
                                x-text="$store.users.groupCounts[f.key]"></span>
                        </button>
                    </template>
                </div>
            </div>

            <!-- Liste -->
            <div class="flex-1 space-y-2 overflow-y-auto p-4 sm:p-6">
                <div x-show="$store.users.userGroupsLoading"
                    class="py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                    <div
                        class="mx-auto mb-3 h-6 w-6 animate-spin rounded-full border-2 border-indigo-500 border-t-transparent">
                    </div>
                    Chargement des groupes…
                </div>

                <template x-for="group in $store.users.filteredUserGroups" :key="group.id">
                    <div
                        class="flex flex-col gap-3 rounded-xl border border-gray-200 p-3.5 transition hover:border-indigo-300 hover:bg-gray-50 dark:border-gray-700 dark:hover:border-indigo-500/50 dark:hover:bg-gray-700/40 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex min-w-0 items-center gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-sm font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-300"
                                x-text="(group.name || '?').charAt(0).toUpperCase()"></div>
                            <div class="min-w-0">
                                <h3 class="truncate font-medium text-gray-900 dark:text-gray-100" x-text="group.name">
                                </h3>
                                <span class="mt-1 inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="group.is_owner || group.role === 'admin'
                                    ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300'
                                    : (group.role === 'member'
                                        ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'
                                        : 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400')"
                                    x-text="group.is_owner ? 'Propriétaire' : (group.role === 'none' ? 'Non membre' : (group.role === 'admin' ? 'Administrateur' : 'Membre'))"></span>
                            </div>
                        </div>

                        <select x-show="group.can_edit" :value="group.role"
                            @change="$store.users.updateUserGroup(group, $event.target.value, $event.target)"
                            :disabled="$store.users.userGroupSaving"
                            class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 disabled:opacity-50 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100">
                            <option value="none">Non membre</option>
                            <option value="member">Membre</option>
                            <option value="admin" :disabled="!group.can_assign_admin">Administrateur</option>
                        </select>
                        <span x-show="!group.can_edit && !group.is_owner"
                            class="text-xs text-gray-500 dark:text-gray-400">Consultation seule</span>
                    </div>
                </template>

                <!-- États vides -->
                <p x-show="!$store.users.userGroupsLoading && !$store.users.userGroups.length"
                    class="py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                    Aucun groupe administrable à afficher.
                </p>
                <div x-show="!$store.users.userGroupsLoading && $store.users.userGroups.length && !$store.users.filteredUserGroups.length"
                    class="py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                    Aucun groupe ne correspond à votre recherche.
                    <button type="button" class="ml-1 font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                        @click="$store.users.groupSearch = ''; $store.users.groupFilter = 'all'">Réinitialiser</button>
                </div>
            </div>

            <!-- Pied -->
            <footer class="flex items-center justify-between border-t border-gray-200 px-6 py-4 dark:border-gray-700">
                <span class="text-xs text-gray-500 dark:text-gray-400"
                    x-text="`${$store.users.filteredUserGroups.length} / ${$store.users.userGroups.length} groupe(s)`"></span>
                <button type="button" @click="$store.users.userGroupsModal = false"
                    class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 dark:bg-gray-100 dark:text-gray-900 dark:hover:bg-gray-300">
                    Fermer
                </button>
            </footer>
        </section>
    </div>
    @endif
    <!-- Modale "Voir" les détails d'un utilisateur -->
    <div x-show="$store.users.viewing" x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 px-4"
        @click.self="$store.users.viewing = null" style="z-index: 810;">
        <div
            class="bg-white dark:bg-gray-800 rounded-xl shadow-lg w-full max-w-md border border-gray-200 dark:border-gray-700 overflow-hidden">
            <template x-if="$store.users.viewing">
                <div>
                    <!-- En-tête -->
                    <div class="relative px-6 pt-6 pb-4 border-b border-gray-100 dark:border-gray-700">
                        <button @click="$store.users.viewing = null"
                            class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>

                        <div class="flex items-center gap-4">
                            <img x-show="$store.users.viewing.profile_image" :src="$store.users.viewing.profile_image"
                                class="w-14 h-14 rounded-full object-cover border border-gray-200 dark:border-gray-600">
                            <div x-show="!$store.users.viewing.profile_image"
                                class="w-14 h-14 rounded-full bg-gray-100 dark:bg-gray-700 flex items-center justify-center text-lg font-semibold text-gray-500 dark:text-gray-300"
                                x-text="$store.users.viewing.name?.charAt(0)?.toUpperCase()">
                            </div>

                            <div class="min-w-0">
                                <h3 class="text-base font-semibold text-gray-900 dark:text-gray-100 truncate"
                                    x-text="$store.users.viewing.name"></h3>
                                <p class="text-sm text-gray-500 dark:text-gray-400 truncate">
                                    <span x-text="'@' + $store.users.viewing.username"></span>
                                    <span class="mx-1">·</span>
                                    <span x-text="'#' + $store.users.viewing.id"></span>
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2 mt-3">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium" :class="$store.users.viewing.is_active
                                ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300'
                                : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'"
                                x-text="$store.users.viewing.is_active ? 'Actif' : 'Inactif'">
                            </span>
                            <span
                                class="px-2 py-0.5 rounded-full text-xs font-medium bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300"
                                x-text="$store.users.viewing.role">
                            </span>
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium" :class="$store.users.viewing.uses_tfa
                                ? 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300'
                                : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'"
                                x-text="$store.users.viewing.uses_tfa ? '2FA activée' : '2FA désactivée'">
                            </span>
                        </div>
                    </div>

                    <!-- Détails -->
                    <dl class="px-6 py-2 text-sm divide-y divide-gray-100 dark:divide-gray-700">
                        <div class="flex justify-between py-2.5 gap-4">
                            <dt class="text-gray-500 dark:text-gray-400">Adresse e-mail</dt>
                            <dd class="text-gray-900 dark:text-gray-100 text-right truncate"
                                x-text="$store.users.viewing.email"></dd>
                        </div>
                        <div class="flex justify-between py-2.5 gap-4">
                            <dt class="text-gray-500 dark:text-gray-400">E-mail vérifié</dt>
                            <dd class="text-right">
                                <span x-show="$store.users.viewing.email_verified_at"
                                    class="text-green-600 dark:text-green-400"
                                    x-text="'Le ' + $store.users.formatDate($store.users.viewing.email_verified_at)">
                                </span>
                                <span x-show="!$store.users.viewing.email_verified_at"
                                    class="text-red-500 dark:text-red-400">Non vérifié</span>
                            </dd>
                        </div>
                        <div class="flex justify-between py-2.5 gap-4" x-show="$store.users.viewing.uses_tfa">
                            <dt class="text-gray-500 dark:text-gray-400">Méthode 2FA</dt>
                            <dd class="text-gray-900 dark:text-gray-100" x-text="$store.users.viewing.tfa_method"></dd>
                        </div>
                        <div class="flex justify-between py-2.5 gap-4">
                            <dt class="text-gray-500 dark:text-gray-400">Créé le</dt>
                            <dd class="text-gray-900 dark:text-gray-100"
                                x-text="$store.users.formatDate($store.users.viewing.created_at)"></dd>
                        </div>
                        <div class="flex justify-between py-2.5 gap-4">
                            <dt class="text-gray-500 dark:text-gray-400">Dernière activité</dt>
                            <dd class="text-gray-900 dark:text-gray-100"
                                x-text="$store.users.viewing.last_activity ?? ''"></dd>
                        </div>
                    </dl>
                    <!-- Actions -->
                    <div class="px-6 py-4 border-t border-gray-100 dark:border-gray-700 flex justify-end">
                        <div class="flex items-center justify-end gap-1">
                            <x-button :passed="!in_array('users.update',$admin_permissions)" title="Modifier" label=""
                                class="cursor-pointer p-1.5 rounded-lg text-blue-600 hover:bg-blue-50
               dark:text-blue-400 dark:hover:bg-blue-900/20 transition-colors" type="button"
                                click="$store.users.editUser($store.users.viewing);" :icon="['name' => 'edit']" />
                            @if(in_array('users.update', $admin_permissions, true))
                            <button type="button" x-show="!$store.users.viewing.email_verified_at"
                                @click="$store.users.verifyEmail($store.users.viewing)"
                                title="Confirmer après contrôle indépendant"
                                class="rounded-lg p-1.5 text-emerald-600 transition-colors hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-900/20">
                                Vérifier l’adresse
                            </button>
                            @endif
                            <x-button
                                :passed="!in_array('notifications.send',$admin_permissions) || !in_array('notifications.create',$admin_permissions)"
                                title="Notifier" label="" class="cursor-pointer p-1.5 rounded-lg text-gray-500 hover:text-gray-700 hover:bg-gray-100
               dark:text-gray-400 dark:hover:text-gray-200 dark:hover:bg-gray-700 transition-colors" type="button"
                                click="$store.users.notify($store.users.viewing);" :icon="['name' => 'notification']" />
                            <x-button :passed="!in_array('permissions.manage',$admin_permissions)"
                                title="Modifier les permissions" label="" class="cursor-pointer p-1.5 rounded-lg text-blue-600 hover:bg-blue-50
           dark:text-blue-400 dark:hover:bg-blue-900/20 transition-colors" type="button"
                                click="$store.users.togglePermissionModal($store.users.viewing);"
                                :icon="['name' => 'shield']" />
                            <x-button :passed="!$can_view_user_groups" title="Gérer les groupes" label=""
                                class="cursor-pointer rounded-lg p-1.5 text-violet-600 hover:bg-violet-50 dark:text-violet-400 dark:hover:bg-violet-900/20 transition-colors"
                                type="button" click="$store.users.openUserGroups($store.users.viewing);"
                                :icon="['name' => 'users']" />
                            <x-button :passed="!in_array('users.delete',$admin_permissions)" title="Supprimer" label=""
                                class="cursor-pointer p-1.5 rounded-lg text-red-600 hover:bg-red-50
               dark:text-red-400 dark:hover:bg-red-900/20 transition-colors" type="button"
                                click="$store.users.removeOne($store.users.viewing);" :icon="['name' => 'trash']" />
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>