@cdn('scripts','/dashboard/assets/scripts/settings-client.js')
@cdn('scripts','/dashboard/assets/scripts/mail-config.js')

<?php
/**
 * Variables attendues :
 *   $mail       ['use_mail','driver','host','port','encryption','auth','mail_username','client_id','tenant_id',
 *                'has_password','has_client_secret','has_refresh_token']
 *               (jamais les secrets eux-mêmes)
 *   $configured bool  réglages déjà enregistrés
 *   $verified   bool  un e-mail a déjà été envoyé avec succès (MAIL_SET)
 */
$initial = [
    'use_mail' => !empty($mail['use_mail']),
    'driver' => $mail['driver'] ?? 'smtp-custom',
    'host' => $mail['host'] ?? '',
    'port' => $mail['port'] ?? '587',
    'encryption' => $mail['encryption'] ?? 'tls',
    'auth' => $mail['auth'] ?? 'plain',
    'mail_username' => $mail['mail_username'] ?? '',
    'client_id' => $mail['client_id'] ?? '',
    'tenant_id' => $mail['tenant_id'] ?? '',
    'has_password' => !empty($mail['has_password']),
    'has_client_secret' => !empty($mail['has_client_secret']),
    'has_refresh_token' => !empty($mail['has_refresh_token']),
    'configured' => !empty($configured),
    'verified' => !empty($verified),
];
$initialAttr = (
    json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS)
);
$input = 'block w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 placeholder-gray-400 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 dark:placeholder-gray-500 dark:focus:border-indigo-400 dark:focus:ring-indigo-400/30';
$label = 'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300';
$card = 'rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900/60';
$errorBorder = 'border-red-500 focus:border-red-500 focus:ring-red-500/30';
$errorText = 'mt-1.5 text-xs text-red-600 dark:text-red-400';

$esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

/**
 * Champ texte/mot de passe lié à $store.mail.form.<name>.
 * Options : type, required, show (expression Alpine), placeholder, secret (nom du secret conservable).
 */
$field = static function (string $name, string $text, array $o = []) use ($input, $label, $errorBorder, $errorText, $esc): void {
    $id = 'mail-' . str_replace('_', '-', $name);
    $type = $o['type'] ?? 'text';
    $show = isset($o['show']) ? ' x-show="' . $o['show'] . '" x-transition' : '';
    $placeholder = isset($o['placeholder']) ? ' placeholder="' . $esc($o['placeholder']) . '"' : '';
    $secret = isset($o['secret'])
        ? ' :placeholder="$store.mail.keepsSecret(\'' . $o['secret'] . '\') ? \'Défini — laisser vide pour conserver\' : \'\'"'
        : '';
    $autocomplete = $type === 'password' ? 'new-password' : 'off';
    ?>
    <div<?= $show ?>>
        <label for="<?= $id ?>" class="<?= $label ?>"><?= $esc($text) ?><?php if (!empty($o['required'])): ?> <span
                    class="text-red-500">*</span><?php endif ?></label>
        <input id="<?= $id ?>" type="<?= $type ?>" autocomplete="<?= $autocomplete ?>"
            x-model="$store.mail.form.<?= $name ?>" class="<?= $input ?>"<?= $placeholder . $secret ?>
            :class="$store.mail.errors.<?= $name ?> && '<?= $errorBorder ?>'" />
        <p x-show="$store.mail.errors.<?= $name ?>" x-text="($store.mail.errors.<?= $name ?> || [])[0]"
            class="<?= $errorText ?>"></p>
    </div>
    <?php
};

/** Liste déroulante liée à $store.mail.form.<name>. $options : valeur => libellé. */
$select = static function (string $name, string $text, array $options, array $o = []) use ($input, $label, $errorBorder, $errorText, $esc): void {
    $id = 'mail-' . str_replace('_', '-', $name);
    $show = isset($o['show']) ? ' x-show="' . $o['show'] . '" x-transition' : '';
    ?>
    <div<?= $show ?>>
        <label for="<?= $id ?>" class="<?= $label ?>"><?= $esc($text) ?></label>
        <select id="<?= $id ?>" x-model="$store.mail.form.<?= $name ?>" class="<?= $input ?>"
            :class="$store.mail.errors.<?= $name ?> && '<?= $errorBorder ?>'">
            <?php foreach ($options as $value => $optionLabel): ?>
                <option value="<?= $esc((string) $value) ?>"><?= $esc($optionLabel) ?></option>
            <?php endforeach ?>
        </select>
        <p x-show="$store.mail.errors.<?= $name ?>" x-text="($store.mail.errors.<?= $name ?> || [])[0]"
            class="<?= $errorText ?>"></p>
    </div>
    <?php
};
?>

<x-container :reduiceable="false" :scrollable="true" class="mx-auto w-full" maxHeight="88vh" size="xxl" :padded="false">
    <x-slot:components class="flex flex-shrink-0 items-center justify-between gap-2 my-3 mx-2">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">Messagerie</h1>
            <p class="mt-1 max-w-2xl text-sm text-gray-600 dark:text-gray-400">
                Configurez l'envoi des e-mails : vérifications, réinitialisations de mot de passe et notifications.
            </p>
        </div>

        <div class="inline-flex items-center gap-2 self-start rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 ring-inset"
            :class="{
                'bg-gray-100 text-gray-700 ring-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-700': $store.mail.status === 'disabled',
                'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30': $store.mail.status === 'verified',
                'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30': $store.mail.status === 'unverified',
            }">
            <span class="relative flex h-2 w-2">
                <span x-show="$store.mail.status === 'verified'"
                    class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                <span class="relative inline-flex h-2 w-2 rounded-full" :class="{'bg-gray-400': $store.mail.status === 'disabled',
                        'bg-emerald-500': $store.mail.status === 'verified',
                        'bg-amber-500': $store.mail.status === 'unverified',}">
                </span>
            </span>
            <span
                x-text="{ disabled: 'Désactivée', verified: 'Opérationnelle', unverified: 'Activée, non vérifiée' }[$store.mail.status]"></span>
        </div>
    </x-slot:components>
    <x-slot:components class="mx-3"
        :attributes="['x-data'=>'','x-init'=>'$store.mail.hydrate(JSON.parse($el.dataset.initial))','data-initial'=>$initialAttr]">

        <!-- Bandeau : réglages à vérifier -->
        <div x-cloak x-show="$store.mail.status === 'unverified'" x-transition
            class="mb-6 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
            <p class="flex-1">Ces réglages n'ont pas encore été vérifiés : <strong>envoyez un e-mail de test</strong>
                pour confirmer que le service fonctionne.</p>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">

            <!-- Configuration -->
            <section class="<?= $card ?> lg:col-span-2">
                <div class="border-b border-gray-200 px-6 py-5 dark:border-gray-800">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Configuration</h2>
                    <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">Service d'envoi et identifiants du
                        compte expéditeur.</p>
                </div>

                <form class="space-y-6 p-6" @submit.prevent="$store.mail.save()">
                    <!-- Interrupteur -->
                    <div
                        class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-950/40">
                        <div>
                            <p class="text-sm font-medium text-gray-900 dark:text-white">Utiliser les services de
                                messagerie</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Active l'envoi d'e-mails par
                                l'application.</p>
                        </div>
                        <button type="button" role="switch" :aria-checked="$store.mail.form.enabled"
                            @click="$store.mail.form.enabled = !$store.mail.form.enabled"
                            class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500/40"
                            :class="$store.mail.form.enabled ? 'bg-indigo-600 dark:bg-indigo-500' : 'bg-gray-300 dark:bg-gray-700'">
                            <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                :class="$store.mail.form.enabled ? 'translate-x-5' : 'translate-x-0'"></span>
                        </button>
                    </div>

                    <div x-show="$store.mail.form.enabled" x-transition class="space-y-5">
                        <?php $select('driver', 'Service', [
                            'smtp-custom' => 'SMTP personnalisé',
                            'smtp-gmail' => 'Gmail',
                            'smtp-gmail-oauth2' => 'Gmail OAuth2',
                            'smtp-outlook-oauth2' => 'Outlook OAuth2',
                        ]) ?>

                        <div class="grid gap-5 sm:grid-cols-2">
                            <!-- SMTP personnalisé -->
                            <?php $field('host', "Hôte", ['required' => true, 'show' => '$store.mail.isSmtpCustom', 'placeholder' => 'smtp.exemple.com']) ?>
                            <?php $field('port', 'Port', ['required' => true, 'show' => '$store.mail.isSmtpCustom']) ?>
                            <?php $select('encryption', 'Chiffrement', ['tls' => 'TLS', 'ssl' => 'SSL', 'none' => 'Aucun'], ['show' => '$store.mail.isSmtpCustom']) ?>
                            <?php $select('auth', 'Authentification', ['plain' => 'plain', 'login' => 'login', 'none' => 'Aucune'], ['show' => '$store.mail.isSmtpCustom']) ?>

                            <!-- OAuth2 -->
                            <?php $field('client_id', 'Client ID', ['required' => true, 'show' => '$store.mail.isOauth']) ?>
                            <?php $field('tenant_id', 'Tenant ID', ['required' => true, 'show' => '$store.mail.isOutlook']) ?>
                            <?php $field('client_secret', 'Client secret', ['type' => 'password', 'secret' => 'client_secret', 'show' => '$store.mail.isOauth']) ?>
                            <?php $field('refresh_token', 'Refresh token', ['type' => 'password', 'secret' => 'refresh_token', 'show' => '$store.mail.isOauth']) ?>

                            <!-- Compte expéditeur -->
                            <?php $field('mail_username', 'Utilisateur / adresse', ['required' => true]) ?>
                            <?php $field('mail_password', 'Mot de passe / secret', ['type' => 'password', 'secret' => 'password', 'show' => '$store.mail.usesPassword']) ?>
                        </div>

                        <p x-show="$store.mail.form.driver === 'smtp-gmail'"
                            class="text-xs text-gray-500 dark:text-gray-400">
                            Gmail exige un mot de passe d'application (la validation en deux étapes doit être
                            activée sur le compte).
                        </p>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-gray-200 pt-5 dark:border-gray-800">
                        <button type="submit" :disabled="$store.mail.loading.save"
                            class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                            <i class="fa-solid"
                                :class="$store.mail.loading.save ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                            Enregistrer
                        </button>
                    </div>
                </form>
            </section>

            <!-- Colonne latérale -->
            <aside class="space-y-6">
                <section class="<?= $card ?> p-6">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">État</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-gray-500 dark:text-gray-400">Service</dt>
                            <dd class="font-medium text-gray-900 dark:text-gray-100"
                                x-text="{ disabled: 'Désactivé', verified: 'Actif', unverified: 'Actif' }[$store.mail.status]">
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-gray-500 dark:text-gray-400">Pilote</dt>
                            <dd class="font-medium text-gray-900 dark:text-gray-100"
                                x-text="$store.mail.state.configured ? $store.mail.driverLabel : '—'"></dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-gray-500 dark:text-gray-400">Vérification</dt>
                            <dd class="font-medium"
                                :class="$store.mail.state.verified ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-500 dark:text-gray-400'"
                                x-text="$store.mail.state.verified ? 'Réussie' : 'Non effectuée'"></dd>
                        </div>
                    </dl>

                    <button type="button" x-show="$store.mail.state.enabled" x-cloak @click="$store.mail.disable()"
                        :disabled="$store.mail.loading.disable"
                        class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-red-200 bg-white px-4 py-2.5 text-sm font-medium text-red-600 transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-500/30 disabled:cursor-not-allowed disabled:opacity-60 dark:border-red-500/30 dark:bg-transparent dark:text-red-400 dark:hover:bg-red-500/10">
                        <i class="fa-solid"
                            :class="$store.mail.loading.disable ? 'fa-spinner fa-spin' : 'fa-power-off'"></i>
                        Désactiver
                    </button>
                </section>

                <section x-cloak x-show="$store.mail.state.configured && $store.mail.state.enabled"
                    class="<?= $card ?> p-6">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">E-mail de test</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Envoie un message avec les réglages <strong>enregistrés</strong>. Enregistrez vos
                        modifications avant de tester.
                    </p>
                    <form class="mt-4" @submit.prevent="$store.mail.sendTest()">
                        <label for="mail-test-email" class="<?= $label ?>">Adresse du destinataire</label>
                        <input id="mail-test-email" type="email" autocomplete="off"
                            x-model="$store.mail.testEmail" class="<?= $input ?>" placeholder="vous@exemple.com"
                            :class="$store.mail.errors.test_email && '<?= $errorBorder ?>'" />
                        <p x-show="$store.mail.errors.test_email"
                            x-text="($store.mail.errors.test_email || [])[0]" class="<?= $errorText ?>"></p>

                        <button type="submit" :disabled="$store.mail.loading.test"
                            class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 disabled:cursor-not-allowed disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <i class="fa-solid"
                                :class="$store.mail.loading.test ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i>
                            Envoyer un e-mail de test
                        </button>
                    </form>
                </section>
            </aside>
        </div>
    </x-slot:components>
</x-container>