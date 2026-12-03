<?php
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="<?= $escape((string) ($locale ?? 'fr-FR')) ?>" dir="<?= $escape((string) ($locale_direction ?? 'ltr')) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Installation terminée</title>
    <link rel="stylesheet" href="/assets/css/tailwind.css">
</head>
<body class="min-h-screen bg-slate-950 text-slate-100">
    <main class="mx-auto flex min-h-screen max-w-2xl items-center px-5 py-12">
        <section class="w-full rounded-2xl border border-slate-700 bg-slate-900 p-8 shadow-xl">
            <p class="text-sm font-semibold uppercase tracking-widest text-emerald-400">Installation terminée</p>
            <h1 class="mt-3 text-3xl font-bold">Choisissez le mode d’accès</h1>
            <p class="mt-4 text-slate-300">
                L’installation initiale est verrouillée et ne pourra plus être relancée par HTTP.
                La maintenance reste active tant que vous ne choisissez pas explicitement de la désactiver.
            </p>

            <?php if (!empty($error)): ?>
                <p role="alert" class="mt-5 rounded-lg border border-red-800 bg-red-950 p-3 text-sm text-red-200">
                    <?= $escape((string) $error) ?>
                </p>
            <?php endif ?>

            <form method="post" action="/install/complete/maintenance" class="mt-8 flex flex-col gap-3 sm:flex-row">
                <input type="hidden" name="csrf_token" value="<?= $escape((string) $csrf_token) ?>">
                <button type="submit" name="maintenance" value="disable"
                    class="rounded-lg bg-emerald-600 px-5 py-3 font-semibold text-white hover:bg-emerald-500">
                    Désactiver la maintenance
                </button>
                <button type="submit" name="maintenance" value="keep"
                    class="rounded-lg border border-slate-600 px-5 py-3 font-semibold text-slate-100 hover:bg-slate-800">
                    Garder la maintenance
                </button>
            </form>
        </section>
    </main>
</body>
</html>
