@extends('layouts.app')
@meta('csrf_token', $csrf_token)
@title(($title ?? 'Créer un compte') . ' - ' . ucfirst(app()->config('app.name')))

<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$messages = [];
foreach (($errors ?? []) as $error) {
    foreach (is_array($error) ? $error : [$error] as $message) {
        if (is_scalar($message) && (string) $message !== '') {
            $messages[] = (string) $message;
        }
    }
}
?>

@section('content')
@include('partials.site-nav', ['active' => 'register', 'elements' => false])

<main class="min-h-dvh bg-[#cfe8dc] px-4 py-10 text-[#10302c] antialiased dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
    <div class="mx-auto grid min-h-[calc(100dvh-160px)] max-w-6xl items-center gap-10 lg:grid-cols-[0.9fr_1.1fr]">
        <header>
            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#10302c]/60 dark:text-[#cfe8dc]/60">Nouvelle adhésion</p>
            <h1 class="mt-4 max-w-lg text-5xl font-black leading-[0.95] [font-stretch:80%] sm:text-6xl">
                Votre espace commence ici.
            </h1>
            <p class="mt-6 max-w-lg text-base leading-7 text-[#10302c]/70 dark:text-[#cfe8dc]/70">
                Créez votre compte pour accéder à l’application. Vos accès seront configurés automatiquement.
            </p>
        </header>

        <section class="rounded-md bg-white p-6 shadow-[0_6px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_6px_0_#3a5f59] sm:p-8">
            <?php if (!empty($success)): ?>
                <div class="flex flex-col items-center py-8 text-center">
                    <span class="flex h-14 w-14 items-center justify-center rounded-full bg-[#ff7a1a] text-2xl font-black text-[#10302c] shadow-[0_4px_0_#10302c]">✓</span>
                    <h2 class="mt-6 text-3xl font-black">Compte créé</h2>
                    <p class="mt-3 max-w-sm text-sm leading-6 text-[#10302c]/70 dark:text-[#cfe8dc]/70">
                        Votre compte est prêt. Connectez-vous pour accéder aux fonctionnalités qui vous sont assignées.
                    </p>
                    <a href="/connexion" class="mt-6 inline-flex min-h-11 w-full items-center justify-center rounded-md bg-[#ff7a1a] px-5 text-sm font-bold text-[#10302c] shadow-[0_4px_0_#10302c]">
                        Se connecter
                    </a>
                </div>
            <?php else: ?>
                <h2 class="text-2xl font-black">Créer un compte</h2>

                <?php if ($messages !== []): ?>
                    <div role="alert" class="mt-5 rounded-md border border-red-300 bg-red-50 p-4 text-sm text-red-800">
                        <ul class="list-disc space-y-1 pl-5">
                            <?php foreach ($messages as $message): ?>
                                <li><?= $escape($message) ?></li>
                            <?php endforeach ?>
                        </ul>
                    </div>
                <?php endif ?>

                <form method="POST" action="/register" class="mt-6 space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <label class="block">
                        <span class="mb-1.5 block text-sm font-bold">Nom complet</span>
                        <input name="name" type="text" required minlength="3" maxlength="120" autocomplete="name"
                            value="<?= $escape($old['name'] ?? '') ?>"
                            class="min-h-11 w-full rounded-md border border-[#10302c]/20 bg-white px-4 text-sm text-[#10302c] outline-none focus:ring-2 focus:ring-[#ff7a1a] dark:border-[#cfe8dc]/20 dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
                    </label>
                    <label class="block">
                        <span class="mb-1.5 block text-sm font-bold">Adresse e-mail</span>
                        <input name="email" type="email" required maxlength="120" autocomplete="email"
                            value="<?= $escape($old['email'] ?? '') ?>"
                            class="min-h-11 w-full rounded-md border border-[#10302c]/20 bg-white px-4 text-sm text-[#10302c] outline-none focus:ring-2 focus:ring-[#ff7a1a] dark:border-[#cfe8dc]/20 dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
                    </label>
                    <label class="block">
                        <span class="mb-1.5 block text-sm font-bold">Mot de passe</span>
                        <input name="password" type="password" required minlength="8" maxlength="200" autocomplete="new-password"
                            class="min-h-11 w-full rounded-md border border-[#10302c]/20 bg-white px-4 text-sm text-[#10302c] outline-none focus:ring-2 focus:ring-[#ff7a1a] dark:border-[#cfe8dc]/20 dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
                    </label>
                    <label class="block">
                        <span class="mb-1.5 block text-sm font-bold">Confirmer le mot de passe</span>
                        <input name="password_confirmation" type="password" required minlength="8" maxlength="200" autocomplete="new-password"
                            class="min-h-11 w-full rounded-md border border-[#10302c]/20 bg-white px-4 text-sm text-[#10302c] outline-none focus:ring-2 focus:ring-[#ff7a1a] dark:border-[#cfe8dc]/20 dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
                    </label>
                    <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-md bg-[#ff7a1a] px-5 text-sm font-bold text-[#10302c] shadow-[0_4px_0_#10302c]">
                        Créer mon compte
                    </button>
                </form>
                <p class="mt-6 text-center text-sm">
                    Vous avez déjà un compte ?
                    <a href="/connexion" class="font-bold underline underline-offset-4">Se connecter</a>
                </p>
            <?php endif ?>
        </section>
    </div>
</main>
@endsection
