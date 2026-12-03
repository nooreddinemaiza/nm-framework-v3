@cdn('scripts','/dashboard/assets/scripts/settings-client.js')
@cdn('scripts','/dashboard/assets/scripts/database-config.js')

<?php
/**
 * Variables attendues :
 *   $database   ['driver','host','port','database','username','has_password']  (jamais le mot de passe)
 *   $configured bool       connexion déjà enregistrée
 *   $reachable  bool|null  résultat d'un test de connexion, null si inconnu
 */
$initial = [
    'driver' => $database['driver'] ?? 'mysql',
    'host' => $database['host'] ?? '127.0.0.1',
    'port' => $database['port'] ?? '3306',
    'database' => $database['database'] ?? '',
    'username' => $database['username'] ?? '',
    'has_password' => !empty($database['has_password']),
    'configured' => !empty($configured),
    'reachable' => $reachable ?? null,
];
$initialAttr = (
    json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS)
);
$input = 'block w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 placeholder-gray-400 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 dark:placeholder-gray-500 dark:focus:border-indigo-400 dark:focus:ring-indigo-400/30';
$label = 'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300';
$card = 'rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900/60';
$errorBorder = 'border-red-500 focus:border-red-500 focus:ring-red-500/30';
$errorText = 'mt-1.5 text-xs text-red-600 dark:text-red-400';
$option = 'flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 transition hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800/60';

$esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

/**
 * Champ lié à $store.database.form.<name>.
 * Options : type, required, icon (classe Font Awesome), show (expression Alpine), placeholder, secret (bool).
 */
$field = static function (string $name, string $text, array $o = []) use ($input, $label, $errorBorder, $errorText, $esc): void {
    $id = 'db-' . str_replace('_', '-', $name);
    $type = $o['type'] ?? 'text';
    $show = isset($o['show']) ? ' x-show="' . $o['show'] . '" x-transition' : '';
    $icon = $o['icon'] ?? null;
    $placeholder = isset($o['placeholder']) ? ' placeholder="' . $esc($o['placeholder']) . '"' : '';
    $secret = !empty($o['secret'])
        ? ' :placeholder="$store.database.keepsPassword ? \'Défini — laisser vide pour conserver\' : \'\'"'
        : '';
    $autocomplete = $type === 'password' ? 'new-password' : 'off';
?>
    <div<?= $show ?>>
        <label for="<?= $id ?>" class="<?= $label ?>"><?= $esc($text) ?><?php if (!empty($o['required'])): ?> <span
                class="text-red-500">*</span><?php endif ?></label>
        <div class="relative">
            <?php if ($icon): ?>
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400"><i
                        class="fa-solid <?= $icon ?> text-xs"></i></span>
            <?php endif ?>
            <input id="<?= $id ?>" type="<?= $type ?>" autocomplete="<?= $autocomplete ?>"
                x-model="$store.database.form.<?= $name ?>" class="<?= $input ?><?= $icon ? ' pl-9' : '' ?>" <?= $placeholder . $secret ?>
                :class="$store.database.errors.<?= $name ?> && '<?= $errorBorder ?>'" />
        </div>
        <p x-show="$store.database.errors.<?= $name ?>" x-text="($store.database.errors.<?= $name ?> || [])[0]"
            class="<?= $errorText ?>"></p>
        </div>
    <?php
};

$notSqlite = '!$store.database.isSqlite';
    ?>

    <x-container :reduiceable="false" :scrollable="true" class="mx-auto w-full" maxHeight="88vh" size="xxl" :padded="false">
        <x-slot:components class="flex flex-shrink-0 items-center justify-between gap-2 my-3 mx-2">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">Base de données</h1>
                <p class="mt-1 max-w-2xl text-sm text-gray-600 dark:text-gray-400">
                    Configurez la connexion utilisée par l'application pour stocker ses données.
                </p>
            </div>

            <div class="inline-flex items-center gap-2 self-start rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 ring-inset"
                :class="{
                'bg-gray-100 text-gray-700 ring-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-700': $store.database.status === 'unconfigured',
                'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30': $store.database.status === 'online',
                'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30': $store.database.status === 'unreachable',
            }">
                <span class="relative flex h-2 w-2">
                    <span x-show="$store.database.status === 'online'"
                        class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                    <span class="relative inline-flex h-2 w-2 rounded-full" :class="{'bg-gray-400': $store.database.status === 'unconfigured',
                        'bg-emerald-500': $store.database.status === 'online',
                        'bg-amber-500': $store.database.status === 'unreachable',}">
                    </span>
                </span>
                <span
                    x-text="{ unconfigured: 'Non configurée', online: 'Connectée', unreachable: 'Injoignable' }[$store.database.status]"></span>
            </div>
        </x-slot:components>
        <x-slot:components class="mx-3"
            :attributes="['x-data'=>'','x-init'=>'$store.database.hydrate(JSON.parse($el.dataset.initial))','data-initial'=>$initialAttr]">

            <!-- Bandeau d'avertissement -->
            <div
                class="mb-6 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
                <p class="flex-1">Modifier la connexion affecte <strong>toute l'application</strong>. La connexion est
                    testée avant l'enregistrement. Si vous changez de base, vous choisirez ensuite de transférer les
                    données sensibles, de repartir d'une base vierge ou de reprendre une base déjà initialisée.
                    L'ancienne base n'est jamais supprimée.
                </p>
            </div>

            <div class="grid gap-6 lg:grid-cols-3">

                <!-- Configuration -->
                <section class="<?= $card ?> lg:col-span-2">
                    <div class="border-b border-gray-200 px-6 py-5 dark:border-gray-800">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white"
                            x-text="$store.database.step === 'form' ? 'Connexion' : 'Données de l\'application'">Connexion</h2>
                        <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400"
                            x-text="$store.database.step === 'form'
                            ? 'Pilote et identifiants d\'accès à la base.'
                            : 'Que faire des données avec la nouvelle base ?'">Pilote et identifiants d'accès à la
                            base.</p>
                    </div>

                    <form class="space-y-6 p-6" @submit.prevent="$store.database.save()">
                        <!-- Étape 1 : saisie -->
                        <div class="grid gap-5 sm:grid-cols-2" x-show="$store.database.step === 'form'"
                            @input="$store.database.onEdit()">
                            <div class="sm:col-span-2">
                                <label for="db-driver" class="<?= $label ?>">Pilote <span
                                        class="text-red-500">*</span></label>
                                <select id="db-driver" x-model="$store.database.form.driver"
                                    @change="$store.database.onDriverChange()" class="<?= $input ?>"
                                    :class="$store.database.errors.driver && '<?= $errorBorder ?>'">
                                    <option value="mysql">MySQL</option>
                                    <option value="pgsql">PostgreSQL</option>
                                    <option value="sqlite">SQLite</option>
                                </select>
                                <p x-show="$store.database.errors.driver"
                                    x-text="($store.database.errors.driver || [])[0]" class="<?= $errorText ?>"></p>
                            </div>

                            <?php $field('host', 'Hôte', ['required' => true, 'icon' => 'fa-link', 'show' => $notSqlite]) ?>
                            <?php $field('port', 'Port', ['required' => true, 'show' => $notSqlite]) ?>
                            <?php $field('database', 'Base de données', ['required' => true, 'icon' => 'fa-database', 'show' => $notSqlite]) ?>
                            <?php $field('username', 'Utilisateur', ['required' => true, 'show' => $notSqlite]) ?>
                            <?php $field('password', 'Mot de passe', ['type' => 'password', 'required' => true, 'secret' => true, 'show' => $notSqlite]) ?>

                            <p x-show="$store.database.isSqlite" x-transition
                                class="text-sm text-gray-500 dark:text-gray-400 sm:col-span-2">
                                SQLite utilise le fichier <code
                                    class="rounded bg-gray-100 px-1.5 py-0.5 text-xs dark:bg-gray-800">config/db.sqlite</code> :
                                aucun hôte ni identifiant à renseigner.
                            </p>
                        </div>

                        <!-- Étape 2 : sort des données (destination modifiée) -->
                        <div x-cloak x-show="$store.database.step === 'choice'" x-transition class="space-y-3">
                            <label class="<?= $option ?>">
                                <input type="radio" value="transfer" x-model="$store.database.strategy"
                                    class="mt-1 text-indigo-600 focus:ring-indigo-500" />
                                <span class="flex-1 text-sm">
                                    <span class="block font-medium text-gray-900 dark:text-gray-100">Transférer les données
                                        sensibles <span
                                            class="ml-1 rounded bg-indigo-50 px-1.5 py-0.5 text-xs font-medium text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">Recommandé</span></span>
                                    <span class="mt-0.5 block text-gray-500 dark:text-gray-400">Migre la nouvelle base puis y
                                        copie les comptes utilisateurs, les rôles et les données issues des seeders. Vous
                                        restez connecté.</span>
                                    <span class="mt-2 flex items-center gap-2 text-gray-600 dark:text-gray-300"
                                        x-show="$store.database.strategy === 'transfer'" x-transition>
                                        <input id="db-reseed" type="checkbox" x-model="$store.database.reseed"
                                            class="rounded text-indigo-600 focus:ring-indigo-500" />
                                        <label for="db-reseed">Relancer aussi les seeders après la copie</label>
                                    </span>
                                </span>
                            </label>

                            <label class="<?= $option ?>">
                                <input type="radio" value="fresh" x-model="$store.database.strategy"
                                    class="mt-1 text-indigo-600 focus:ring-indigo-500" />
                                <span class="flex-1 text-sm">
                                    <span class="block font-medium text-gray-900 dark:text-gray-100">Réinitialiser
                                        l'application</span>
                                    <span class="mt-0.5 block text-gray-500 dark:text-gray-400">Migrations et seeders sur la
                                        nouvelle base, sans reprise des comptes. Vous serez déconnecté et l'assistant
                                        d'installation vous fera recréer l'administrateur.</span>
                                </span>
                            </label>

                            <label class="<?= $option ?>">
                                <input type="radio" value="keep" x-model="$store.database.strategy"
                                    class="mt-1 text-indigo-600 focus:ring-indigo-500" />
                                <span class="flex-1 text-sm">
                                    <span class="block font-medium text-gray-900 dark:text-gray-100">Utiliser la base telle
                                        quelle</span>
                                    <span class="mt-0.5 block text-gray-500 dark:text-gray-400">La nouvelle base contient déjà
                                        le schéma et les données de l'application (restauration, réplique…). Rien n'est
                                        copié.</span>
                                </span>
                            </label>

                            <p x-show="$store.database.errors.strategy"
                                x-text="($store.database.errors.strategy || [])[0]" class="<?= $errorText ?>"></p>
                        </div>
                        <?php $field('admin_password', 'Votre mot de passe (super-administrateur)', [
                            'type' => 'password',
                            'required' => true,
                            'icon' => 'fa-lock',
                            'show' => "\$store.database.step === 'choice' || !\$store.database.needsChoice",
                        ]) ?>
                        <!-- Résultat du test -->
                        <div x-cloak x-show="$store.database.testResult" x-transition
                            class="flex items-start gap-3 rounded-xl border p-4 text-sm"
                            :class="($store.database.testResult || {}).ok
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200'
                            : 'border-red-200 bg-red-50 text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200'">
                            <i class="fa-solid mt-0.5"
                                :class="($store.database.testResult || {}).ok ? 'fa-circle-check' : 'fa-circle-xmark'"></i>
                            <p class="flex-1" x-text="($store.database.testResult || {}).message"></p>
                        </div>

                        <div class="flex items-center justify-end gap-3 border-t border-gray-200 pt-5 dark:border-gray-800">
                            <button type="button" x-cloak x-show="$store.database.step === 'choice'"
                                @click="$store.database.backToForm()"
                                class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                                <i class="fa-solid fa-arrow-left"></i>
                                Retour
                            </button>
                            <button type="button" @click="$store.database.test()" :disabled="$store.database.loading.test"
                                x-show="!$store.database.isSqlite && $store.database.step === 'form'"
                                class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 disabled:cursor-not-allowed disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                                <i class="fa-solid"
                                    :class="$store.database.loading.test ? 'fa-spinner fa-spin' : 'fa-plug'"></i>
                                Tester la connexion
                            </button>
                            <button type="submit" :disabled="$store.database.loading.save"
                                class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                <i class="fa-solid"
                                    :class="$store.database.loading.save ? 'fa-spinner fa-spin' : ($store.database.step === 'choice' ? 'fa-right-left' : ($store.database.needsChoice ? 'fa-arrow-right' : 'fa-floppy-disk'))"></i>
                                <span x-text="$store.database.submitLabel">Enregistrer</span>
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
                                <dt class="text-gray-500 dark:text-gray-400">Connexion</dt>
                                <dd class="font-medium text-gray-900 dark:text-gray-100"
                                    x-text="{ unconfigured: 'Non configurée', online: 'Active', unreachable: 'Injoignable' }[$store.database.status]">
                                </dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-gray-500 dark:text-gray-400">Pilote</dt>
                                <dd class="font-medium text-gray-900 dark:text-gray-100"
                                    x-text="$store.database.state.configured ? $store.database.driverLabel : '—'"></dd>
                            </div>
                            <div class="flex items-center justify-between"
                                x-show="$store.database.state.driver !== 'sqlite'">
                                <dt class="text-gray-500 dark:text-gray-400">Mot de passe</dt>
                                <dd class="font-medium"
                                    :class="$store.database.state.hasPassword ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-500 dark:text-gray-400'"
                                    x-text="$store.database.state.hasPassword ? 'Défini' : 'Non défini'"></dd>
                            </div>
                        </dl>
                    </section>

                    <section class="<?= $card ?> p-6">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Bon à savoir</h2>
                        <ul class="mt-3 list-disc space-y-2 pl-5 text-sm text-gray-500 dark:text-gray-400">
                            <li>Laissez le mot de passe vide pour conserver l'actuel, tant que la destination ne change pas.</li>
                            <li>Si vous changez le pilote, l'hôte, le port, la base ou l'utilisateur, ressaisissez le mot de
                                passe.</li>
                            <li>Le transfert ne touche pas à l'ancienne base et s'arrête si la nouvelle contient déjà des
                                données.</li>
                            <li>Le port par défaut s'adapte au pilote choisi.</li>
                        </ul>
                    </section>
                </aside>
            </div>
        </x-slot:components>
    </x-container>