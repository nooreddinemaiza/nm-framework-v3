<x-container :reduiceable="false" :attributes="$cardAttributes" size="">
    <x-slot:actions :passed="empty($errors['infos_edit'])">
        <x-alert :variant="$errors['infos_edit']['variant'] ?? 'warning'"
            :message="$errors['infos_edit']['message'] ?? ''" :dismissible="false" />
    </x-slot:actions>
    <x-slot:components :passed="!in_array('account.update',$admin_permissions)">
        <form x-show="openEdit" action="/dashboard/account/infos/edit" method="post">
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <x-input name="name" :value="$oldData['name'] ?? $user['name']" type="text" label="Nom et Prénom"
                    placeholder="Maiza Nour-eddine" :required="true" :error="$errors['name'] ?? ''" />
                <x-input name="username" :value="$oldData['username'] ?? $user['username']" type="text"
                    label="Nom d'utilisateur" placeholder="nooreddinemiza" :required="true"
                    :error="$errors['username'] ?? ''" />
                <x-input name="email" :value="$oldData['email'] ?? $user['email']" type="email" label="Adresse e-mail"
                    placeholder="nooreddinemiza@example.com" :required="true" :error="$errors['email'] ?? ''" />
                <x-input name="phone" :value="$oldData['phone'] ?? $user['phone']" type="phone"
                    label="Numéro de téléphone" :error="$errors['phone'] ?? []" />
            </div>
            <div class="card-actions">
                <x-button label="Enregistrer" type="submit" class="save" />
                <x-button :passed="!in_array('account.image_update',$admin_permissions)" label="Image de profil"
                    type="button" class="edit" :attributes="['@click'=>'changeAvatar=true;']" />
                <x-button label="Annuler" type="button" class="cancel" :attributes="['@click'=>'openEdit=false;']" />
            </div>
        </form>
    </x-slot:components>
    <x-slot:components :attributes="['x-show'=>'!openEdit']">
        <x-alert :passed="$is_super || in_array('account.update',$admin_permissions)" variant="warning"
            message="Vous n'avez pas les permissions nécessaires pour modifier ces informations."
            :dismissible="false" />
        <section
            class="w-full overflow-hidden  bg-white shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
            <!-- En-tête -->
            <div class="px-6 pt-6 pb-5 border-b border-gray-100 bg-gray-50/60 dark:border-gray-700 dark:bg-gray-900/30">
                <div class="flex items-center gap-4">
                    @if(!empty($user['profile_image']))
                    <img src="/dashboard/assets/profile-image/{{ $user['profile_image'] }}"
                        alt="{{ $user['name'] ?? $user['username'] ?? '' }}"
                        class="object-cover w-16 h-16 rounded-full shadow ring-2 ring-white dark:ring-gray-700">
                    @else
                    <div
                        class="flex items-center justify-center w-16 h-16 text-xl font-semibold text-indigo-700 bg-indigo-100 rounded-full shadow ring-2 ring-white dark:bg-indigo-900/40 dark:text-indigo-300 dark:ring-gray-700">
                        {{ mb_strtoupper(mb_substr($user['name'] ?? $user['username'] ?? '?', 0, 1)) }}
                    </div>
                    @endif

                    <div class="min-w-0">
                        <h3 class="text-lg font-semibold text-gray-900 truncate dark:text-gray-100">
                            {{ $user['name'] ?? $user['username'] ?? 'Utilisateur' }}
                        </h3>
                        <p class="flex items-center gap-1.5 text-sm text-gray-500 truncate dark:text-gray-400">
                            <span>&#64;{{ $user['username'] ?? '' }}</span>
                            <span class="text-gray-300 dark:text-gray-600">•</span>
                            <span>#{{ $user['id'] ?? '' }}</span>
                        </p>
                    </div>
                </div>

                <!-- Badges -->
                <div class="flex flex-wrap gap-2 mt-4">
                    @if(!empty($user['is_active']))
                    <span
                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>
                        Actif
                    </span>
                    @else
                    <span
                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span>
                        Inactif
                    </span>
                    @endif

                    @if(!empty($user['role']))
                    <span
                        class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300">
                        {{ $user['role'] }}
                    </span>
                    @else
                    <span
                        class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400">
                        Aucun rôle attribué
                    </span>
                    @endif

                    @if(!empty($user['uses_tfa']))
                    <span
                        class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300">
                        2FA activée
                    </span>
                    @else
                    <span
                        class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                        2FA désactivée
                    </span>
                    @endif
                </div>
            </div>

            <!-- Détails -->
            <dl class="px-6 py-2 text-sm divide-y divide-gray-100 dark:divide-gray-700">
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-gray-500 dark:text-gray-400">Adresse e-mail</dt>
                    <dd class="font-medium text-right text-gray-900 truncate dark:text-gray-100">
                        {{ $user['email'] ?? '—' }}
                    </dd>
                </div>

                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-gray-500 dark:text-gray-400">E-mail vérifié</dt>
                    <dd class="text-right">
                        @if(!empty($user['email_verified_at']))
                        <span class="inline-flex items-center gap-1 font-medium text-green-600 dark:text-green-400">
                            <svg class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd"
                                    d="M16.7 5.3a1 1 0 010 1.4l-7.5 7.5a1 1 0 01-1.4 0L3.3 9.7a1 1 0 111.4-1.4l3.8 3.8 6.8-6.8a1 1 0 011.4 0z"
                                    clip-rule="evenodd" />
                            </svg>
                            Vérifié
                        </span>
                        @else
                        <span class="inline-flex items-center gap-1 font-medium text-red-500 dark:text-red-400">
                            <svg class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd"
                                    d="M4.3 4.3a1 1 0 011.4 0L10 8.6l4.3-4.3a1 1 0 111.4 1.4L11.4 10l4.3 4.3a1 1 0 01-1.4 1.4L10 11.4l-4.3 4.3a1 1 0 01-1.4-1.4L8.6 10 4.3 5.7a1 1 0 010-1.4z"
                                    clip-rule="evenodd" />
                            </svg>
                            Non vérifié
                        </span>
                        @endif
                    </dd>
                </div>

                @if(!empty($user['uses_tfa']))
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-gray-500 dark:text-gray-400">Méthode 2FA</dt>
                    <dd class="font-medium text-gray-900 dark:text-gray-100">
                        {{ $user['tfa_method'] ?? '—' }}
                    </dd>
                </div>
                @endif

                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="text-gray-500 dark:text-gray-400">Créé le</dt>
                    <dd class="font-medium text-gray-900 dark:text-gray-100">
                        @if(!empty($user['created_at']))
                        {{ \Core\Support\Date::toFrenchFormat($user['created_at']) }}
                        @else
                        —
                        @endif
                    </dd>
                </div>
            </dl>
            <x-button :passed="!in_array('account.update',$admin_permissions)" label="Modifier" type="button"
                class="edit" parent_class="mx-auto flex justify-center my-2"
                :attributes="['@click'=>'openEdit=true;']" />
        </section>
    </x-slot:components>
    <x-slot:components
        :passed="!$is_super && (!in_array('account.update',$admin_permissions) && !in_array('account.image_update',$admin_permissions))">
        <x-modal title="Modifiez votre photo de profil" open="changeAvatar" :closable="false" :hang="true">
            <x-alert :passed="empty($errors['avatarModal'])" :variant="$errors['avatarModal']['variant'] ?? 'warning'"
                :message="$errors['avatarModal']['message'] ?? ''" :dismissible="false" />
            <x-form action="/dashboard/account/infos/avatar/edit" method="post" enctype="multipart/form-data">
                <x-slot:components>
                    <x-file-upload name="avatar" id="avatar-upload" label="Photo de profil" :multiple="false"
                        accept="image/*" :maxSize="2" :allowed-extensions="['.jpg', '.jpeg', '.png', '.gif']"
                        preview="true" required="true"
                        :currentImage="$user['profile_image'] ? ('/dashboard/assets/profile-image/'.$user['profile_image'] ) : ''"
                        :compact="true" :error="$errors['avatar'] ?? ''" />
                </x-slot:components>
                <x-slot:footer>
                    <x-button label="Modifier" type="submit" class="save" />
                    <x-button label="Annuler" type="button" class="cancel"
                        :attributes="['@click'=>'changeAvatar=false;']" />
                </x-slot:footer>
            </x-form>
        </x-modal>
    </x-slot:components>
</x-container>