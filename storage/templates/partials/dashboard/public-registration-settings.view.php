<?php
$settings = $public_registration_settings;
$groupsJson = htmlspecialchars(
    json_encode($settings['groups'] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$canManageGroup = (bool) ($can_manage_public_registration_group ?? false);
$canManageRegistration = (bool) ($can_manage_public_registration ?? false);
$registrationEnabled = (bool) ($settings['enabled'] ?? false);
$selectedGroupId = (int) ($settings['group_id'] ?? 0);
?>
<?php if ($canManageGroup): ?>
    @cdn('scripts', '/dashboard/assets/scripts/public-registration-settings.js')
    <div x-data="{ publicRegistration: false }"
        data-groups="<?= $groupsJson ?>"
        data-group-id="<?= $selectedGroupId ?>"
        data-enabled="<?= $registrationEnabled ? '1' : '0' ?>"
        data-can-manage-registration="<?= $canManageRegistration ? '1' : '0' ?>"
        x-init="$store.publicRegistrationSettings.initialize($el)">
        <x-button label="Inscription publique" type="button" class="add" icon="new"
            :attributes="['@click'=>'publicRegistration=true;']" />
        <x-modal title="Inscription publique" open="publicRegistration" :closable="false" :hang="true" size="xl">

            <div class="space-y-5 p-5 sm:p-6">

                <div
                    class="flex flex-col gap-4 border-b border-slate-200 pb-5 dark:border-slate-700 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm font-semibold text-slate-900 dark:text-white">Autoriser la création de comptes</p>
                        <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-600 dark:text-slate-300">
                            Les visiteurs peuvent créer un compte depuis la page d’inscription publique.
                        </p>
                    </div>
                    <?php if ($canManageRegistration): ?>
                        <label
                            class="inline-flex shrink-0 cursor-pointer items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-medium text-slate-800 shadow-sm transition hover:border-emerald-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:border-emerald-700">
                            <input type="checkbox" x-model="$store.publicRegistrationSettings.enabled"
                                :disabled="$store.publicRegistrationSettings.saving"
                                class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 dark:border-slate-600 dark:bg-slate-800">
                            <span x-text="$store.publicRegistrationSettings.enabled ? 'Inscription activée' : 'Activer l’inscription publique'"></span>
                        </label>
                    <?php else: ?>
                        <span
                            class="inline-flex shrink-0 items-center rounded-full px-3 py-1 text-xs font-semibold <?= $registrationEnabled ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' ?>">
                            <?= $registrationEnabled ? 'Activée' : 'Désactivée' ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="flex flex-col gap-4 sm:flex-row sm:items-end">
                    <div class="block min-w-0 flex-1 text-sm font-medium text-slate-800 dark:text-slate-100">
                        <label for="public-registration-group-search">Groupe attribué aux nouveaux comptes</label>
                        <input type="search" id="public-registration-group-search"
                            x-model="$store.publicRegistrationSettings.search"
                            placeholder="Rechercher un groupe…" aria-label="Rechercher un groupe"
                            class="mt-2 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-600 dark:bg-slate-900 dark:text-white">
                        <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
                            <div class="flex items-center justify-between border-b border-slate-100 px-3 py-2 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <span>
                                    Sélectionné :
                                    <strong class="font-semibold text-slate-800 dark:text-slate-100"
                                        x-text="$store.publicRegistrationSettings.selectedGroup?.name || 'Aucun groupe'"></strong>
                                </span>
                                <span x-text="$store.publicRegistrationSettings.matchingGroups.length + ' groupe(s)'"></span>
                            </div>
                            <div class="max-h-52 overflow-y-auto p-1" role="group" aria-label="Groupes disponibles">
                                <button type="button"
                                    @click="$store.publicRegistrationSettings.selectGroup(0)"
                                    :disabled="$store.publicRegistrationSettings.saving"
                                    :aria-selected="Number($store.publicRegistrationSettings.groupId) === 0"
                                    class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-sm transition hover:bg-slate-50 disabled:opacity-50 dark:hover:bg-slate-800"
                                    :class="Number($store.publicRegistrationSettings.groupId) === 0 ? 'bg-emerald-50 font-semibold text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200' : 'text-slate-700 dark:text-slate-200'">
                                    <span>Aucun groupe sélectionné</span>
                                    <i x-show="Number($store.publicRegistrationSettings.groupId) === 0"
                                        class="fa-solid fa-check text-emerald-600 dark:text-emerald-300" aria-hidden="true"></i>
                                </button>
                                <template x-for="group in $store.publicRegistrationSettings.matchingGroups" :key="group.id">
                                    <button type="button"
                                        @click="$store.publicRegistrationSettings.selectGroup(group.id)"
                                        :disabled="$store.publicRegistrationSettings.saving"
                                        :aria-selected="Number($store.publicRegistrationSettings.groupId) === Number(group.id)"
                                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-sm transition hover:bg-slate-50 disabled:opacity-50 dark:hover:bg-slate-800"
                                        :class="Number($store.publicRegistrationSettings.groupId) === Number(group.id) ? 'bg-emerald-50 font-semibold text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200' : 'text-slate-700 dark:text-slate-200'">
                                        <span x-text="group.name"></span>
                                        <i x-show="Number($store.publicRegistrationSettings.groupId) === Number(group.id)"
                                            class="fa-solid fa-check text-emerald-600 dark:text-emerald-300" aria-hidden="true"></i>
                                    </button>
                                </template>
                                <p x-show="$store.publicRegistrationSettings.search && !$store.publicRegistrationSettings.matchingGroups.length"
                                    class="px-3 py-4 text-center text-sm text-amber-700 dark:text-amber-300">
                                    Aucun groupe ne correspond à cette recherche.
                                </p>
                            </div>
                        </div>
                        <span class="mt-2 block text-xs font-normal leading-5 text-slate-500 dark:text-slate-400">
                            Les comptes créés publiquement seront ajoutés à ce groupe.
                        </span>
                    </div>
                    <x-button label="Enregistrer les paramètres" type="button" class="save" icon="save"
                        loadingExpr="$store.publicRegistrationSettings.saving" loadingLabel="Enregistrement…"
                        :attributes="['@click'=>'$store.publicRegistrationSettings.save()']" />
                </div>
            </div>
        </x-modal>
    </div>
<?php endif; ?>