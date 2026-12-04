@cdn('scripts','/dashboard/assets/scripts/settings-client.js')
@cdn('scripts','/dashboard/assets/scripts/application-settings.js')

<?php
/**
 * Variables attendues :
 *   $application ['name','slogan','url','timezone','environment','debug',
 *                 'session_lifetime','session_idle_timeout','session_same_site',
 *                 'session_secure_cookie','session_domain']
 *   $configured  bool  l'étape « application » a déjà été enregistrée
 */
$initial = $application ?? [];
$initialAttr = (
    json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS)
);
$input = 'block w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 placeholder-gray-400 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 dark:placeholder-gray-500 dark:focus:border-indigo-400 dark:focus:ring-indigo-400/30';
$label = 'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300';
$card = 'rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900/60';
$errorBorder = 'border-red-500 focus:border-red-500 focus:ring-red-500/30';
$errorText = 'mt-1.5 text-xs text-red-600 dark:text-red-400';

$esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$consoleCredentials = $console_credentials ?? [];
$credentialFeedback = $consoleCredentials['feedback'] ?? null;

/** Champ texte lié à $store.application.form.<name>. Options : type, required, hint (expression Alpine), placeholder, inputmode, span. */
$field = static function (string $name, string $text, array $o = []) use ($input, $label, $errorBorder, $errorText, $esc): void {
    $id = 'app-' . str_replace('_', '-', $name);
    $type = $o['type'] ?? 'text';
    $placeholder = isset($o['placeholder']) ? ' placeholder="' . $esc($o['placeholder']) . '"' : '';
    $mode = isset($o['inputmode']) ? ' inputmode="' . $esc($o['inputmode']) . '"' : '';
    $span = !empty($o['span']) ? ' class="sm:col-span-2"' : '';
    ?>
    <div<?= $span ?>>
        <label for="<?= $id ?>" class="<?= $label ?>"><?= $esc($text) ?><?php if (!empty($o['required'])): ?> <span
                    class="text-red-500">*</span><?php endif ?></label>
        <input id="<?= $id ?>" type="<?= $type ?>" autocomplete="off" <?= $mode . $placeholder ?>
            x-model="$store.application.form.<?= $name ?>" class="<?= $input ?>"
            :class="$store.application.errors.<?= $name ?> && '<?= $errorBorder ?>'" />
        <?php if (!empty($o['hint'])): ?>
            <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400" x-text="<?= $o['hint'] ?>"></p>
        <?php endif ?>
        <p x-show="$store.application.errors.<?= $name ?>" x-text="($store.application.errors.<?= $name ?> || [])[0]"
            class="<?= $errorText ?>"></p>
        </div>
        <?php
};

/** Interrupteur lié à $store.application.form.<name>. */
$switch = static function (string $name, string $title, string $help) use ($errorText): void {
    ?>
        <div>
            <div
                class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-950/40">
                <div>
                    <p class="text-sm font-medium text-gray-900 dark:text-white"><?= $title ?></p>
                    <p class="text-xs text-gray-500 dark:text-gray-400"><?= $help ?></p>
                </div>
                <button type="button" role="switch" :aria-checked="$store.application.form.<?= $name ?>"
                    @click="$store.application.form.<?= $name ?> = !$store.application.form.<?= $name ?>"
                    class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500/40"
                    :class="$store.application.form.<?= $name ?> ? 'bg-indigo-600 dark:bg-indigo-500' : 'bg-gray-300 dark:bg-gray-700'">
                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                        :class="$store.application.form.<?= $name ?> ? 'translate-x-5' : 'translate-x-0'"></span>
                </button>
            </div>
            <p x-show="$store.application.errors.<?= $name ?>" x-text="($store.application.errors.<?= $name ?> || [])[0]"
                class="<?= $errorText ?>"></p>
        </div>
        <?php
};
?>

    <x-container :reduiceable="false" :scrollable="true" class="mx-auto w-full" maxHeight="88vh" size="xxl"
        :padded="false">
        <x-slot:components class="flex flex-shrink-0 items-center justify-between gap-2 my-3 mx-2">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">Application</h1>
                <p class="mt-1 max-w-2xl text-sm text-gray-600 dark:text-gray-400">
                    Identité, environnement et réglages de session de l'application.
                </p>
            </div>

            <div class="inline-flex items-center gap-2 self-start rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 ring-inset"
                :class="{
                'bg-gray-100 text-gray-700 ring-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-700': $store.application.stored.environment === 'local',
                'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30': $store.application.stored.environment === 'staging',
                'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30': $store.application.stored.environment === 'production',
            }">
                <span class="h-2 w-2 rounded-full" :class="{
                'bg-gray-400': $store.application.stored.environment === 'local',
                'bg-amber-500': $store.application.stored.environment === 'staging',
                'bg-emerald-500': $store.application.stored.environment === 'production',}"></span>
                <span x-text="$store.application.environmentLabel"></span>
            </div>
        </x-slot:components>
        <x-slot:components class="mx-3"
            :attributes="['x-data'=>'','x-init'=>'$store.application.hydrate(JSON.parse($el.dataset.initial))','data-initial'=>$initialAttr]">

            <!-- Bandeau : debug en production -->
            <div x-cloak x-show="$store.application.riskyDebug" x-transition
                class="mb-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
                <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
                <p class="flex-1">Le mode debug est actif alors que l'environnement est <strong>production</strong> :
                    des erreurs détaillées peuvent être exposées aux visiteurs.</p>
            </div>

            <!-- Avertissements renvoyés par le serveur -->
            <div x-cloak x-show="$store.application.warnings.length" x-transition
                class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                <div class="flex items-start gap-3">
                    <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
                    <ul class="flex-1 list-disc space-y-1 pl-4">
                        <template x-for="w in $store.application.warnings" :key="w">
                            <li x-text="w"></li>
                        </template>
                    </ul>
                    <button type="button" @click="$store.application.warnings = []" aria-label="Fermer"
                        class="text-amber-600 transition hover:text-amber-900 dark:text-amber-300 dark:hover:text-white">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>

            <?php if (is_array($application_logo_feedback ?? null)): ?>
                <?php
                $logoFeedbackMessage = (string) (
                    $application_logo_feedback['success']
                    ?? $application_logo_feedback['error']
                    ?? ''
                );
                $logoFeedbackIsError = isset($application_logo_feedback['error']);
                ?>
                <?php if ($logoFeedbackMessage !== ''): ?>
                    <p role="<?= $logoFeedbackIsError ? 'alert' : 'status' ?>"
                        class="mb-5 rounded-lg border p-3 text-sm <?= $logoFeedbackIsError
                            ? 'border-red-300 bg-red-50 text-red-800 dark:border-red-700 dark:bg-red-950 dark:text-red-100'
                            : 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-100' ?>">
                        <?= $esc($logoFeedbackMessage) ?>
                    </p>
                <?php endif ?>
            <?php endif ?>

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="space-y-6 lg:col-span-2">

                    <x-container title="Logo de l’application" reduiceable :scrollable="false"
                        :class="$card" size="xxl" :padded="false">
                        <form method="post" action="/dashboard/settings/application/logo" enctype="multipart/form-data"
                            class="space-y-4 p-6">
                            <input type="hidden" name="csrf_token"
                                value="<?= $esc((string) ($csrf_token ?? '')) ?>">
                            <div class="flex items-center gap-4">
                                <div
                                    class="grid h-20 w-20 place-items-center overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
                                    <img src="<?= $esc((string) ($application_logo ?? '/assets/image/logo.png')) ?>"
                                        alt="Logo actuel de l’application" class="max-h-full max-w-full object-contain">
                                </div>
                                <p class="max-w-xl text-sm text-gray-600 dark:text-gray-400">
                                    Ce logo est utilisé dans la navigation du site et du tableau de bord. Formats :
                                    JPG, PNG, GIF ou WebP, jusqu’à 5 Mo.
                                </p>
                            </div>
                            <x-file-upload name="logo" id="application-logo-upload" label="Nouvelle image du logo"
                                :multiple="false" accept="image/*" :maxSize="5"
                                :allowed-extensions="['.jpg', '.jpeg', '.png', '.gif', '.webp']"
                                preview="true" required="true"
                                :currentImage="$application_logo ?? '/assets/image/logo.png'" :compact="true" />
                            <div class="flex justify-end">
                                <button type="submit"
                                    class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                    <i class="fa-solid fa-image"></i>
                                    Mettre à jour le logo
                                </button>
                            </div>
                        </form>
                    </x-container>

                    <form @submit.prevent="$store.application.save()">
                        <!-- Identité -->
                        <x-container title="Informations principales" reduiceable :scrollable="false" :class="$card. ' my-4'"
                            size="xxl" :padded="false">

                            <div class="border-b border-gray-200 px-6 py-5 dark:border-gray-800">
                                <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">Nom, adresse publique et
                                    fuseau
                                    horaire.</p>
                            </div>
                            <div class="grid gap-5 p-6 sm:grid-cols-2">
                                <?php $field('name', "Nom de l'application", ['required' => true]) ?>
                                <?php $field('slogan', 'Slogan', ['required' => true]) ?>
                                <?php $field('url', 'URL', ['required' => true, 'type' => 'url', 'placeholder' => 'https://exemple.com']) ?>

                                <div>
                                    <label for="app-timezone" class="<?= $label ?>">Fuseau horaire <span
                                            class="text-red-500">*</span></label>
                                    <select id="app-timezone" x-model="$store.application.form.timezone"
                                        class="<?= $input ?>"
                                        :class="$store.application.errors.timezone && '<?= $errorBorder ?>'">
                                        <?php foreach (\DateTimeZone::listIdentifiers() as $tz): ?>
                                            <option value="<?= $esc($tz) ?>">
                                                <?= $esc($tz) ?>
                                            </option>
                                        <?php endforeach ?>
                                    </select>
                                    <p x-show="$store.application.errors.timezone"
                                        x-text="($store.application.errors.timezone || [])[0]"
                                        class="<?= $errorText ?>">
                                    </p>
                                </div>

                                <div class="sm:col-span-2">
                                    <label for="app-environment" class="<?= $label ?>">Environnement <span
                                            class="text-red-500">*</span></label>
                                    <select id="app-environment" x-model="$store.application.form.environment"
                                        class="<?= $input ?>"
                                        :class="$store.application.errors.environment && '<?= $errorBorder ?>'">
                                        <option value="local">Local</option>
                                        <option value="staging">Préproduction (staging)</option>
                                        <option value="production">Production</option>
                                    </select>
                                    <p x-show="$store.application.errors.environment"
                                        x-text="($store.application.errors.environment || [])[0]"
                                        class="<?= $errorText ?>">
                                    </p>
                                </div>

                                <div class="sm:col-span-2">
                                    <?php $switch('debug', 'Mode debug', "Affiche les erreurs détaillées. À réserver au développement.") ?>
                                </div>
                                <div class="sm:col-span-2">
                                    <?php $switch('cache', "Cache de l'application", "Active le cache des vues. Le cache des routes n'est généré que si aucune route ne contient de fonction anonyme. Recommandé en production.") ?>
                                </div>

                                <div class="sm:col-span-2">
                                    <label for="app-public-view-version" class="<?= $label ?>">Version des vues
                                        publiques</label>
                                    <select id="app-public-view-version"
                                        x-model="$store.application.form.public_views_version" class="<?= $input ?>">
                                        <option value="v1">Étagère — version 1</option>
                                        <option value="v2">Revue — version 2</option>
                                    </select>
                                    <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">
                                        S’applique aux pages publiques, y compris celles des services indépendants.
                                        Le tableau de bord et l’installation conservent leur apparence.
                                    </p>
                                </div>

                            </div>
                        </x-container>
                        <!-- Session -->
                        <x-container title="Session" reduiceable :scrollable="false" :class="$card. ' my-4'" size="xxl"
                            :padded="false">

                            <div class="border-b border-gray-200 px-6 py-5 dark:border-gray-800">
                                <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">Durée de vie et sécurité
                                    du
                                    cookie
                                    de session.</p>
                            </div>
                            <div class="grid gap-5 p-6 sm:grid-cols-2">
                                <?php $field('session_lifetime', 'Durée de la session (secondes)', [
                                    'required' => true,
                                    'inputmode' => 'numeric',
                                    'hint' => "'= ' + (\$store.application.human(\$store.application.form.session_lifetime) || '—')",
                                ]) ?>
                                <?php $field('session_idle_timeout', "Délai d'inactivité (secondes)", [
                                    'required' => true,
                                    'inputmode' => 'numeric',
                                    'hint' => "'= ' + (\$store.application.human(\$store.application.form.session_idle_timeout) || '—')",
                                ]) ?>

                                <div>
                                    <label for="app-session-same-site" class="<?= $label ?>">SameSite</label>
                                    <select id="app-session-same-site"
                                        x-model="$store.application.form.session_same_site" class="<?= $input ?>"
                                        :class="$store.application.errors.session_same_site && '<?= $errorBorder ?>'">
                                        <option value="Lax">Lax (recommandé)</option>
                                        <option value="Strict">Strict</option>
                                        <option value="None">None (HTTPS requis)</option>
                                    </select>
                                    <p x-show="$store.application.errors.session_same_site"
                                        x-text="($store.application.errors.session_same_site || [])[0]"
                                        class="<?= $errorText ?>"></p>
                                </div>
                                <?php $field('session_domain', 'Domaine du cookie (optionnel)', ['placeholder' => 'exemple.com']) ?>

                                <div class="sm:col-span-2">
                                    <?php $switch('session_secure_cookie', 'Cookie sécurisé', 'Le cookie de session n\'est envoyé qu\'en HTTPS.') ?>
                                    <p x-cloak x-show="$store.application.insecureCookie"
                                        class="mt-1.5 text-xs text-amber-600 dark:text-amber-400">
                                        L'URL est en HTTPS : activez le cookie sécurisé.
                                    </p>
                                </div>
                            </div>
                        </x-container>

                        <div class="flex items-center justify-end">
                            <button type="submit" :disabled="$store.application.loading.save"
                                class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                <i class="fa-solid"
                                    :class="$store.application.loading.save ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                                Enregistrer
                            </button>
                        </div>
                    </form>


                    <x-container title="Identifiants console" :passed="empty($can_manage_console_credentials)"
                        reduiceable :scrollable="false" :class="$card" size="xxl" :padded="false">
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                            L'identité console est indépendante des comptes applicatifs. Son renouvellement révoque les
                            sessions
                            d'installation.
                        </p>
                        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-gray-500 dark:text-gray-400">Login actuel</dt>
                                <dd class="font-medium text-gray-900 dark:text-gray-100">
                                    <?= $esc((string) ($consoleCredentials['username'] ?? 'Non configuré')) ?>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-gray-500 dark:text-gray-400">Dernière modification</dt>
                                <dd class="font-medium text-gray-900 dark:text-gray-100">
                                    <?= $esc((string) ($consoleCredentials['updated_at'] ?? 'Inconnue')) ?>
                                </dd>
                            </div>
                        </dl>

                        <?php if (is_array($credentialFeedback) && isset($credentialFeedback['credentials'])): ?>
                            <div
                                class="mt-4 rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-100">
                                <p class="font-semibold">Informations renouvelées — affichées une seule fois</p>
                                <p class="mt-2">Login :
                                    <code><?= $esc((string) $credentialFeedback['credentials']['username']) ?></code>
                                </p>
                                <?php if (isset($credentialFeedback['credentials']['password'])): ?>
                                    <p>Mot de passe :
                                        <code><?= $esc((string) $credentialFeedback['credentials']['password']) ?></code>
                                    </p>
                                    <p class="mt-2">Conservez le mot de passe maintenant : il ne pourra pas être relu.</p>
                                <?php else: ?>
                                    <p class="mt-2">Le mot de passe reste inchangé. Les anciennes sessions ont été révoquées.
                                    </p>
                                <?php endif ?>
                            </div>
                        <?php elseif (is_array($credentialFeedback) && isset($credentialFeedback['error'])): ?>
                            <p role="alert"
                                class="mt-4 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:border-red-700 dark:bg-red-950 dark:text-red-100">
                                <?= $esc((string) $credentialFeedback['error']) ?>
                            </p>
                        <?php endif ?>

                        <form method="post" action="/dashboard/settings/application/console-credentials"
                            class="mt-5 max-w-xl space-y-3">
                            <input type="hidden" name="csrf_token" value="<?= $esc((string) ($csrf_token ?? '')) ?>">
                            <label for="console-current-password" class="<?= $label ?>">Mot de passe actuel du super
                                administrateur</label>
                            <input id="console-current-password" name="current_password" type="password" required
                                autocomplete="current-password" class="<?= $input ?>">
                            <label for="console-new-username" class="<?= $label ?>">Nouveau login console
                                (optionnel)</label>
                            <input id="console-new-username" name="new_username" type="text" autocomplete="off"
                                placeholder="Laisser vide pour renouveler aussi le mot de passe" class="<?= $input ?>">
                            <p class="text-xs text-gray-500 dark:text-gray-400">La confirmation récente du super
                                administrateur
                                est exigée pour cette opération.</p>
                            <button type="submit"
                                class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-indigo-500">
                                Générer de nouveaux identifiants console
                            </button>
                        </form>
                    </x-container>
                </div>
                <!-- Colonne latérale -->
                <aside class="space-y-6">
                    <section class="<?= $card ?> p-6">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">État</h2>
                        <dl class="mt-4 space-y-3 text-sm">
                            <div class="flex items-center justify-between">
                                <dt class="text-gray-500 dark:text-gray-400">Environnement</dt>
                                <dd class="font-medium text-gray-900 dark:text-gray-100"
                                    x-text="$store.application.environmentLabel"></dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-gray-500 dark:text-gray-400">Debug</dt>
                                <dd class="font-medium"
                                    :class="$store.application.form.debug ? 'text-amber-600 dark:text-amber-400' : 'text-gray-900 dark:text-gray-100'"
                                    x-text="$store.application.form.debug ? 'Activé' : 'Désactivé'"></dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-gray-500 dark:text-gray-400">Cookie sécurisé</dt>
                                <dd class="font-medium text-gray-900 dark:text-gray-100"
                                    x-text="$store.application.form.session_secure_cookie ? 'Oui' : 'Non'"></dd>
                            </div>
                        </dl>
                    </section>

                    <section class="<?= $card ?> p-6">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Bon à savoir</h2>
                        <ul class="mt-3 list-disc space-y-2 pl-5 text-sm text-gray-500 dark:text-gray-400">
                            <li>Changer l'URL ou le domaine du cookie peut déconnecter les utilisateurs.</li>
                            <li>Si le WebSocket est actif, ses origines autorisées doivent inclure la nouvelle URL.</li>
                            <li>Pour rejouer l'installation, utilisez la page <strong>Maintenance</strong>.</li>
                        </ul>
                    </section>
                </aside>
            </div>
        </x-slot:components>
    </x-container>