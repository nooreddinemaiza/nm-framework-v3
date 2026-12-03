@cdn('scripts','/dashboard/assets/scripts/settings-client.js')
@cdn('scripts','/dashboard/assets/scripts/maintenance-settings.js')

<?php
/**
 * Variables attendues :
 *   $maintenance    ['enabled','message']
 *   $steps          liste de ['key','label','description','state','effective','risk']
 *   $checks         liste de ['label','ok','detail']
 *   $install        ['installed','db_driver','db_enabled']
 *   $confirm_phrase phrase à saisir pour les réinitialisations qui touchent aux données
 */
$initial = [
    'maintenance' => $maintenance ?? ['enabled' => false, 'message' => ''],
    'steps' => $steps ?? [],
    'checks' => $checks ?? [],
    'install' => $install ?? [],
    'confirm_phrase' => $confirm_phrase ?? 'REINSTALLER',
];
$initialAttr = (
    json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS)
);
$input = 'block w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 placeholder-gray-400 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 dark:placeholder-gray-500 dark:focus:border-indigo-400 dark:focus:ring-indigo-400/30';
$label = 'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300';
$card = 'rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900/60';
$errorBorder = 'border-red-500 focus:border-red-500 focus:ring-red-500/30';
$errorText = 'mt-1.5 text-xs text-red-600 dark:text-red-400';
$secondaryBtn = 'inline-flex items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 disabled:cursor-not-allowed disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800';
?>

<x-container :reduiceable="false" :scrollable="true" class="mx-auto w-full" maxHeight="88vh" size="xxl" :padded="false">
    <x-slot:components class="flex flex-shrink-0 items-center justify-between gap-2 my-3 mx-2">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">Maintenance</h1>
            <p class="mt-1 max-w-2xl text-sm text-gray-600 dark:text-gray-400">
                Mode maintenance, base de données, diagnostic et réinstallation de l'application.
            </p>
        </div>

        <div class="inline-flex items-center gap-2 self-start rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 ring-inset"
            :class="$store.maintenance.state.enabled
                ? 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30'
                : 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30'">
            <span class="h-2 w-2 rounded-full"
                :class="$store.maintenance.state.enabled ? 'bg-amber-500' : 'bg-emerald-500'"></span>
            <span x-text="$store.maintenance.state.enabled ? 'En maintenance' : 'En service'"></span>
        </div>
    </x-slot:components>
    <x-slot:components class="mx-3"
        :attributes="['x-data'=>'','x-init'=>'$store.maintenance.hydrate(JSON.parse($el.dataset.initial))','data-initial'=>$initialAttr]">

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">

                <!-- Mode maintenance -->
                <section class="<?= $card ?>">
                    <div class="border-b border-gray-200 px-6 py-5 dark:border-gray-800">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Mode maintenance</h2>
                        <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">Affiche un message aux visiteurs
                            pendant vos interventions.</p>
                    </div>
                    <form class="space-y-5 p-6" @submit.prevent="$store.maintenance.saveMode()">
                        <div
                            class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-950/40">
                            <div>
                                <p class="text-sm font-medium text-gray-900 dark:text-white">Activer le mode maintenance
                                </p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">Les administrateurs conservent
                                    l'accès au tableau de bord.</p>
                            </div>
                            <button type="button" role="switch" :aria-checked="$store.maintenance.mode.enabled"
                                @click="$store.maintenance.mode.enabled = !$store.maintenance.mode.enabled"
                                class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500/40"
                                :class="$store.maintenance.mode.enabled ? 'bg-indigo-600 dark:bg-indigo-500' : 'bg-gray-300 dark:bg-gray-700'">
                                <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                    :class="$store.maintenance.mode.enabled ? 'translate-x-5' : 'translate-x-0'"></span>
                            </button>
                        </div>

                        <div x-show="$store.maintenance.mode.enabled" x-transition class="space-y-5">
                            <div>
                                <label for="maint-title" class="<?= $label ?>">Titre</label>
                                <input id="maint-title" type="text" maxlength="80"
                                    x-model="$store.maintenance.mode.title" class="<?= $input ?>"
                                    placeholder="Site en maintenance"
                                    :class="$store.maintenance.errors.title && '<?= $errorBorder ?>'" />
                                <p x-show="$store.maintenance.errors.title"
                                    x-text="($store.maintenance.errors.title || [])[0]" class="<?= $errorText ?>"></p>
                            </div>

                            <div>
                                <label for="maint-message" class="<?= $label ?>">Message affiché</label>
                                <textarea id="maint-message" rows="3" maxlength="300"
                                    x-model="$store.maintenance.mode.message" class="<?= $input ?>"
                                    placeholder="Nous revenons très vite."
                                    :class="$store.maintenance.errors.message && '<?= $errorBorder ?>'"></textarea>
                                <p x-show="$store.maintenance.errors.message"
                                    x-text="($store.maintenance.errors.message || [])[0]" class="<?= $errorText ?>"></p>
                            </div>

                            <div class="grid gap-5 sm:grid-cols-2">
                                <div>
                                    <label for="maint-duration" class="<?= $label ?>">Durée</label>
                                    <select id="maint-duration" x-model.number="$store.maintenance.mode.duration"
                                        class="<?= $input ?>"
                                        :class="$store.maintenance.errors.duration && '<?= $errorBorder ?>'">
                                        <template x-for="d in $store.maintenance.durations" :key="d.value">
                                            <option :value="d.value" x-text="d.label"
                                                :selected="d.value === $store.maintenance.mode.duration"></option>
                                        </template>
                                    </select>
                                    <p x-show="$store.maintenance.errors.duration"
                                        x-text="($store.maintenance.errors.duration || [])[0]"
                                        class="<?= $errorText ?>"></p>
                                </div>

                                <div>
                                    <label for="maint-retry" class="<?= $label ?>">Nouvel essai (secondes)</label>
                                    <input id="maint-retry" type="number" min="1" max="86400" step="1"
                                        x-model.number="$store.maintenance.mode.retry" class="<?= $input ?>"
                                        :class="$store.maintenance.errors.retry && '<?= $errorBorder ?>'" />
                                    <p x-show="$store.maintenance.errors.retry"
                                        x-text="($store.maintenance.errors.retry || [])[0]"
                                        class="<?= $errorText ?>"></p>
                                </div>
                            </div>

                            <div>
                                <label for="maint-allowed" class="<?= $label ?>">IP autorisées</label>
                                <input id="maint-allowed" type="text" maxlength="500"
                                    x-model="$store.maintenance.mode.allowed" class="<?= $input ?>"
                                    placeholder="203.0.113.10, 198.51.100.0/24"
                                    :class="$store.maintenance.errors.allowed && '<?= $errorBorder ?>'" />
                                <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">Séparées par des virgules.
                                    Ces adresses gardent l'accès au site pendant la maintenance.</p>
                                <p x-show="$store.maintenance.errors.allowed"
                                    x-text="($store.maintenance.errors.allowed || [])[0]" class="<?= $errorText ?>"></p>
                            </div>
                        </div>

                        <div class="flex justify-end border-t border-gray-200 pt-5 dark:border-gray-800">
                            <button type="submit" :disabled="$store.maintenance.loading.mode"
                                class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                                <i class="fa-solid"
                                    :class="$store.maintenance.loading.mode ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                                Enregistrer
                            </button>
                        </div>
                    </form>
                </section>

                <!-- Base de données -->
                <section class="<?= $card ?>" x-show="$store.maintenance.install.db_enabled">
                    <div class="border-b border-gray-200 px-6 py-5 dark:border-gray-800">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Base de données</h2>
                        <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">Rejouer les migrations, les seeders
                            ou les procédures sans toucher au reste.</p>
                    </div>
                    <div class="space-y-5 p-6">
                        <div class="grid gap-3 sm:grid-cols-3">
                            <button type="button" @click="$store.maintenance.migrate()"
                                :disabled="$store.maintenance.loading.migrate" class="<?= $secondaryBtn ?>">
                                <i class="fa-solid"
                                    :class="$store.maintenance.loading.migrate ? 'fa-spinner fa-spin' : 'fa-table'"></i>
                                Migrations
                            </button>
                            <button type="button" @click="$store.maintenance.seed()"
                                :disabled="$store.maintenance.loading.seed" class="<?= $secondaryBtn ?>">
                                <i class="fa-solid"
                                    :class="$store.maintenance.loading.seed ? 'fa-spinner fa-spin' : 'fa-seedling'"></i>
                                Seeders
                            </button>
                            <button type="button" @click="$store.maintenance.procedures()"
                                x-show="$store.maintenance.isMysql" :disabled="$store.maintenance.loading.procedures"
                                class="<?= $secondaryBtn ?>">
                                <i class="fa-solid"
                                    :class="$store.maintenance.loading.procedures ? 'fa-spinner fa-spin' : 'fa-gears'"></i>
                                Procédures MySQL
                            </button>
                        </div>

                        <!-- Résultat de la dernière action -->
                        <div x-cloak x-show="$store.maintenance.lastRun" x-transition
                            class="rounded-xl border p-4 text-sm"
                            :class="($store.maintenance.lastRun || {}).ok
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200'
                                : 'border-red-200 bg-red-50 text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200'">
                            <p class="font-medium" x-text="($store.maintenance.lastRun || {}).title"></p>
                            <p class="mt-0.5" x-text="($store.maintenance.lastRun || {}).message"></p>
                            <ul class="mt-2 list-disc space-y-0.5 pl-5 text-xs"
                                x-show="(($store.maintenance.lastRun || {}).items || []).length">
                                <template x-for="item in (($store.maintenance.lastRun || {}).items || [])" :key="item">
                                    <li x-text="item"></li>
                                </template>
                            </ul>
                        </div>
                    </div>
                </section>
            <x-container :reduiceable="true" title="Refaire l'installation" :scrollable="true" class="rounded-2xl border border-red-200 bg-white shadow-sm dark:border-red-500/30 dark:bg-gray-900/60" size="xxl" :padded="false">

                <!-- Réinstallation -->
                    <div class="border-b border-red-200 px-6 py-5 dark:border-red-500/30">
                        <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                            Choisissez l'étape à partir de laquelle rejouer l'assistant. Les étapes suivantes sont
                            toujours réinitialisées avec elle.
                        </p>
                    </div>

                    <form class="space-y-5 p-6" @submit.prevent="$store.maintenance.redoInstall()">
                        <div class="space-y-3">
                            <template x-for="s in $store.maintenance.steps" :key="s.key">
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition"
                                    :class="$store.maintenance.redo.step === s.key
                                        ? 'border-indigo-500 ring-1 ring-indigo-500/30'
                                        : 'border-gray-200 hover:border-gray-300 dark:border-gray-800 dark:hover:border-gray-700'">
                                    <input type="radio" name="redo-step" :value="s.key"
                                        x-model="$store.maintenance.redo.step" class="mt-1">
                                    <div class="flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm font-medium text-gray-900 dark:text-white"
                                                x-text="s.label"></span>
                                            <span class="rounded-full px-2 py-0.5 text-xs" :class="{
                                                'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300': s.state === 'done',
                                                'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300': s.state === 'skipped',
                                                'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400': s.state === 'pending',
                                            }" x-text="{ done: 'Terminée', skipped: 'Ignorée', pending: 'En attente' }[s.state]"></span>
                                            <span class="rounded-full px-2 py-0.5 text-xs" :class="{
                                                'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400': s.risk === 'safe',
                                                'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300': s.risk === 'truncate',
                                                'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300': s.risk === 'destructive',
                                            }" x-text="$store.maintenance.riskLabel(s.risk)"></span>
                                        </div>
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" x-text="s.description"></p>
                                    </div>
                                </label>
                            </template>
                            <p x-show="$store.maintenance.errors.step" x-text="($store.maintenance.errors.step || [])[0]"
                                class="<?= $errorText ?>"></p>
                        </div>

                        <!-- Étapes concernées -->
                        <div x-cloak x-show="$store.maintenance.selectedStep" x-transition
                            class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                            <p class="font-medium">Étapes qui seront réinitialisées :</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <template x-for="k in (($store.maintenance.selectedStep || {}).effective || [])" :key="k">
                                    <span class="rounded-md bg-white/70 px-2 py-0.5 text-xs dark:bg-black/20"
                                        x-text="$store.maintenance.stepLabel(k)"></span>
                                </template>
                            </div>
                            <p class="mt-2 text-xs">L'application redevient « non installée » : l'assistant se rouvre
                                et vous serez redirigé vers lui.</p>
                        </div>

                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="redo-password" class="<?= $label ?>">Votre mot de passe <span
                                        class="text-red-500">*</span></label>
                                <input id="redo-password" type="password" autocomplete="current-password"
                                    x-model="$store.maintenance.redo.password" class="<?= $input ?>"
                                    :class="$store.maintenance.errors.password && '<?= $errorBorder ?>'" />
                                <p x-show="$store.maintenance.errors.password"
                                    x-text="($store.maintenance.errors.password || [])[0]" class="<?= $errorText ?>"></p>
                            </div>

                            <div x-cloak x-show="$store.maintenance.needsPhrase" x-transition>
                                <label for="redo-confirmation" class="<?= $label ?>">
                                    Tapez <code class="rounded bg-gray-100 px-1.5 py-0.5 text-xs dark:bg-gray-800"
                                        x-text="$store.maintenance.phrase"></code>
                                </label>
                                <input id="redo-confirmation" type="text" autocomplete="off"
                                    x-model="$store.maintenance.redo.confirmation" class="<?= $input ?>"
                                    :class="$store.maintenance.errors.confirmation && '<?= $errorBorder ?>'" />
                                <p x-show="$store.maintenance.errors.confirmation"
                                    x-text="($store.maintenance.errors.confirmation || [])[0]"
                                    class="<?= $errorText ?>"></p>
                            </div>
                        </div>

                        <div class="border-t border-gray-200 pt-5 dark:border-gray-800">
                            <label class="flex items-start gap-3 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-950/40">
                                <input type="checkbox" x-model="$store.maintenance.redo.independent_services"
                                    class="mt-1 h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-700">
                                <div>
                                    <p class="text-sm font-medium text-gray-900 dark:text-white">Supprimer les services installables</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">
                                        Supprimer les services sous <code class="rounded bg-gray-100 px-1.5 py-0.5 text-xs dark:bg-gray-800">services/</code>
                                        lors de la réinitialisation. Recommandé pour une réinitialisation complète.
                                    </p>
                                </div>
                            </label>
                        </div>

                        <div class="flex justify-end border-t border-gray-200 pt-5 dark:border-gray-800">
                            <button type="submit" :disabled="$store.maintenance.loading.redo"
                                class="inline-flex items-center gap-2 rounded-lg bg-red-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-red-500 focus:outline-none focus:ring-2 focus:ring-red-500/40 disabled:cursor-not-allowed disabled:opacity-60">
                                <i class="fa-solid"
                                    :class="$store.maintenance.loading.redo ? 'fa-spinner fa-spin' : 'fa-rotate-left'"></i>
                                Réinitialiser
                            </button>
                        </div>
                    </form>
            </x-container>
            </div>

            <!-- Colonne latérale -->
            <aside class="space-y-6">
                <section class="<?= $card ?> p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Diagnostic</h2>
                        <button type="button" @click="$store.maintenance.refreshDiagnostics()"
                            :disabled="$store.maintenance.loading.diagnostics" aria-label="Actualiser"
                            class="text-gray-500 transition hover:text-gray-900 disabled:opacity-60 dark:text-gray-400 dark:hover:text-white">
                            <i class="fa-solid fa-rotate"
                                :class="$store.maintenance.loading.diagnostics && 'fa-spin'"></i>
                        </button>
                    </div>
                    <p class="mt-1 text-xs"
                        :class="$store.maintenance.failedChecks ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400'"
                        x-text="$store.maintenance.failedChecks ? $store.maintenance.failedChecks + ' point(s) à corriger' : 'Tout est en ordre'">
                    </p>
                    <ul class="mt-4 space-y-3 text-sm">
                        <template x-for="c in $store.maintenance.checks" :key="c.label">
                            <li class="flex items-start gap-3">
                                <i class="fa-solid mt-0.5 text-xs" :class="{
                                    'fa-circle-check text-emerald-500': c.ok === true,
                                    'fa-circle-xmark text-red-500': c.ok === false,
                                    'fa-circle-minus text-gray-400': c.ok === null,
                                }"></i>
                                <div class="flex-1">
                                    <p class="font-medium text-gray-900 dark:text-gray-100" x-text="c.label"></p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400" x-text="c.detail"></p>
                                </div>
                            </li>
                        </template>
                    </ul>
                </section>

                <section class="<?= $card ?> p-6">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Bon à savoir</h2>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-sm text-gray-500 dark:text-gray-400">
                        <li><strong>Messagerie</strong>, <strong>WebSocket</strong> et <strong>Administrateur</strong> :
                            rejouer ces étapes ne supprime aucune donnée.</li>
                        <li><strong>Seeders</strong> vide toutes les tables, utilisateurs compris.</li>
                        <li><strong>Base de données</strong>, <strong>Migrations</strong> et
                            <strong>Tout refaire</strong> suppriment toutes les tables.
                        </li>
                        <li>Faites une sauvegarde avant toute réinitialisation.</li>
                    </ul>
                </section>
            </aside>
        </div>
    </x-slot:components>
</x-container>