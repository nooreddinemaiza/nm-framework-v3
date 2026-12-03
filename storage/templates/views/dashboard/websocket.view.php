@cdn('scripts','/dashboard/assets/scripts/realtime-config.js')

<?php
$initial = [
    'use_websocket' => !empty($websocket['use_websocket']),
    'host' => $websocket['host'] ?? '127.0.0.1',
    'port' => $websocket['port'] ?? '8081',
    'allowed_origins' => $websocket['allowed_origins'] ?? '',
    'public_url' => $websocket['public_url'] ?? '',
    'has_secret' => !empty($websocket['has_secret']),
    'configured' => !empty($configured),
    'reachable' => $reachable ?? null,
];
$initialAttr = (
    json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
);
$input = 'block w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 placeholder-gray-400 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 dark:placeholder-gray-500 dark:focus:border-indigo-400 dark:focus:ring-indigo-400/30';
$label = 'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300';
$card = 'rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900/60';
?>

<x-container :reduiceable="false" :scrollable="true" class="mx-auto w-full" maxHeight="88vh" size="xxl" :padded="false">
    <x-slot:components class="flex flex-shrink-0 items-center justify-between gap-2 my-3 mx-2">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">Serveur WebSocket</h1>
            <p class="mt-1 max-w-2xl text-sm text-gray-600 dark:text-gray-400">
                Configurez le serveur temps réel : notifications, présence et mises à jour en direct.
            </p>
        </div>

        <div class="inline-flex items-center gap-2 self-start rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 ring-inset"
            :class="{
                'bg-gray-100 text-gray-700 ring-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-700': $store.websocket.status === 'disabled',
                'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30': $store.websocket.status === 'online',
                'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30': $store.websocket.status === 'unreachable',
            }">
            <span class="relative flex h-2 w-2">
                <span x-show="$store.websocket.status === 'online'"
                    class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                <span class="relative inline-flex h-2 w-2 rounded-full" :class="{'bg-gray-400': $store.websocket.status === 'disabled',
                        'bg-emerald-500': $store.websocket.status === 'online',
                        'bg-amber-500': $store.websocket.status === 'unreachable',}">
                </span>
            </span>
            <span
                x-text="{ disabled: 'Désactivé', online: 'En ligne', unreachable: 'Activé, serveur injoignable' }[$store.websocket.status]"></span>
        </div>
    </x-slot:components>
    <x-slot:components class="mx-3"
        :attributes="['x-data'=>'','x-init'=>'$store.websocket.hydrate(JSON.parse($el.dataset.initial))','data-initial'=>$initialAttr]">

        <!-- Bandeau de redémarrage -->
        <div x-cloak x-show="$store.websocket.restartNeeded" x-transition
            class="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
            <p class="flex-1">Le serveur lit sa configuration au démarrage : <strong>redémarrez le service</strong> pour
                appliquer les modifications.</p>
            <button type="button" @click="$store.websocket.restartNeeded = false"
                class="text-amber-600 transition hover:text-amber-900 dark:text-amber-300 dark:hover:text-white"
                aria-label="Fermer">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">

            <!-- Configuration -->
            <section class="<?= $card ?> lg:col-span-2">
                <div class="border-b border-gray-200 px-6 py-5 dark:border-gray-800">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Configuration</h2>
                    <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">Paramètres d'écoute et d'accès du
                        serveur.</p>
                </div>

                <form class="space-y-6 p-6" @submit.prevent="$store.websocket.save()">
                    <!-- Interrupteur -->
                    <div
                        class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-950/40">
                        <div>
                            <p class="text-sm font-medium text-gray-900 dark:text-white">Utiliser un serveur WebSocket
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Active les fonctionnalités temps réel de
                                l'application.</p>
                        </div>
                        <button type="button" role="switch" :aria-checked="$store.websocket.form.enabled"
                            @click="$store.websocket.form.enabled = !$store.websocket.form.enabled"
                            class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500/40"
                            :class="$store.websocket.form.enabled ? 'bg-indigo-600 dark:bg-indigo-500' : 'bg-gray-300 dark:bg-gray-700'">
                            <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                :class="$store.websocket.form.enabled ? 'translate-x-5' : 'translate-x-0'"></span>
                        </button>
                    </div>

                    <div x-show="$store.websocket.form.enabled" x-transition class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="ws-host" class="<?= $label ?>">Adresse d'écoute <span
                                    class="text-red-500">*</span></label>
                            <div class="relative">
                                <span
                                    class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400"><i
                                        class="fa-solid fa-link text-xs"></i></span>
                                <input id="ws-host" type="text" x-model="$store.websocket.form.host"
                                    class="<?= $input ?> pl-9"
                                    :class="$store.websocket.errors.host && 'border-red-500 focus:border-red-500 focus:ring-red-500/30'" />
                            </div>
                            <p x-show="$store.websocket.errors.host" x-text="($store.websocket.errors.host || [])[0]"
                                class="mt-1.5 text-xs text-red-600 dark:text-red-400"></p>
                        </div>

                        <div>
                            <label for="ws-port" class="<?= $label ?>">Port <span class="text-red-500">*</span></label>
                            <input id="ws-port" type="text" inputmode="numeric" x-model="$store.websocket.form.port"
                                class="<?= $input ?>"
                                :class="$store.websocket.errors.port && 'border-red-500 focus:border-red-500 focus:ring-red-500/30'" />
                            <p x-show="$store.websocket.errors.port" x-text="($store.websocket.errors.port || [])[0]"
                                class="mt-1.5 text-xs text-red-600 dark:text-red-400"></p>
                        </div>

                        <div>
                            <label for="ws-origins" class="<?= $label ?>">Origines autorisées</label>
                            <input id="ws-origins" type="text" x-model="$store.websocket.form.allowed_origins"
                                class="<?= $input ?>" placeholder="https://exemple.com, https://app.exemple.com"
                                :class="$store.websocket.errors.allowed_origins && 'border-red-500 focus:border-red-500 focus:ring-red-500/30'" />
                            <p x-show="$store.websocket.errors.allowed_origins"
                                x-text="($store.websocket.errors.allowed_origins || [])[0]"
                                class="mt-1.5 text-xs text-red-600 dark:text-red-400"></p>
                        </div>

                        <div>
                            <label for="ws-url" class="<?= $label ?>">URL publique <span
                                    class="font-normal text-gray-400">(optionnel)</span></label>
                            <input id="ws-url" type="text" x-model="$store.websocket.form.public_url"
                                class="<?= $input ?>" placeholder="wss://exemple.com/ws"
                                :class="$store.websocket.errors.public_url && 'border-red-500 focus:border-red-500 focus:ring-red-500/30'" />
                            <p x-show="$store.websocket.errors.public_url"
                                x-text="($store.websocket.errors.public_url || [])[0]"
                                class="mt-1.5 text-xs text-red-600 dark:text-red-400"></p>
                        </div>

                        <p class="text-xs text-gray-500 dark:text-gray-400 sm:col-span-2">
                            Plusieurs origines peuvent être séparées par des virgules.
                        </p>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-gray-200 pt-5 dark:border-gray-800">
                        <button type="submit" :disabled="$store.websocket.loading.save"
                            class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                            <i class="fa-solid"
                                :class="$store.websocket.loading.save ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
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
                            <dt class="text-gray-500 dark:text-gray-400">Serveur</dt>
                            <dd class="font-medium text-gray-900 dark:text-gray-100"
                                x-text="{ disabled: 'Désactivé', online: 'En ligne', unreachable: 'Injoignable' }[$store.websocket.status]">
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-gray-500 dark:text-gray-400">Secret de tickets</dt>
                            <dd class="font-medium"
                                :class="$store.websocket.state.hasSecret ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-500 dark:text-gray-400'"
                                x-text="$store.websocket.state.hasSecret ? 'Défini' : 'Non défini'"></dd>
                        </div>
                    </dl>

                    <button type="button" x-show="$store.websocket.state.enabled" x-cloak
                        @click="$store.websocket.disable()" :disabled="$store.websocket.loading.disable"
                        class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-red-200 bg-white px-4 py-2.5 text-sm font-medium text-red-600 transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-500/30 disabled:cursor-not-allowed disabled:opacity-60 dark:border-red-500/30 dark:bg-transparent dark:text-red-400 dark:hover:bg-red-500/10">
                        <i class="fa-solid"
                            :class="$store.websocket.loading.disable ? 'fa-spinner fa-spin' : 'fa-power-off'"></i>
                        Désactiver
                    </button>
                </section>

                <section x-cloak x-show="$store.websocket.state.configured" class="<?= $card ?> p-6">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Secret des tickets</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Régénérer le secret invalide les tickets émis ; le serveur doit être redémarré.
                    </p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 sm:col-span-2">
                        Un secret est généré automatiquement à la première activation.
                    </p>
                    <button type="button" @click="$store.websocket.regenerateSecret()"
                        :disabled="$store.websocket.loading.secret"
                        class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 disabled:cursor-not-allowed disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                        <i class="fa-solid"
                            :class="$store.websocket.loading.secret ? 'fa-spinner fa-spin' : 'fa-rotate'"></i>
                        Régénérer le secret
                    </button>
                </section>
            </aside>
        </div>
    </x-slot:components>
</x-container>