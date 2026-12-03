@cdn('scripts','/dashboard/assets/scripts/notifications-management.js')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeJson = static fn(mixed $value): string => htmlspecialchars(
    json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
?>
<section x-cloak x-data x-init="$store.notificationManagement.initialize($el)"
    data-notifications="<?= $safeJson($notifications) ?>" data-roles="<?= $safeJson(array_map(static fn($role): array => [
          'id' => (int) $role->getKey(),
          'name' => (string) $role->getAttribute('name'),
          'slug' => (string) $role->getAttribute('slug'),
      ], $roles)) ?>" data-groups="<?= $safeJson(array_map(static fn($group): array => [
            'id' => (int) $group->getKey(),
            'name' => (string) $group->getAttribute('name'),
        ], $groups)) ?>" data-filters="<?= $safeJson($filters) ?>" data-pagination="<?= $safeJson($pagination) ?>"
    data-csrf="<?= $escape($csrf_token) ?>" data-overview="<?= $safeJson($overview) ?>"
    class="mx-auto max-w-7xl space-y-5 px-2 pb-6 sm:px-4 lg:px-6">
    <?php foreach (($successMessages ?? []) as $message): ?>
        <x-alert variant="success" :message="$message" />
    <?php endforeach; ?>
    <?php foreach (($errorMessages ?? []) as $message): ?>
        <x-alert variant="danger" :message="$message" />
    <?php endforeach; ?>

    <?php if (!$canManage): ?>
        <x-alert variant="info"
            message="Consultation seule : la permission notifications.manage est nécessaire pour gérer les notifications." />
    <?php endif; ?>
    <x-container :reduiceable="false" size="xxl" title="" class="my-1" :padded="false">

        <x-slot:components>
            <x-container :reduiceable="true" title="Gestion Des Notifications" :open="true">
                <x-slot:actions>
                    <!-- Créateur -->
                    <x-input :passed="!$isSuperAdmin" name="search" type="text" placeholder="Createur Nom | ID"
                        parent_class="flex flex-col gap-1" :attributes="['x-model'=>'$store.notificationManagement.filters.creator',
                    '@input.debounce.400ms'=>'$store.notificationManagement.applyFilters()',]" />

                    <!-- Recherche -->
                    <x-input name="search" type="search" placeholder="Titre, message ou lien"
                        parent_class="flex flex-col gap-1" :attributes="['x-model'=>'$store.notificationManagement.filters.q',
                    '@input.debounce.400ms'=>'$store.notificationManagement.applyFilters()',]" />
                    <!-- Etat -->
                    <x-select parent_class="flex col" name="status"
                        xModel="$store.notificationManagement.filters.status"
                        :attributes="['@change'=>'$store.notificationManagement.setStatus($event.target.value)']"
                        :options="[
                                ['label'=>'Tous les états','value'=>'all'],
                                ['label'=>'Brouillons','value'=>'draft'],
                                ['label'=>'Programmées','value'=>'scheduled'],
                                ['label'=>'Envoyées','value'=>'sent'],
                                ['label'=>'Expirées','value'=>'expired'],
                            ]" />
                    <!-- Lignes par page -->
                    <x-select parent_class="flex col" name="perPage" xModel="$store.notificationManagement.itemsPerPage"
                        :attributes="['@change'=>'$store.notificationManagement.setPerPage($event.target.value)']"
                        :options="[
                    ['label'=>'5 lignes','value'=>'5'],
                    ['label'=>'10 lignes','value'=>'10','selected'=>true],
                    ['label'=>'25 lignes','value'=>'25'],
                    ['label'=>'50 lignes','value'=>'50'],
                    ['label'=>'100 lignes','value'=>'100'],
                ]" />
                    <x-button :passed="!$canCreate" parent_class="flex flex-col gap-1" label=""
                        title="Nouvelle notification" class="add" type="button"
                        click="$store.notificationManagement.openNew()" :icon="['name' => 'add']" />
                    <x-button :passed="!$canCreate" parent_class="flex flex-col gap-1" label="" title="Réinitialiser"
                        class="refresh" type="button" click="$store.notificationManagement.resetFilters()"
                        :icon="['name' => 'refresh']" />

                    <x-button :passed="!$canManage" title="Supprimer définitivement" label=""
                        class=" cursor-pointer p-1.5 rounded-lg text-red-600 dark:text-red-400 transition-colors"
                        type="button" :icon="['name' => 'trash']"
                        click="$store.notificationManagement.confirmDeleteSelected()"
                        show="$store.notificationManagement.selectedIds.length > 0" />
                </x-slot:actions>
                <x-slot:components class="grid grid-cols-2 gap-3 md:grid-cols-5">
                    <template x-for="card in $store.notificationManagement.overviewCards()" :key="card.key">
                        <button type="button" @click="$store.notificationManagement.setStatus(card.status)"
                            class="rounded-xl border bg-white p-3 text-left shadow-sm transition hover:shadow dark:bg-slate-800"
                            :class="$store.notificationManagement.filters.status === card.status
                ? 'border-blue-500 ring-1 ring-blue-500' : 'border-slate-200 dark:border-slate-700'">
                            <div class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400"
                                x-text="card.label">
                            </div>
                            <div class="mt-1 text-2xl font-semibold text-slate-900 dark:text-white" x-text="card.value">
                            </div>
                        </button>
                    </template>
                </x-slot:components>
                <x-slot:components
                    class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800 sm:grid-cols-2 lg:grid-cols-5">
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">Type
                        <select x-model="$store.notificationManagement.filters.type"
                            @change="$store.notificationManagement.applyFilters()"
                            class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-700">
                            <option value="">Tous</option>
                            <option value="info">Information</option>
                            <option value="success">Succès</option>
                            <option value="warning">Avertissement</option>
                            <option value="alert">Alerte</option>
                            <option value="danger">Erreur</option>
                            <option value="pending">En attente</option>
                            <option value="system">Système</option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">Audience
                        <select x-model="$store.notificationManagement.filters.audience"
                            @change="$store.notificationManagement.applyFilters()"
                            class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-700">
                            <option value="">Toutes</option>
                            <option value="broadcast">Tous les utilisateurs</option>
                            <option value="role">Rôles</option>
                            <option value="group">Groupes</option>
                            <option value="user">Utilisateurs ciblés</option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">Créée
                        du
                        <input type="date" x-model="$store.notificationManagement.filters.date_from"
                            @change="$store.notificationManagement.applyFilters()"
                            class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-700">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">au
                        <input type="date" x-model="$store.notificationManagement.filters.date_to"
                            @change="$store.notificationManagement.applyFilters()"
                            class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-700">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600 dark:text-slate-300">Trier
                        par
                        <select x-model="$store.notificationManagement.filters.sort"
                            @change="$store.notificationManagement.applyFilters()"
                            class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-700">
                            <option value="newest">Plus récentes</option>
                            <option value="oldest">Plus anciennes</option>
                            <option value="sent">Date d'envoi</option>
                            <option value="scheduled">Date de programmation</option>
                        </select>
                    </label>
                </x-slot:components>
            </x-container>
        </x-slot:components>
    </x-container>
    <x-container :reduiceable="false" :scrollable="true" maxHeight="400px" size="xxl" title="">
        <x-slot:components>
            <table class="min-w-full divide-slate-200 text-left text-sm dark:divide-slate-700">
                <thead
                    class="sticky top-0 bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-900 dark:text-slate-400">
                    <tr>
                        <?php if ($canManage): ?>
                            <th
                                class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                                <input type="checkbox" aria-label="Sélectionner toutes les notifications de cette page"
                                    :checked="$store.notificationManagement.allPageSelected()"
                                    @change="$store.notificationManagement.selectCurrentPage($event.target.checked)"
                                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            </th>
                        <?php endif; ?>
                        <th
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                            Notification</th>
                        <?php if ($isSuperAdmin): ?>
                            <th
                                class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                                Créateur</th><?php endif; ?>
                        <th
                            class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-300">
                            Audience</th>

                        <th
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                            État</th>
                        <th
                            class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-300">
                            Lecture</th>
                        <th
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                            Créée</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white dark:divide-slate-700 dark:bg-slate-800">
                    <template x-for="notification in $store.notificationManagement.list" :key="notification.id">
                        <tr class="transition-colors hover:bg-slate-50 dark:hover:bg-slate-700/50">
                            <?php if ($canManage): ?>
                                <td class="px-4 py-3">
                                    <input type="checkbox"
                                        :checked="$store.notificationManagement.isSelected(notification.id)"
                                        @change="$store.notificationManagement.toggleSelected(notification.id, $event.target.checked)"
                                        :aria-label="`Sélectionner ${notification.title || 'cette notification'}`"
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                </td>
                            <?php endif; ?>
                            <td class="max-w-xl px-4 py-3">
                                <div
                                    class="flex min-w-0 items-center gap-1 font-semibold text-slate-900 dark:text-white">
                                    <span class="min-w-0 truncate"
                                        x-text="$store.notificationManagement.listTitle(notification)"></span>
                                    <template x-if="$store.notificationManagement.safeNotificationUrl(notification)">
                                        <a :href="$store.notificationManagement.safeNotificationUrl(notification)"
                                            target="_blank" rel="noopener noreferrer"
                                            class="max-w-36 shrink-0 truncate text-xs font-medium text-blue-600 hover:underline dark:text-blue-400"
                                            :title="$store.notificationManagement.safeNotificationUrl(notification)"
                                            x-text="$store.notificationManagement.listLink(notification)"></a>
                                    </template>
                                </div>
                                <span
                                    class="mt-1 inline-flex rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600 dark:bg-slate-700 dark:text-slate-300"
                                    x-text="notification.type"></span>
                            </td>
                            <?php if ($isSuperAdmin): ?>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-300" x-text="notification.creator_name">
                                </td>
                            <?php endif; ?>
                            <td class="max-w-[14rem] px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    <template
                                        x-for="label in $store.notificationManagement.audienceBadges(notification)"
                                        :key="label">
                                        <span
                                            class="rounded bg-indigo-50 px-2 py-0.5 text-xs text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300"
                                            x-text="label"></span>
                                    </template>
                                    <span
                                        x-show="$store.notificationManagement.audienceBadges(notification).length === 0"
                                        class="text-xs text-slate-400">—</span>
                                </div>
                            </td>
                            <td class="px-4 py-3">

                                <span class="rounded-full px-2.5 py-1 text-xs"
                                    :class="$store.notificationManagement.stateClass(notification)"
                                    x-text="$store.notificationManagement.stateLabel(notification)"></span>
                                <div class="mt-1 text-xs text-slate-500"
                                    x-show="!notification.sent_at && notification.scheduled_at"
                                    x-text="notification.scheduled_at"></div>
                                <div class="mt-1 text-xs text-slate-500" x-show="notification.expires_at"
                                    x-text="'Expire : ' + notification.expires_at"></div>
                            </td>
                            <td class="px-4 py-3">
                                <template x-if="notification.sent_at">
                                    <button type="button"
                                        @click="$store.notificationManagement.openReceivers(notification)"
                                        class="block w-36 text-left" title="Voir les destinataires">
                                        <div class="h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
                                            <div class="h-full rounded-full bg-green-500"
                                                :style="`width: ${notification.stats.rate}%`"></div>
                                        </div>
                                        <div class="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                            <span
                                                x-text="`${notification.stats.read}/${notification.stats.total} lus`"></span>
                                            <span class="text-slate-400"
                                                x-text="`(${notification.stats.rate}%)`"></span>
                                        </div>
                                    </button>
                                </template>
                                <span x-show="!notification.sent_at" class="text-xs text-slate-400">Pas encore
                                    envoyée</span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-300"
                                x-text="notification.created_at"></td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    <x-button :passed="!$canCreate" title="Dupliquer" label=""
                                        class="cursor-pointer p-1.5 rounded-lg text-slate-600 dark:text-slate-300 transition-colors"
                                        type="button" :icon="['name' => 'copy']"
                                        click="$store.notificationManagement.openDuplicate(notification)" />
                                    <x-button title="Destinataires" label=""
                                        class="cursor-pointer p-1.5 rounded-lg text-indigo-600 dark:text-indigo-400 transition-colors"
                                        type="button" :icon="['name' => 'users']" show="notification.sent_at"
                                        click="$store.notificationManagement.openReceivers(notification)" />
                                    <x-button title="Voir les détails" label=""
                                        class=" cursor-pointer p-1.5 rounded-lg text-orange-500 dark:text-orange-400 transition-colors"
                                        type="button" :icon="['name' => 'view']"
                                        click="$store.notificationManagement.openDetails(notification)" />
                                    <x-button :passed="!$canManage || !$canCreate" title="Modifier" label="" class=" cursor-pointer p-1.5 rounded-lg
                                            text-blue-600 dark:text-blue-400 transition-colors" type="button"
                                        :icon="['name' => 'edit']"
                                        click="$store.notificationManagement.openEdit(notification)" />
                                    <x-button :passed="!$canManage || !$canSend" title="Envoyer / programmer" label=""
                                        class=" cursor-pointer p-1.5 rounded-lg text-green-600 dark:text-green-400 transition-colors"
                                        type="button" :icon="['name' => 'calendar']"
                                        click="$store.notificationManagement.openEdit(notification,true)" />

                                    <x-button :passed="!$canManage" title="Supprimer définitivement" label=""
                                        class=" cursor-pointer p-1.5 rounded-lg text-red-600 dark:text-red-400 transition-colors"
                                        type="button" :icon="['name' => 'trash']"
                                        click="$store.notificationManagement.confirmDelete(notification)" />
                                </div>
                            </td>
                        </tr>
                    </template>
                    <tr
                        x-show="$store.notificationManagement.list.length === 0 && !$store.notificationManagement.loading">
                        <td colspan="<?= ($isSuperAdmin ? 7 : 6) + ($canManage ? 1 : 0) ?>"
                            class="px-4 py-12 text-center text-slate-500">Aucune notification trouvée.</td>
                    </tr>
                </tbody>
            </table>
        </x-slot:components>
    </x-container>

    <x-container :reduiceable="false" size="xl" class="my-1">
        <x-pagination type="store" store="notificationManagement" store-last-page-key="totalPages"
            store-total-key="totalItems" store-per-page-key="itemsPerPage" :show-first-last="false" show-summary
            color="blue" variant="chip" :show-labels="true" />
    </x-container>

    <x-modal id="notification-editor" title="Notification" open="editorOpen" store="$store.notificationManagement"
        size="xxl">
        <x-slot:components>
            <form id="notification-editor-form" @submit.prevent="$store.notificationManagement.save('save')">
                <x-container :reduiceable="false" :scrollable="true" maxHeight="50vh" size="xxl">
                    <x-slot:components>
                        <x-alert variant="info" :closable="false" class="mb-4">
                            <x-slot:components>
                                <strong
                                    x-text="$store.notificationManagement.form.sent ? 'Modification du contenu envoyé' : ($store.notificationManagement.form.existing ? ($store.notificationManagement.form.sendMode ? 'Envoi d’une notification' : 'Modification du brouillon') : 'Création d’une notification')">
                                </strong>
                                <span class="ml-1"
                                    x-text="$store.notificationManagement.form.sent ? 'Les destinataires et la date d’envoi restent inchangés.' : 'Choisissez le contenu, les destinataires et les dates avant de valider.'"></span>
                            </x-slot:components>
                        </x-alert>
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                        <input type="hidden" name="id" x-model="$store.notificationManagement.form.id">

                        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                            <x-input parent_class="col" name="title" label="Titre" required maxlength="150"
                                xModel="$store.notificationManagement.form.title" />
                            <x-select parent_class="col" name="type" label="Type"
                                xModel="$store.notificationManagement.form.type"
                                :options="[['label'=>'Information','value'=>'info'],['label'=>'Succès','value'=>'success','selected'=>true],['label'=>'Avertissement','value'=>'warning'],['label'=>'Alerte','value'=>'alert'],['label'=>'Erreur','value'=>'danger'],['label'=>'En attente','value'=>'pending'],['label'=>'Système','value'=>'system'],]" />
                        </div>
                        <x-textarea parent_class="my-2" name="message" label="Message" required rows="4"
                            maxlength="5000" :attributes="['x-model'=>'$store.notificationManagement.form.message']" />
                        <x-input parent_class="my-2" name="url" label="Lien (facultatif)"
                            placeholder="https://… ou /chemin-interne"
                            :attributes="['x-model'=>'$store.notificationManagement.form.url']" />

                        <fieldset x-show="!$store.notificationManagement.form.sent"
                            class="space-y-4 rounded-xl border border-gray-200 p-4 my-2 dark:border-gray-700">
                            <legend class="px-2 text-sm font-semibold">Audiences</legend>
                            <x-checkbox :passed="!$canBroadcast" name="broadcast" label="Tous les utilisateurs actifs"
                                value="1" :attributes="['x-model'=>'$store.notificationManagement.form.broadcast']" />
                            <div class="grid gap-4 md:grid-cols-2">
                                <label class="flex flex-col gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                                    Rôles
                                    <select name="role_ids[]" multiple size="5"
                                        x-model.number="$store.notificationManagement.form.role_ids"
                                        class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-600 dark:bg-gray-700">
                                        <?php foreach ($roles as $role): ?>
                                            <option value="<?= (int) $role->getKey() ?>">
                                                <?= $escape($role->getAttribute('name')) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="text-xs font-normal text-gray-500">Ctrl/Cmd permet plusieurs
                                        sélections.</span>
                                </label>
                                <label class="flex flex-col gap-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                                    Groupes
                                    <select name="group_ids[]" multiple size="5"
                                        x-model.number="$store.notificationManagement.form.group_ids"
                                        class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-600 dark:bg-gray-700">
                                        <?php foreach ($groups as $group): ?>
                                            <option value="<?= (int) $group->getKey() ?>">
                                                <?= $escape($group->getAttribute('name')) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                            <div>
                                <label class="text-sm font-medium text-gray-700 dark:text-gray-200"
                                    for="notification-user-search">Utilisateurs spécifiques</label>
                                <input id="notification-user-search" type="search" autocomplete="off"
                                    x-model="$store.notificationManagement.search"
                                    @input.debounce.300ms="$store.notificationManagement.searchRecipients()"
                                    class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-600 dark:bg-gray-700"
                                    placeholder="Nom ou nom d’utilisateur (2 caractères minimum)">
                                <p class="mt-1 text-xs text-gray-500"
                                    x-text="$store.notificationManagement.recipientMessage">
                                </p>
                                <div class="mt-2 max-h-40 space-y-1 overflow-y-auto">
                                    <template x-for="recipient in $store.notificationManagement.recipientResults"
                                        :key="recipient.id">
                                        <label
                                            class="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm hover:bg-slate-50 dark:hover:bg-slate-700">
                                            <input type="checkbox"
                                                :checked="$store.notificationManagement.hasRecipient(recipient.id)"
                                                @change="$store.notificationManagement.toggleRecipient(recipient)">
                                            <span x-text="`${recipient.name} (@${recipient.username})`"></span>
                                        </label>
                                    </template>
                                </div>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <template x-for="recipient in $store.notificationManagement.form.users"
                                        :key="recipient.id">
                                        <span
                                            class="inline-flex items-center gap-2 rounded-full bg-indigo-50 px-3 py-1 text-xs text-indigo-800 dark:bg-indigo-500/10 dark:text-indigo-300">
                                            <span x-text="`${recipient.name} (@${recipient.username})`"></span>
                                            <button type="button" class="font-bold"
                                                @click="$store.notificationManagement.removeRecipient(recipient.id)"
                                                aria-label="Retirer">×</button>
                                        </span>
                                    </template>
                                </div>
                                <template x-for="id in $store.notificationManagement.form.user_ids" :key="id">
                                    <input type="hidden" name="user_ids[]" :value="id">
                                </template>
                            </div>
                        </fieldset>

                        <div x-show="!$store.notificationManagement.form.sent"
                            class="grid grid-cols-1 gap-6 md:grid-cols-2">
                            <x-input name="scheduled_at" type="datetime-local" label="Programmer l’envoi"
                                :attributes="['x-model'=>'$store.notificationManagement.form.scheduled_at']" />
                            <x-input name="expires_at" type="datetime-local" label="Expiration"
                                :attributes="['x-model'=>'$store.notificationManagement.form.expires_at']" />
                        </div>
                        <p class="my-1 text-xs text-gray-500">La programmation s’applique lors de l’envoi. L’expiration
                            doit
                            être
                            postérieure à l’envoi.</p>
                    </x-slot:components>
                    <x-slot:footer>
                        <div class="card-actions justify-end">
                            <x-button class="cancel" label="Annuler" type="button" :icon="['name' => 'cancel']"
                                :attributes="['@click'=>'$store.notificationManagement.closeEditor()']" />
                            <?php if ($canCreate): ?>
                                <button type="button" @click="$store.notificationManagement.save('save')"
                                    :disabled="$store.notificationManagement.submitting"
                                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">
                                    <span
                                        x-text="$store.notificationManagement.form.sent ? 'Enregistrer les modifications' : 'Enregistrer le brouillon'"></span>
                                </button>
                            <?php endif; ?>
                            <?php if ($canSend): ?>
                                <button type="button" @click="$store.notificationManagement.save('send')"
                                    x-show="!$store.notificationManagement.form.sent"
                                    :disabled="$store.notificationManagement.submitting || $store.notificationManagement.form.sent"
                                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">
                                    <i class="fa-solid fa-paper-plane mr-1"></i> Envoyer / programmer
                                </button>
                            <?php endif; ?>
                        </div>
                    </x-slot:footer>
                </x-container>
            </form>
        </x-slot:components>

    </x-modal>

    <x-modal id="notification-delete" title="Supprimer définitivement ?" open="deleteOpen"
        store="$store.notificationManagement" size="sm">
        <div class="space-y-4">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                <span x-show="$store.notificationManagement.deleteIds.length === 1">
                    La notification <strong x-text="$store.notificationManagement.deleteTitle"></strong> et toutes ses
                    données associées seront supprimées définitivement de la base de données.
                </span>
                <span x-show="$store.notificationManagement.deleteIds.length > 1">
                    Les <strong x-text="$store.notificationManagement.deleteIds.length"></strong> notifications
                    sélectionnées et toutes leurs données associées seront supprimées définitivement de la base de
                    données.
                </span>
                Cette action est irréversible.
            </p>
            <div class="card-actions justify-end">
                <x-button class="cancel" label="Annuler" type="button" :icon="['name' => 'cancel']"
                    :attributes="['@click'=>'$store.notificationManagement.deleteOpen = false']" />
                <x-button class="delete" label="Supprimer" :icon="['name' => 'trash']" type="button"
                    :attributes="['@click'=>'$store.notificationManagement.deleteNotification()']" />
            </div>
        </div>
    </x-modal>

    <div x-show="$store.notificationManagement.detailsOpen" x-cloak
        class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 px-4 py-6"
        @click.self="$store.notificationManagement.closeDetails()"
        @keydown.escape.window="$store.notificationManagement.closeDetails()">
        <section
            class="w-full max-w-2xl overflow-hidden  border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-800">
            <header class="flex items-start justify-between border-b border-slate-200 px-6 py-4 dark:border-slate-700">
                <div class="min-w-0 pr-4">
                    <h2 class="text-lg font-semibold text-slate-900 dark:text-white"
                        x-text="$store.notificationManagement.detailNotification?.title || '(Sans titre)'"></h2>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                        <span x-text="$store.notificationManagement.detailNotification?.type || ''"></span>
                        <span class="mx-1">·</span>
                        <span
                            x-text="$store.notificationManagement.detailNotification?.creator_name || 'Système'"></span>
                    </p>
                </div>
                <button type="button" @click="$store.notificationManagement.closeDetails()"
                    class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-700"
                    aria-label="Fermer">✕</button>
            </header>
            <div class="max-h-[65vh] space-y-4 overflow-y-auto px-6 py-5">
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Message
                    </h3>
                    <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-6 text-slate-800 dark:text-slate-200"
                        x-text="$store.notificationManagement.detailNotification?.message || '—'"></p>
                </div>
                <div
                    x-show="$store.notificationManagement.safeNotificationUrl($store.notificationManagement.detailNotification)">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Lien
                    </h3>
                    <a :href="$store.notificationManagement.safeNotificationUrl($store.notificationManagement.detailNotification)"
                        target="_blank" rel="noopener noreferrer"
                        class="mt-1 block break-all text-sm text-blue-600 hover:underline dark:text-blue-400"
                        x-text="$store.notificationManagement.safeNotificationUrl($store.notificationManagement.detailNotification)"></a>
                </div>
                <dl class="grid gap-3 border-t border-slate-200 pt-4 text-sm dark:border-slate-700 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">État</dt>
                        <dd class="mt-1 text-slate-800 dark:text-slate-200"
                            x-text="$store.notificationManagement.stateLabel($store.notificationManagement.detailNotification)">
                        </dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Audience</dt>
                        <dd class="mt-1 flex flex-wrap gap-1">
                            <template
                                x-for="label in $store.notificationManagement.audienceLabels($store.notificationManagement.detailNotification)"
                                :key="label">
                                <span
                                    class="rounded bg-indigo-50 px-2 py-0.5 text-xs text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300"
                                    x-text="label"></span>
                            </template>
                        </dd>
                    </div>
                    <div x-show="$store.notificationManagement.detailNotification?.sent_at" class="sm:col-span-2">
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Lecture</dt>
                        <dd class="mt-1 text-slate-800 dark:text-slate-200"
                            x-text="`${$store.notificationManagement.detailNotification?.stats?.read ?? 0} lus sur ${$store.notificationManagement.detailNotification?.stats?.total ?? 0} destinataires · ${$store.notificationManagement.detailNotification?.stats?.dismissed ?? 0} masquées`">
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Créée le</dt>
                        <dd class="mt-1 text-slate-800 dark:text-slate-200"
                            x-text="$store.notificationManagement.detailNotification?.created_at || '—'"></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Programmée le</dt>
                        <dd class="mt-1 text-slate-800 dark:text-slate-200"
                            x-text="$store.notificationManagement.detailNotification?.scheduled_at || '—'"></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Expire le</dt>
                        <dd class="mt-1 text-slate-800 dark:text-slate-200"
                            x-text="$store.notificationManagement.detailNotification?.expires_at || '—'"></dd>
                    </div>
                </dl>
            </div>
            <footer class="flex justify-end border-t border-slate-200 px-6 py-4 dark:border-slate-700">
                <button type="button" @click="$store.notificationManagement.closeDetails()"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700">
                    Fermer
                </button>
            </footer>
        </section>
    </div>
    <div x-show="$store.notificationManagement.receiversOpen" x-cloak
        class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 px-4 py-6"
        @click.self="$store.notificationManagement.closeReceivers()"
        @keydown.escape.window="$store.notificationManagement.closeReceivers()">
        <section
            class="w-full max-w-3xl overflow-hidden border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-800">
            <header class="flex items-start justify-between border-b border-slate-200 px-6 py-4 dark:border-slate-700">
                <div class="min-w-0 pr-4">
                    <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Destinataires</h2>
                    <p class="mt-1 truncate text-sm text-slate-500 dark:text-slate-400"
                        x-text="$store.notificationManagement.receiversNotification?.title"></p>
                </div>
                <button type="button" @click="$store.notificationManagement.closeReceivers()"
                    class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-700"
                    aria-label="Fermer">✕</button>
            </header>

            <div class="space-y-3 px-6 py-4">
                <div class="flex flex-wrap gap-2">
                    <template x-for="tab in $store.notificationManagement.receiverTabs()" :key="tab.key">
                        <button type="button" @click="$store.notificationManagement.setReceiversState(tab.key)"
                            class="rounded-full border px-3 py-1 text-xs font-medium" :class="$store.notificationManagement.receiversState === tab.key
                            ? 'border-blue-600 bg-blue-600 text-white'
                            : 'border-slate-300 text-slate-700 dark:border-slate-600 dark:text-slate-200'">
                            <span x-text="tab.label"></span>
                            <span class="ml-1 opacity-80" x-text="tab.count"></span>
                        </button>
                    </template>
                </div>
                <input type="search" x-model="$store.notificationManagement.receiversSearch"
                    @input.debounce.300ms="$store.notificationManagement.loadReceivers(1)"
                    placeholder="Rechercher un nom ou un nom d’utilisateur"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-700">

                <div class="max-h-[50vh] overflow-y-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead
                            class="sticky top-0 bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-900 dark:text-slate-400">
                            <tr>
                                <th class="px-3 py-2">Utilisateur</th>
                                <th class="px-3 py-2">Reçue</th>
                                <th class="px-3 py-2">Lecture</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                            <template x-for="receiver in $store.notificationManagement.receivers" :key="receiver.id">
                                <tr>
                                    <td class="px-3 py-2">
                                        <div class="font-medium text-slate-900 dark:text-white" x-text="receiver.name">
                                        </div>
                                        <div class="text-xs text-slate-500" x-text="'@' + receiver.username"></div>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2 text-slate-600 dark:text-slate-300"
                                        x-text="receiver.received_at"></td>
                                    <td class="whitespace-nowrap px-3 py-2">
                                        <span x-show="receiver.read_at"
                                            class="rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-800"
                                            x-text="'Lue · ' + receiver.read_at"></span>
                                        <span x-show="!receiver.read_at"
                                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">Non
                                            lue</span>
                                        <span x-show="receiver.dismissed_at"
                                            class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-800"
                                            x-text="'Masquée · ' + receiver.dismissed_at"></span>
                                    </td>
                                </tr>
                            </template>
                            <tr
                                x-show="$store.notificationManagement.receivers.length === 0 && !$store.notificationManagement.receiversLoading">
                                <td colspan="3" class="px-3 py-8 text-center text-slate-500">Aucun destinataire.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="flex items-center justify-between text-xs text-slate-500">
                    <span x-text="`${$store.notificationManagement.receiversTotal} résultat(s)`"></span>
                    <div class="flex items-center gap-2">
                        <button type="button"
                            class="rounded border border-slate-300 px-2 py-1 disabled:opacity-40 dark:border-slate-600"
                            :disabled="$store.notificationManagement.receiversPage <= 1"
                            @click="$store.notificationManagement.loadReceivers($store.notificationManagement.receiversPage - 1)">Précédent</button>
                        <span
                            x-text="`${$store.notificationManagement.receiversPage} / ${$store.notificationManagement.receiversLastPage}`"></span>
                        <button type="button"
                            class="rounded border border-slate-300 px-2 py-1 disabled:opacity-40 dark:border-slate-600"
                            :disabled="$store.notificationManagement.receiversPage >= $store.notificationManagement.receiversLastPage"
                            @click="$store.notificationManagement.loadReceivers($store.notificationManagement.receiversPage + 1)">Suivant</button>
                    </div>
                </div>
            </div>
        </section>
    </div>
</section>