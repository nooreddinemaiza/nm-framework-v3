<?php

$labels = [
    'application' => 'Application',
    'database' => 'Base de données',
];
if ($step == 'migration')
    $labels['migration'] = 'Migration';
if ($step == 'seeders')
    $labels['seeders'] = 'Seeders';
$labels += [
    'mail' => 'Messagerie',
    'websocket' => 'WebSocket',
    'administrator' => 'Administrateur',
];

$xData = '{enabled:' . (!empty($mail['use_mail']) ? 'true' : 'false') . ',driver:\'' . ($mail['driver'] ?? 'smtp-custom') . '\'}';
$timezones = array_map(function ($tz) {
    return [
        'value' => $tz,
        'label' => $tz,
    ];
}, DateTimeZone::listIdentifiers());
?>
@meta('csrf_token', $csrf_token)
@cdn('styles','https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css')
@script('js','Toaster.js')
@extends('layouts.app')
@section('content')
@title( ($appName ?? "NM Framework"). ( $step ? " - " . ucfirst($step) : "" ))
<div class="min-h-screen bg-gray-50 dark:bg-gray-950 py-10 px-4">
    <main class="mx-auto max-w-3xl">
        <aside class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-5 shadow-sm dark:border-amber-500/30 dark:bg-amber-500/10">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-amber-700 dark:text-amber-300">Installation initiée depuis la console</p>
            <p class="mt-2 text-sm leading-6 text-amber-950 dark:text-amber-100">
                Cette étape nécessite une initialisation préalable avec
                <code class="rounded bg-white/70 px-1.5 py-0.5 font-mono text-xs dark:bg-black/20">php bin/console install:init</code>.
                Utilisez ensuite <code class="rounded bg-white/70 px-1.5 py-0.5 font-mono text-xs dark:bg-black/20">php bin/console install:status</code>
                puis <code class="rounded bg-white/70 px-1.5 py-0.5 font-mono text-xs dark:bg-black/20">php bin/console install:web</code>.
            </p>
        </aside>
        <aside class="mb-6 rounded-2xl border border-indigo-100 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-indigo-600 dark:text-indigo-400">À propos du framework</p>
                    <h2 class="mt-1 text-lg font-bold text-gray-950 dark:text-white">Une base PHP modulaire pour construire l’application</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-gray-600 dark:text-gray-300">
                        Ce framework fournit les comptes, les permissions, les groupes, les vues, les migrations, les services et le tableau de bord.
                        L’assistant ci-dessous configure uniquement l’environnement nécessaire à votre application.
                    </p>
                </div>
                <a href="/install/documentation" target="_blank"
                    class="inline-flex shrink-0 items-center justify-center rounded-lg border border-indigo-200 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50 dark:border-indigo-500/30 dark:text-indigo-300 dark:hover:bg-indigo-500/10">
                    Lire la documentation
                </a>
            </div>
        </aside>
        <div class="mb-8 text-center">
            <h1 class="mt-2 text-3xl font-bold text-gray-900 dark:text-white">Configurez votre application</h1>
            <div class="mt-6 flex justify-center gap-2 text-xs">
                @foreach ($labels as $key => $label)
                <span
                    class="rounded-full px-3 py-1 {{ $step === $key ? 'bg-indigo-600 text-white' : 'bg-gray-200 text-gray-600 dark:bg-gray-800 dark:text-gray-400' }}">{{
                    $label }}</span>
                @endforeach
            </div>
        </div>
        @if(!empty($alerts))
        <x-alert :variant="$alerts['variant']" :message="$alerts['message']" />
        @endif

        @if ($step === 'application')
        <x-card title="Informations principales" subtitle="Saisir les informations principales de votre application">
            <x-form method="post" action="/install/application" class="space-y-5">
                <x-slot:components>
                    <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <input type="hidden" name="installation_step" value="application">
                        <x-input name="name" type="text" label="Nom de l’application" placeholder="NM Framework"
                            :required="true" :error="$errors['name'] ?? []" :value=" $application['name'] ?? ''" />
                        <x-input name="slogan" type="text" label="Slogan" placeholder="NM Framework, PHP base framework"
                            :required="true" :error="$errors['slogan'] ?? []" :value="$application['slogan'] ?? ''" />
                        <x-input name="url" type="url" label="URL" :required="true" :error="$errors['url'] ?? []"
                            :value=" $application['url'] ?? ''" />
                        <x-select label="Fuseau horaire" name="timezone" :required="true"
                            :defaultOption="$application['timezone'] ?? 'UTC'" parent_class="col"
                            :error="!empty($errors['timezone']) ? $errors['timezone'][0] : ''" :options="$timezones" />
                    </div>
                    <x-select label="Environnement" name="environment" :required="true"
                        :defaultOption="$application['environment'] ?? ''" parent_class="col"
                        :error="!empty($errors['environment']) ? $errors['environment'][0] : ''" :options="[
                        ['label'=>'Local','value'=>'local'],
                        ['label'=>'Préproduction','value'=>'staging'],
                        ['label'=>'Production','value'=>'production'],
                        ]" />
                    <div
                        class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-950/40">
                        <x-checkbox name="debug" label="Activer le mode debug"
                            :checked="!empty($application['debug']) ? true : false" />
                        <div>
                            <x-checkbox name="cache" label="Activer le cache de l'application"
                                :checked="!empty($application['cache']) ? true : false" />
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                Active le cache des vues. Le cache des routes n'est généré que si aucune route ne contient de fonction anonyme.
                                Recommandé en production.
                            </p>
                        </div>
                    </div>
                    <div class="card-footer">
                        <x-button html="Continuer" type="submit" class="save" parent_class="my-3" />
                    </div>
                </x-slot:components>
            </x-form>
        </x-card>
        @elseif ($step === 'database')
        <x-card title="Configurer les services de base de données"
            :xData="'{enabled:' . (!empty($database['use_database']) ? 'true' : 'false') . ',driver:' . json_encode($database['driver'] ?? 'mysql') . '}'">
            <x-form method="post" action="/install/database" class="space-y-5">
                <x-slot:components>
                    <x-checkbox name="use_database" label="Utiliser les services de base de données"
                        :checked="!empty($database['use_database']) ? true : false"
                        :attributes="['x-model'=>'enabled']" />
                    <div x-show="enabled" class="space-y-5">
                        <x-select label="Pilote" name="driver" :required="true"
                            :defaultOption="$database['driver'] ?? ''" parent_class="col"
                            :attributes="['x-model'=>'driver']"
                            :error="!empty($errors['driver']) ? $errors['driver'][0] : ''" :options="[
                        ['value'=>'mysql','label'=>'MySQL'],
                        ['value'=>'pgsql','label'=>'PostgreSQL'],
                        ['value'=>'sqlite','label'=>'SQLite'],
                        ]" />
                        <div x-show="driver !== 'sqlite'" class="grid gap-5 sm:grid-cols-2">
                            <x-input name="host" type="text" label="Hôte" :error="$errors['host'] ?? []"
                                :attributes="['x-bind:required' => 'driver !== \'sqlite\'']"
                                :value="$database['host'] ?? '127.0.0.1'"
                                icon="<i class='fa-solid fa-link'></i>" />
                            <x-input name="port" type="text" label="Port" :error="$errors['port'] ?? []"
                                :attributes="['x-bind:required' => 'driver !== \'sqlite\'']"
                                :value="$database['port'] ?? '3306'" />
                            <x-input name="database" type="text" label="Base de données"
                                :error="$errors['database'] ?? []"
                                :attributes="['x-bind:required' => 'driver !== \'sqlite\'']"
                                :value="$database['database'] ?? ''" icon="<i class='fa-solid fa-database '></i>" />
                            <x-input name="username" type="text" label="Utilisateur" :error="$errors['username'] ?? []"
                                :attributes="['x-bind:required' => 'driver !== \'sqlite\'']"
                                :value="$database['username'] ?? ''" />
                            <x-input name="password" type="password" label="Mot de passe (facultatif)"
                                :error="$errors['password'] ?? []" :value="$database['password'] ?? ''" />
                        </div>
                    </div>
                    <div class="card-footer">
                        <x-button label="Continuer" type="submit" class="submit" :attributes="['x-show'=>'enabled']" />
                    </div>
                </x-slot:components>
            </x-form>
            <x-form method="post" action="/install/database" class="space-y-5" :attributes="[
                'x-ref' => 'form',
                'x-show' => '!enabled',
                '@submit.prevent' => 'if (await $store.installation.confirmSkip(\'Si vous passez cette étape, les migrations des tables ne pourront pas être exécutées. Vous ne pourrez donc pas poursuivre l’installation ni créer le compte administrateur.\')) $refs.form.submit()'
                ]">
                <x-slot:components>
                    <x-button label="Ne pas utiliser ces services" type="submit" class="secondary" />
                </x-slot:components>
            </x-form>
            <script>
                document.addEventListener('alpine:init', () => {
                    Alpine.store('installation', {
                        async confirmSkip(message) {
                            const ok = await Toaster.confirm(
                                (message ?? "Confirmer pour passer cette étape"), {
                                type: 'danger',
                                title: 'Confirmation requise',
                                confirmText: 'Confirmer',
                                cancelText: 'Annuler',
                            });
                            return ok;
                        },

                    });
                });
            </script>
        </x-card>
        @elseif ($step === 'migration')
        <x-card title="Lancer les migrations">
            <x-slot:components>
                <x-form method="post" action="" class="space-y-5">
                    <x-slot:components :passed="!isset($database_skiped)">
                        <div>
                            Vous avez passé l’étape « Base de données ». Les migrations ne peuvent donc pas être
                            exécutées
                            et la création du compte administrateur est impossible.
                        </div>
                    </x-slot:components>
                    <x-slot:components>
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-button html="Lancer les migrations" type="submit" class="add"
                                :passed="isset($database_skiped)"
                                :attributes="['formaction'=>'/install/database/migrate']" />
                            <x-button html="Relancer l'étape «Base de données»" type="submit" class="restore"
                                :attributes="['formaction'=>'/install/clean/database']" />
                        </div>
                    </x-slot:components>
                </x-form>
            </x-slot:components>
            <x-slot:components>
                <x-form method="post" action="/install/database/migrate?skip=1" class="space-y-5 card-footer"
                    :attributes="['x-data' =>'','x-ref' => 'form',
                          '@submit.prevent' => 'if (await $store.installation.confirmSkip(\'Si vous passez cette étape, les migrations des tables ne pourront pas être exécutées. Vous ne pourrez donc pas poursuivre l’installation ni créer le compte administrateur.\')) $refs.form.submit()'
                        ]">
                    <x-slot:components>
                        <x-button html="Passer cette étape" type="submit" class="suspend" />
                    </x-slot:components>
                </x-form>
                <script>
                    document.addEventListener('alpine:init', () => {
                        Alpine.store('installation', {
                            async confirmSkip(message) {
                                const ok = await Toaster.confirm(
                                    (message ?? "Confirmer pour passer cette étape"), {
                                    type: 'danger',
                                    title: 'Confirmation requise',
                                    confirmText: 'Confirmer',
                                    cancelText: 'Annuler',
                                });
                                return ok;
                            },

                        });
                    });
                </script>
            </x-slot:components>
        </x-card>
        @elseif ($step === 'seeders')
        <x-card title="Lancer les seeders" subtitle="Initialiser les données de base (rôles, permissions...)">
            <x-form method="post" action="" class="space-y-5">
                <x-slot:components>
                    <x-alert variant="info" :dismissible="false">
                        <x-slot:components>
                            <div class="space-y-3 my-3 text-sm text-gray-600 dark:text-gray-300">
                                <p>
                                    Les seeders permettent de créer les données nécessaires au
                                    fonctionnement de la plateforme.
                                </p>

                                <div class="flex flex-wrap gap-2">
                                    <span class="px-2.5 py-1 rounded-md bg-gray-100 dark:bg-gray-700
                     text-gray-700 dark:text-gray-200">
                                        Rôles
                                    </span>

                                    <span class="px-2.5 py-1 rounded-md bg-gray-100 dark:bg-gray-700
                     text-gray-700 dark:text-gray-200">
                                        Permissions
                                    </span>

                                    <span class="px-2.5 py-1 rounded-md bg-gray-100 dark:bg-gray-700
                     text-gray-700 dark:text-gray-200">
                                        Paramètres
                                    </span>

                                    <span class="px-2.5 py-1 rounded-md bg-gray-100 dark:bg-gray-700
                     text-gray-700 dark:text-gray-200">
                                        Données de référence
                                    </span>
                                </div>

                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    Ces données sont fournies par l’application et permettent de disposer
                                    d’un environnement initial correctement configuré.
                                </p>
                            </div>
                            <div class="grid gap-5 sm:grid-cols-2 card-footer">
                                <x-button html="Lancer les seeders" type="submit" class="add"
                                    :attributes="['formaction'=>'/install/database/seed']" />
                                <x-button html="Passer cette étape" type="submit" class="suspend"
                                    :attributes="['formaction'=>'/install/database/seed?skip=1']" />
                            </div>
                        </x-slot:components>
                    </x-alert>

                </x-slot:components>
            </x-form>
        </x-card>
        @elseif ($step === 'mail')
        <x-card title="Verification des services de messagerie" :passed="!$mailVerificationPending">
            <x-form method="post" action="/install/mail/confirm" class="space-y-5" :attributes="['x-show'=>'!enabled']">
                <x-slot:components>
                    <x-alert variant="success" :message="'Un code de vérification a été envoyé à
                        <strong>'. ($verification_email ?? '').'</strong>'" :dismissible="false" />
                    <x-input name="verification_code" type="text" label="Code de vérification"
                        :error="$errors['verification_code'] ?? []" :required="true"
                        :value=" $mail['verification_code'] ?? ''" />
                    <x-button html="Vérifier" type="submit" class="save" parent_class="my-3" />
                    <div class="grid gap-5 sm:grid-cols-2" x-data>
                        <x-button html="Changer l'adresse de vérification" type="button" class="restore"
                            :events="['@click'=>'$store.installation.changeVerificationMail()',]"
                            loadingExpr="$store.installation.loading" />
                        <x-button html="Renvoyer le code" type="button" class="edit" :events="['@click'=>'$store.installation.resend()',
                            ':disabled'=>'!$store.installation.resendActive']"
                            loadingExpr="$store.installation.loading" />
                        <script>
                            document.addEventListener('alpine:init', () => {
                                Alpine.store('installation', {
                                    loading: false,
                                    resendActive: true,
                                    changeActive: true,
                                    async resend() {
                                        const token = getCsrfToken();
                                        this.resendActive = false;
                                        try {
                                            const response = await fetch("/install/mail/resend-code?token=" + token, {
                                                method: 'POST',
                                                headers: {
                                                    'Content-Type': 'application/json',
                                                    'X-Requested-With': 'XMLHttpRequest'
                                                },
                                            });

                                            const result = await response.json();

                                            if (result.success) {
                                                Toaster.info(result.message ?? 'Le code a été renvoyé');
                                            } else {
                                                if (result.errors) {
                                                    Toaster.warning(result.errors);
                                                }
                                                if (result.sessionExpired) {
                                                    sessionExpired();
                                                }
                                            }
                                        } catch (error) {
                                            // Une requête annulée (AbortError) n'est pas une vraie erreur : on l'ignore silencieusement
                                            if (error.name !== 'AbortError') {
                                                Toaster.warning('Erreur de connexion. Veuillez réessayer.');
                                            }
                                        } finally {
                                            setTimeout(() => {
                                                this.resendActive = true;
                                            }, 30 * 1000);
                                            this.loading = false;
                                        }
                                    },
                                    async changeVerificationMail() {
                                        const verification_email = await Toaster.prompt(
                                            [{
                                                name: 'verification_email',
                                                label: 'Nouvelle adresse email',
                                                type: 'email',
                                                required: true
                                            }], {
                                            title: "Changement de l'adresse de verification"
                                        }
                                        );
                                        if (!verification_email) return;
                                        const token = getCsrfToken();
                                        this.changeActive = false;
                                        try {
                                            const response = await fetch('/install/mail/change-vrification?token=' + token, {
                                                method: 'POST',
                                                headers: {
                                                    'Content-Type': 'application/json',
                                                    'X-Requested-With': 'XMLHttpRequest'
                                                },
                                                body: JSON.stringify({
                                                    // csrf_token: getCsrfToken(),
                                                    verification_email: verification_email
                                                })
                                            });

                                            const result = await response.json();

                                            if (result.success) {
                                                Toaster.info(result.message ?? "Le code est envoyé vers la nouvelle adresse!");
                                            } else {
                                                if (result.errors) {
                                                    Toaster.warning(result.errors);
                                                }
                                                if (result.sessionExpired) {
                                                    sessionExpired();
                                                }
                                            }
                                        } catch (error) {
                                            // Une requête annulée (AbortError) n'est pas une vraie erreur : on l'ignore silencieusement
                                            if (error.name !== 'AbortError') {
                                                Toaster.warning('Erreur de connexion. Veuillez réessayer.');
                                            }
                                        } finally {
                                            setTimeout(() => {
                                                this.changeActive = true;
                                            }, 30 * 1000);
                                            this.loading = false;
                                        }
                                    },
                                });
                            });
                        </script>
                    </div>
                </x-slot:components>
            </x-form>
        </x-card>
        <x-card title="les services de messagerie" :passed="$mailVerificationPending" :xData="$xData">
            <x-form method="post" action="/install/mail" class="space-y-5">
                <x-slot:components>
                    <x-checkbox name="use_mail" label="Utiliser les services de messagerie"
                        :checked="!empty($mail['use_mail']) ? true : false" :attributes="['x-model'=>'enabled']" />
                    <div x-show="enabled">
                        <x-select label="Service" name="driver" :required="true" :defaultOption="$mail['driver'] ?? ''"
                            parent_class="col" :error="!empty($errors['driver']) ? $errors['driver'][0] : ''" :options="[
                        ['value'=>'smtp-custom','label'=>'SMTP personnalisé'],
                        ['value'=>'smtp-gmail','label'=>'Gmail'],
                        ['value'=>'smtp-gmail-oauth','label'=>'Gmail OAuth2'],
                        ['value'=>'smtp-outlook-oauth2','label'=>'Outlook OAuth2'],
                        ]" :attributes="['x-model'=>'driver']" />

                        <div x-show="driver === 'smtp-custom'" class="grid gap-5 sm:grid-cols-2">
                            <x-input name="host" type="text" label="Hôte" :error="$errors['host'] ?? []"
                                :value=" $mail['host'] ?? ''"
                                :attributes="[':required'=>'driver === \'smtp-custom\'']" />
                            <x-input name="port" type="text" label="Port" :error="$errors['port'] ?? []"
                                :value=" $mail['port'] ?? ''"
                                :attributes="[':required'=>'driver === \'smtp-custom\'']" />
                            <x-select label="Chiffrement" name="encryption" :defaultOption="$mail['encryption'] ?? ''"
                                parent_class="col"
                                :error="!empty($errors['encryption']) ? $errors['encryption'][0] : ''" :options="[
                        ['value'=>'tls','label'=>'TLS'],
                        ['value'=>'ssl','label'=>'SSL'],
                        ['value'=>'none','label'=>'Aucune'],
                        ]" />
                            <x-select label="Authentification" name="auth" :defaultOption="$mail['auth'] ?? ''"
                                parent_class="col" :error="!empty($errors['auth']) ? $errors['auth'][0] : ''" :options="[
                        ['value'=>'plain','label'=>'plain'],
                        ['value'=>'login','label'=>'login'],
                        ['value'=>'none','label'=>'Aucune'],
                        ]" />
                        </div>
                        <div x-show="driver === 'smtp-gmail-oauth2' || driver === 'smtp-outlook-oauth2'"
                            class="grid gap-5 sm:grid-cols-2">
                            <x-input name="client_id" type="text" label="Client ID" :error="$errors['client_id'] ?? []"
                                :value=" $mail['client_id'] ?? ''"
                                :attributes="[':required'=>'driver === \'smtp-gmail-oauth2\' || driver === \'smtp-outlook-oauth2\'']" />
                            <x-input name="client_secret" type="password" label="Client secret"
                                :error="$errors['client_secret'] ?? []" :value=" $mail['client_secret'] ?? ''"
                                :attributes="[':required'=>'driver === \'smtp-gmail-oauth2\' || driver === \'smtp-outlook-oauth2\'']" />
                            <x-input name="refresh_token" type="password" label="Refresh token"
                                :error="$errors['refresh_token'] ?? []" :value=" $mail['refresh_token'] ?? ''"
                                :attributes="[':required'=>'driver === \'smtp-gmail-oauth2\' || driver === \'smtp-outlook-oauth2\'']" />
                            <x-input name="tenant_id" label="Tenant ID" :error="$errors['tenant_id'] ?? []"
                                :value="$mail['tenant_id'] ?? ''"
                                :parentAttributes="['x-show'=>'driver === \'smtp-outlook-oauth2\'']"
                                :attributes="[':required'=>'driver === \'smtp-outlook-oauth2\'']" />
                        </div>

                        <x-alert variant="info" title="Attention" message="" class=" card-footer">
                            <x-slot:components>
                                <x-list :ordered="true" type="disc">
                                    <x-slot:components>
                                        Afin de valider le service utilisé, vous êtes invité à entrez les données
                                        suivantes:
                                    </x-slot:components>
                                    <x-slot:components>
                                        <b>Utilisateur / adresse</b>: de la boite mail que vous voulez utiliser pour
                                        envoyer les
                                        emails
                                    </x-slot:components>
                                    <x-slot:components>
                                        <b>Mot de passe / secret</b>: du compte utilisé comme <b>Utilisateur /
                                            adresse</b>
                                    </x-slot:components>
                                    <x-slot:components>
                                        <b>Email de vérification</b>: Une adresse email que vous avez accès.Si les
                                        données
                                        utilisées sont correctes, le service de mailing utilise cette adresse pour vous
                                        envoyer
                                        un code de vérification que vous devez entrer pour valider et vérifier le bon
                                        fonctionnement du service.
                                    </x-slot:components>
                                </x-list>
                            </x-slot:components>
                        </x-alert>
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-input name="mail_username" type="username" label="Utilisateur / adresse" :required="true"
                                :error="$errors['mail_username'] ?? []" :value=" $mail['mail_username'] ?? ''" />
                            <x-input name="mail_password" type="password" label="Mot de passe / secret"
                                :attributes="[':required'=>'driver === \'smtp-gmail\'']"
                                :error="$errors['mail_password'] ?? []" :value=" $mail['mail_password'] ?? ''" />
                            <x-input name="verification_email" type="email" label="Email de vérification"
                                :required="true" :error="$errors['verification_email'] ?? []"
                                :value=" $mail['verification_email'] ?? ''" />
                        </div>
                    </div>
                    <div class="card-footer">
                        <x-button label="Continuer" type="submit" class="submit" :attributes="['x-show'=>'enabled']" />
                    </div>
                </x-slot:components>
            </x-form>
            <x-form method="post" action="/install/mail" class="space-y-5" :attributes="['x-show'=>'!enabled']">
                <x-slot:components>
                    <x-button label="Ne pas utiliser ces services" type="submit" class="secondary" />
                </x-slot:components>
            </x-form>
        </x-card>
        @elseif ($step === 'websocket')
        <x-card title="Configurer le serveur WebSocket"
            subtitle="Optionnel : nécessaire uniquement pour les fonctionnalités temps réel (notifications, présence, mises à jour en direct)"
            :xData="'{enabled:'. (!empty($websocket['use_websocket']) ? 'true' : 'false') .'}'">
            <x-form method="post" action="/install/websocket" class="space-y-5">
                <x-slot:components>
                    <x-checkbox name="use_websocket" label="Utiliser un serveur WebSocket"
                        :checked="!empty($websocket['use_websocket']) ? true : false"
                        :attributes="['x-model'=>'enabled']" />
                    <div x-show="enabled" class="grid gap-5 sm:grid-cols-2">
                        <x-input name="host" type="text" label="Adresse d'écoute" :error="$errors['host'] ?? []"
                            :required="true" :value="$websocket['host'] ?? '127.0.0.1'"
                            icon="<i class='fa-solid fa-link'></i>" />
                        <x-input name="port" type="text" label="Port" :error="$errors['port'] ?? []" :required="true"
                            :value="$websocket['port'] ?? '8081'" />
                        <x-input name="allowed_origins" type="text" label="Origines autorisées"
                            :error="$errors['allowed_origins'] ?? []"
                            :value="$websocket['allowed_origins'] ?? ($default_origins ?? '')" />
                        <x-input name="public_url" type="text" label="URL publique (optionnel)"
                            :error="$errors['public_url'] ?? []" :value="$websocket['public_url'] ?? ''"
                            placeholder="wss://exemple.com/ws" />
                    </div>
                    <x-alert variant="info" :dismissible="false" :attributes="['x-show'=>'enabled']">
                        <x-slot:components>
                            <div class="space-y-2 text-sm">
                                <p>Un secret de signature des tickets temps réel est généré automatiquement.</p>
                                <p>L'installation ne démarre pas le serveur : lancez-le ensuite avec le script
                                    temps réel (service systemd recommandé). Plusieurs origines peuvent être séparées
                                    par des virgules.</p>
                                <p>
                                    @if (!empty($websocket_db_available))
                                    Les tables nécessaires au temps réel seront créées et initialisées (organisations,
                                    règles de canaux).
                                    @else
                                    Le service de base de données n'est pas utilisé : aucune table ne sera créée.
                                    @endif
                                </p>
                            </div>
                        </x-slot:components>
                    </x-alert>
                    <div class="card-footer">
                        <x-button label="Continuer" type="submit" class="submit" :attributes="['x-show'=>'enabled']" />
                    </div>
                </x-slot:components>
            </x-form>
            <x-form method="post" action="/install/websocket" class="space-y-5" :attributes="['x-show'=>'!enabled']">
                <x-slot:components>
                    <x-button label="Ne pas utiliser le serveur WebSocket" type="submit" class="secondary" />
                </x-slot:components>
            </x-form>
        </x-card>
        @elseif ($step === 'administrator')
        <x-card title="Création du compte administrateur" :xData="'{enabled:true}'">
            <x-slot:components :passed="empty($migration_skiped)">
                <x-alert variant="warning" title="Attention" message="" class=" card-footer" :dismissible="false">
                    <x-slot:components :passed="$migration_skiped !== 'migration' && $migration_skiped !== 'database'">
                        Vous avez passé l’étape <b>{{ $migration_skiped === 'migration' ? '« Migration »' : '« Base de
                            données »' }}</b>.
                        Les migrations ne peuvent donc pas être exécutées et la création du compte administrateur est
                        impossible.
                    </x-slot:components>
                    <x-slot:components :passed="$migration_skiped !== 'seeders'">
                        Vous avez passé l’étape <b>« Seeders »</b>.
                        Les migrations ne peuvent donc pas être exécutées et la création du compte administrateur est
                        impossible.
                    </x-slot:components>
                    <x-slot:components>
                        <x-form method="post" action="" class="space-y-5">
                            <x-slot:components>
                                <div class="grid gap-5 sm:grid-cols-2 card-footer">
                                    <x-button html="Relancer l'étape de Migration" type="submit" class="restore"
                                        :passed="$migration_skiped !== 'migration'"
                                        :attributes="['formaction'=>'/install/clean/migration']" />
                                    <x-button html="Relancer l'étape de Base de données" type="submit" class="restore"
                                        :passed="$migration_skiped !== 'database'"
                                        :attributes="['formaction'=>'/install/clean/database']" />
                                    <x-button html="Relancer l'étape des Seeders" type="submit" class="restore"
                                        :passed="$migration_skiped !== 'seeders'"
                                        :attributes="['formaction'=>'/install/clean/seeders']" />
                                </div>
                            </x-slot:components>
                        </x-form>
                    </x-slot:components>
                    <x-slot:components>
                        <x-form method="post" action="/install/finish" class="space-y-5 card-footer" :attributes="['x-data' =>'','x-ref' => 'form',
                          '@submit.prevent' => 'if (await $store.installation.confirmSkip(\'Voulez-vous vraiment terminer l’installation sans créer de compte administrateur ? Vous ne pourrez pas accéder aux fonctionnalités d’administration de l’application.   \')) $refs.form.submit()'
                        ]">
                            <x-slot:components>
                                <x-button html="Passer et terminer" type="submit" class="danger" />
                            </x-slot:components>
                        </x-form>
                        <script>
                            document.addEventListener('alpine:init', () => {
                                Alpine.store('installation', {
                                    async confirmSkip(message) {
                                        const ok = await Toaster.confirm(
                                            (message ?? "Confirmer pour passer cette étape"), {
                                            type: 'danger',
                                            title: 'Confirmation requise',
                                            confirmText: 'Confirmer',
                                            cancelText: 'Annuler',
                                        });
                                        return ok;
                                    },

                                });
                            });
                        </script>
                    </x-slot:components>
                </x-alert>
            </x-slot:components>
            <x-slot:components :passed="!empty($migration_skiped)">
                <x-form method="post" action="/install/administrator/create" class="space-y-5">
                    <x-slot:components :passed="empty($existingAdminMail) ?? true">
                        <x-alert variant="info" title="Attention" message="" class=" card-footer" :dismissible="false">
                            <x-slot:components>
                                <h2 class="h2">Un compte administrateur existe déjà.</h2>
                                <div class="container">
                                    L'adresse associée à ce compte est : <b>{{ $existingAdminMail ?? '' }}</b>
                                </div>
                                <div class="card-body">
                                    Si ce compte a été créé lors d'une précédente tentative d'installation, saisissez
                                    son
                                    mot de passe pour le conserver et terminer l'installation.
                                    <div class="mt-1">
                                        Si vous ne connaissez pas ce mot de passe, vous pouvez
                                        <x-button html="recommencer" type="button" class="link"
                                            :events="['@click'=>'$store.installation.clearAdmins()']" />
                                        la création du compte
                                    </div>
                                </div>
                                <x-col slot="test" class="card-footer">
                                    <x-slot:components>
                                        <x-button html="Vérifier" type="button" class="restore"
                                            :events="['@click'=>'$store.installation.verifyCredentials()',]" />
                                    </x-slot:components>
                                </x-col>
                            </x-slot:components>
                        </x-alert>
                    </x-slot:components>
                    <x-slot:components :passed="!empty($existingAdminMail)">
                        <div class="grid gap-5 sm:grid-cols-2" x-effect="$store.installation.clear && $el.remove()">
                            <x-input name=" name" id="name" xModel="$store.installation.form.name" type="text"
                                label="Nom complet" :alpineErrors="true" store="installation" :required="true"
                                :value=" $administrator['name'] ?? ''" icon="<i class='fa-solid fa-user'></i>" />
                            <x-input name="email" id="email" xModel="$store.installation.form.email" type="text"
                                label="Adresse email" :alpineErrors="true" store="installation" :required="true"
                                :value=" $administrator['email'] ?? ''" />
                            <x-input name="username" id="username" xModel="$store.installation.form.username"
                                type="text" :alpineErrors="true" label="Nom d'utilisateur" store="installation"
                                :required="true" :value=" $administrator['username'] ?? ''"
                                icon="<i class='fa-solid fa-user '></i>" />
                            <x-input name="phone" id="phone" xModel="$store.installation.form.phone" type="text"
                                :alpineErrors="true" label="Numéro de téléphone" store="installation"
                                :value=" $administrator['phone'] ?? ''" />
                            <x-input name="password" id="password" xModel="$store.installation.form.password"
                                type="password" :alpineErrors="true" label="Mot de passe" store="installation"
                                :required="true" :value=" $administrator['password'] ?? ''" />
                            <x-input name="confirm_password" id="confirm_password"
                                xModel="$store.installation.form.confirm_password" :alpineErrors="true" type="password"
                                label="Confirmer le mot de passe" store="installation" :required="true"
                                :value=" $administrator['confirm_password'] ?? ''" />
                        </div>
                        <template x-if="$store.installation.clear">
                            <x-alert variant="info" :title="$app_name ?? 'NM FRAMEWORK'" :dismissible="false">
                                <x-slot:components>
                                    La configuration de votre application <b class="underline">{{ $app_name ?? 'NM
                                        FRAMEWORK' }}</b> a été terminée, maintenant vous pouvez
                                    <a class="btn-link" href="/connexion"><b>accèder</b></a> à votre tableau de
                                    bord ou bien <a class="btn-link" href="/connexion"><b>visiter</b></a> la page
                                    d'acceuil.
                                </x-slot:components>
                            </x-alert>
                        </template>
                        <x-button html="Enregistrer" type="button" class="save" :events="['@click'=>'$store.installation.submit()',
                                ':disabled'=>'!$store.installation.submitActive',
                                'x-effect'=>'$store.installation.clear && $el.remove()',]"
                            loadingExpr="$store.installation.loading" icon="save" parent_class="my-2" />
                    </x-slot:components>
                    <x-slot:components>
                        <script>
                            document.addEventListener('alpine:init', () => {
                                Alpine.store('installation', {
                                    loading: false,
                                    submitActive: true,
                                    changeActive: true,
                                    clear: false,
                                    @if (empty($existingAdminMail))
                                    form: {
                                        name: '',
                                            email: '',
                                                username: '',
                                                    phone: '',
                                                        password: '',
                                                            confirm_password: '',
                                    },
                                errors: [],
                                    verification() {
                                    this.errors = {};
                                    let isValid = true;

                                    // --- Nom ---
                                    if (!this.form.name.trim()) {
                                        this.errors.name = "Le nom est requis.";
                                        isValid = false;
                                    } else if (this.form.name.trim().length < 2) {
                                        this.errors.name = "Le nom doit contenir au moins 2 caractères.";
                                        isValid = false;
                                    }

                                    // --- Email ---
                                    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                                    if (!this.form.email.trim()) {
                                        this.errors.email = "L'email est requis.";
                                        isValid = false;
                                    } else if (!emailRegex.test(this.form.email)) {
                                        this.errors.email = "Format d'email invalide.";
                                        isValid = false;
                                    }

                                    // --- Username ---
                                    const usernameRegex = /^[a-zA-Z0-9_]{3,20}$/;
                                    if (!this.form.username.trim()) {
                                        this.errors.username = "Le nom d'utilisateur est requis.";
                                        isValid = false;
                                    } else if (!usernameRegex.test(this.form.username)) {
                                        this.errors.username = "3 à 20 caractères : lettres, chiffres, underscore uniquement.";
                                        isValid = false;
                                    }

                                    // --- Téléphone ---
                                    const phoneRegex = /^[0-9+\s-]{8,15}$/;
                                    if (this.form.phone.trim() && !phoneRegex.test(this.form.phone)) {
                                        this.errors.phone = "Numéro de téléphone invalide.";
                                        isValid = false;
                                    }

                                    // --- Mot de passe ---
                                    const passwordRegex = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)[A-Za-z\d\W]{8,}$/;
                                    if (!this.form.password) {
                                        this.errors.password = "Le mot de passe est requis.";
                                        isValid = false;
                                    } else if (!passwordRegex.test(this.form.password)) {
                                        this.errors.password = "8 caractères min., avec majuscule, minuscule et chiffre.";
                                        isValid = false;
                                    }

                                    // --- Confirmation du mot de passe ---
                                    if (!this.form.confirm_password) {
                                        this.errors.confirm_password = "Veuillez confirmer le mot de passe.";
                                        isValid = false;
                                    } else if (this.form.password !== this.form.confirm_password) {
                                        this.errors.confirm_password = "Les mots de passe ne correspondent pas.";
                                        isValid = false;
                                    }
                                    return isValid;
                                },
                                    async submit() {
                                    if (!this.verification()) {
                                        this.submitActive;
                                        return
                                    };
                                    const token = getCsrfToken();
                                    this.submitActive = false;
                                    try {
                                        const response = await fetch("/install/administrator/create?token=" + token, {
                                            method: 'POST',
                                            headers: {
                                                'Content-Type': 'application/json',
                                                'X-Requested-With': 'XMLHttpRequest'
                                            },
                                            body: JSON.stringify(this.form)
                                        });

                                        const result = await response.json();

                                        if (result.success) {
                                            this.clear = true;
                                            Toaster.info(result.message ?? 'Le compte est créé avec succès');
                                            if (result.redirect) window.location.assign(result.redirect);
                                        } else {
                                            if (result.errors) {
                                                const errorList = result.errors;
                                                if (errorList.general)
                                                    Toaster.warning(errorList.general);
                                                if (errorList.had_admin) await this.verifyCredentials(errorList.had_admin);
                                                this.errors = errorList;
                                            }
                                            if (result.sessionExpired) {
                                                sessionExpired();
                                            }
                                        }
                                    } catch (error) {
                                        // Une requête annulée (AbortError) n'est pas une vraie erreur : on l'ignore silencieusement
                                        if (error.name !== 'AbortError') {
                                            Toaster.warning('Erreur de connexion. Veuillez réessayer.');
                                        }
                                    } finally {
                                        setTimeout(() => {
                                            this.submitActive = true;
                                        }, 30 * 1000);
                                        this.loading = false;
                                    }
                                },
                                @else
                                    async verifyCredentials(message) {
                                    const password = await Toaster.prompt([{
                                        name: 'password',
                                        label: 'Mot de passe',
                                        type: 'password',
                                        required: true
                                    },], {
                                        type: 'info',
                                        title: message,
                                        confirmText: 'Vérifier'
                                    });
                                    if (!password) return;
                                    const token = getCsrfToken();
                                    this.submitActive = false;
                                    try {
                                        const response = await fetch("/install/administrator/verify?token=" + token, {
                                            method: 'POST',
                                            headers: {
                                                'Content-Type': 'application/json',
                                                'X-Requested-With': 'XMLHttpRequest'
                                            },
                                            body: JSON.stringify({
                                                password: password,
                                                email: '{{ $existingAdminMail ?? '
                                                    ' }}'
                                                })
                                        });

                                        const result = await response.json();

                                        if (result.success) {
                                            this.clear = true;
                                            Toaster.info(result.message ?? 'Verification avec succès!');
                                            if (result.redirect) window.location.assign(result.redirect);
                                        } else {
                                            if (result.errors) {
                                                const errorList = result.errors;
                                                if (errorList.general)
                                                    Toaster.warning(errorList.general);
                                            }
                                            if (result.sessionExpired) {
                                                sessionExpired();
                                            }
                                        }
                                    } catch (error) {
                                        // Une requête annulée (AbortError) n'est pas une vraie erreur : on l'ignore silencieusement
                                        if (error.name !== 'AbortError') {
                                            Toaster.warning('Erreur de connexion. Veuillez réessayer.');
                                        }
                                    } finally {
                                        setTimeout(() => {
                                            this.submitActive = true;
                                        }, 30 * 1000);
                                        this.loading = false;
                                    }
                                },
                                    async clearAdmins() {
                                    const ok = await Toaster.confirm(
                                        "Confirmer pour recommencer l'étape de création du compte administrateur", {
                                        type: 'warning',
                                        title: 'Confirmation requise',
                                        confirmText: 'Recommencer',
                                        cancelText: 'Annuler',
                                    });
                                    if (!ok) return;
                                    try {
                                        const response = await fetch('/install/clean/administrator', {
                                            method: 'POST',
                                            headers: {
                                                'Content-Type': 'application/x-www-form-urlencoded',
                                                'X-Requested-With': 'XMLHttpRequest'
                                            },
                                            body: new URLSearchParams({ token: getCsrfToken() })
                                        });
                                        const result = await response.json();
                                        if (result.success) {
                                            window.location.assign(result.redirect);
                                        } else {
                                            const errorMessage = result.errors && result.errors.general;
                                            Toaster.warning(errorMessage || 'Impossible de recommencer la création du compte administrateur.');
                                        }
                                    } catch (error) {
                                        Toaster.warning('Erreur de connexion. Veuillez réessayer.');
                                    }
                                },
                                @endif
                            });
                            });
                        </script>
                    </x-slot:components>
                </x-form>
            </x-slot:components>
        </x-card>
        @else
        <x-alert variant="info" title="NM Framework" message="" :dismissible="false">
            <x-slot:components>
                <x-list :ordered="true" type="disc">
                    <x-slot:components>
                        Some infos about the framework
                    </x-slot:components>
                </x-list>
            </x-slot:components>
        </x-alert>
        @endif
    </main>
</div>
@endsection