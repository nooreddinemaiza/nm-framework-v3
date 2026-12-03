@extends('layouts.app')
@meta('csrf_token', $csrf_token)
@title(($pageTitle ?? 'Créer un compte') . ' - ' . ucfirst(app()->config('app.name')))

<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$group = $invitation['group'] ?? [];
$groupName = (string) ($group['name'] ?? 'votre groupe');
$groupImage = (string) ($group['image'] ?? '/dashboard/assets/group-image/default.png');
$groupDescription = trim((string) ($group['description'] ?? ''));
$membersCount = (int) ($group['members_count'] ?? 0);
$roleName = (string) ($invitation['registration_role_name'] ?? '');
$success = !empty($success);
$messages = [];
foreach (($errors ?? []) as $error) {
    foreach (is_array($error) ? $error : [$error] as $message) {
        if (is_scalar($message) && (string) $message !== '') {
            $messages[] = (string) $message;
        }
    }
}

// Classes partagées par les champs du formulaire
$inputClass = 'peer block w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-10 pr-3 text-sm text-slate-900 '
    . 'placeholder:text-slate-400 transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 '
    . 'dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder:text-slate-500 '
    . 'dark:focus:border-indigo-400 dark:focus:ring-indigo-400/30';
$iconClass = 'pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-400 '
    . 'transition peer-focus:text-indigo-500 dark:text-slate-500 dark:peer-focus:text-indigo-400';
$labelClass = 'mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200';
?>

@section('content')
@include('partials.site-nav')

<main class="min-h-[calc(100vh-160px)] bg-slate-100 px-4 py-8 dark:bg-slate-950 sm:px-6 sm:py-12">
    <div
        class="mx-auto grid max-w-5xl overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800 lg:grid-cols-2">

        {{-- Colonne groupe --}}
        <section class="relative isolate flex min-h-[320px] flex-col justify-end overflow-hidden bg-indigo-700 dark:bg-indigo-900 lg:min-h-[640px]">
            <img src="<?= $escape($groupImage) ?>" alt="<?= $escape('Image du groupe ' . $groupName) ?>"
                onerror="this.onerror=null;this.src='/dashboard/assets/group-image/default.png'"
                class="absolute inset-0 -z-20 h-full w-full object-cover">
            <div class="absolute inset-0 -z-10 bg-gradient-to-t from-slate-950/95 via-slate-950/50 to-slate-950/10"></div>

            <div class="space-y-4 p-6 sm:p-8">
                <p class="inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-1 text-xs font-medium text-white ring-1 ring-white/25 backdrop-blur">
                    <i class="fa-solid fa-lock text-[11px]"></i>
                    Invitation privée
                </p>

                <h1 class="text-3xl font-extrabold leading-tight tracking-tight text-white sm:text-4xl">
                    Vous êtes invité à rejoindre <?= $escape($groupName) ?>
                </h1>

                <?php if ($groupDescription !== ''): ?>
                    <p class="line-clamp-4 max-w-md whitespace-pre-line text-sm leading-6 text-slate-200">
                        <?= $escape($groupDescription) ?>
                    </p>
                <?php endif; ?>

                <?php if ($membersCount > 0 || $roleName !== ''): ?>
                    <dl class="flex flex-wrap gap-x-6 gap-y-2 border-t border-white/20 pt-4 text-sm text-white">
                        <?php if ($membersCount > 0): ?>
                            <div class="flex items-center gap-2">
                                <i class="fa-solid fa-people-group text-slate-300"></i>
                                <dt class="sr-only">Membres</dt>
                                <dd><?= $membersCount ?> membre<?= $membersCount > 1 ? 's' : '' ?></dd>
                            </div>
                        <?php endif; ?>
                        <?php if ($roleName !== ''): ?>
                            <div class="flex items-center gap-2">
                                <i class="fa-solid fa-shield-halved text-slate-300"></i>
                                <dt class="sr-only">Type de compte</dt>
                                <dd>Compte <?= $escape($roleName) ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>
                <?php endif; ?>
            </div>
        </section>

        {{-- Colonne formulaire / états --}}
        <section class="flex flex-col justify-center p-6 sm:p-10">
            <?php if ($success): ?>
                <div class="flex flex-col items-center text-center">
                    <span class="flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-xl text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400">
                        <i class="fa-solid fa-check"></i>
                    </span>
                    <h2 class="mt-5 text-2xl font-bold text-slate-900 dark:text-white">Votre compte est créé</h2>
                    <p class="mt-2 max-w-sm text-sm leading-6 text-slate-600 dark:text-slate-400">
                        Vous avez rejoint <?= $escape($groupName) ?>. Connectez-vous pour y accéder.
                    </p>
                    <a href="/connexion"
                        class="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:bg-indigo-500 dark:hover:bg-indigo-400 dark:focus-visible:ring-offset-slate-900">
                        <i class="fa-solid fa-arrow-right-to-bracket"></i>
                        Se connecter
                    </a>
                </div>

            <?php elseif (!empty($invitationError)): ?>
                <div class="flex flex-col items-center text-center">
                    <span class="flex h-14 w-14 items-center justify-center rounded-full bg-amber-100 text-xl text-amber-600 dark:bg-amber-500/15 dark:text-amber-400">
                        <i class="fa-solid fa-link-slash"></i>
                    </span>
                    <h2 class="mt-5 text-2xl font-bold text-slate-900 dark:text-white">Invitation indisponible</h2>
                    <p class="mt-2 max-w-sm text-sm leading-6 text-slate-600 dark:text-slate-400">
                        <?= $escape($invitationError) ?>
                    </p>
                    <a href="/connexion"
                        class="mt-6 text-sm font-semibold text-indigo-600 hover:underline dark:text-indigo-400">
                        Se connecter avec un compte existant
                    </a>
                </div>

            <?php else: ?>
                <header class="mb-6">
                    <h2 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Créer votre compte</h2>
                    <p class="mt-1.5 text-sm leading-6 text-slate-600 dark:text-slate-400">
                        Renseignez vos informations pour rejoindre <?= $escape($groupName) ?>.
                    </p>
                </header>

                <?php if ($messages !== []): ?>
                    <div role="alert"
                        class="mb-5 flex gap-3 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
                        <i class="fa-solid fa-circle-exclamation mt-0.5 text-red-500 dark:text-red-400"></i>
                        <div>
                            <p class="font-semibold">Corrigez les points suivants :</p>
                            <ul class="mt-1 list-inside list-disc space-y-0.5">
                                <?php foreach ($messages as $message): ?>
                                    <li><?= $escape($message) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="/group-invitation/register" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="token" value="<?= $escape($token) ?>">

                    <div>
                        <label for="name" class="<?= $labelClass ?>">Nom complet</label>
                        <div class="relative">
                            <input id="name" name="name" type="text" minlength="6" maxlength="120" required
                                autocomplete="name" value="<?= $escape($old['name'] ?? '') ?>"
                                placeholder="N M" class="<?= $inputClass ?>">
                            <i class="fa-regular fa-user <?= $iconClass ?>"></i>
                        </div>
                    </div>

                    <div>
                        <label for="email" class="<?= $labelClass ?>">Adresse e-mail</label>
                        <div class="relative">
                            <input id="email" name="email" type="email" minlength="10" maxlength="120" required
                                autocomplete="email" value="<?= $escape($old['email'] ?? '') ?>"
                                placeholder="vous@exemple.com" class="<?= $inputClass ?>">
                            <i class="fa-regular fa-envelope <?= $iconClass ?>"></i>
                        </div>
                    </div>

                    <div>
                        <label for="password" class="<?= $labelClass ?>">Mot de passe</label>
                        <div class="relative">
                            <input id="password" name="password" type="password" minlength="8" required
                                autocomplete="new-password" aria-describedby="password-hint"
                                placeholder="8 caractères minimum" class="<?= $inputClass ?>">
                            <i class="fa-solid fa-lock <?= $iconClass ?>"></i>
                        </div>
                        <p id="password-hint" class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                            Utilisez au moins 8 caractères.
                        </p>
                    </div>

                    <button type="submit"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 active:bg-indigo-800 dark:bg-indigo-500 dark:hover:bg-indigo-400 dark:active:bg-indigo-600 dark:focus-visible:ring-offset-slate-900">
                        Créer mon compte et rejoindre le groupe
                    </button>
                </form>

                <p class="mt-6 text-center text-sm text-slate-600 dark:text-slate-400">
                    Vous avez déjà un compte ?
                    <a href="/connexion"
                        class="font-semibold text-indigo-600 hover:underline dark:text-indigo-400">Se connecter</a>
                </p>
            <?php endif; ?>
        </section>
    </div>

    <p class="mt-6 text-center text-xs text-slate-500 dark:text-slate-500">
        <i class="fa-solid fa-lock mr-1"></i> Vos informations restent privées.
    </p>
</main>
@endsection