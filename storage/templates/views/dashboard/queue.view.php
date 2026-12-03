<?php
$card = 'rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900/70';
$button = 'inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 disabled:cursor-not-allowed disabled:opacity-50';
?>

<x-container :reduiceable="false" :scrollable="true" class="mx-auto w-full" maxHeight="88vh" size="xxl">
    <div class="mx-auto w-full max-w-5xl space-y-6 p-2 sm:p-4">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="font-mono text-xs font-semibold uppercase tracking-[0.22em] text-teal-700 dark:text-teal-300">
                    Services / traitement asynchrone
                </p>
                <h1 class="mt-2 text-3xl font-semibold tracking-tight text-slate-950 dark:text-white">Service Queue</h1>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600 dark:text-slate-400">
                    Traitez les tâches en arrière-plan. Les emails sont mis en file uniquement lorsque le service et
                    son worker sont tous deux actifs; sinon, l’envoi reste synchrone.
                </p>
            </div>
            <div class="inline-flex items-center gap-2 rounded-full px-3.5 py-2 text-sm font-semibold ring-1 ring-inset <?= $worker_running
                ? 'bg-emerald-50 text-emerald-800 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30'
                : 'bg-slate-100 text-slate-700 ring-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700' ?>">
                <span class="h-2 w-2 rounded-full <?= $worker_running ? 'bg-emerald-500' : 'bg-slate-400' ?>"></span>
                <?= $worker_running ? 'Worker actif' : 'Worker arrêté' ?>
            </div>
        </header>

        <?php if (!empty($queue_message)): ?>
            <div role="status" class="rounded-xl border px-4 py-3 text-sm <?= ($queue_variant ?? '') === 'danger'
                ? 'border-red-200 bg-red-50 text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200'
                : 'border-teal-200 bg-teal-50 text-teal-900 dark:border-teal-500/30 dark:bg-teal-500/10 dark:text-teal-200' ?>">
                <p><?= htmlspecialchars($queue_message, ENT_QUOTES, 'UTF-8') ?></p>
                <?php if (($queue_variant ?? '') === 'danger'): ?>
                    <a class="mt-1 inline-block font-semibold underline" href="/dashboard/settings/logs">
                        Consulter le journal Queue dans les logs
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="grid gap-5 lg:grid-cols-[1.4fr_0.8fr]">
            <section class="<?= $card ?> overflow-hidden">
                <div class="border-b border-slate-200 px-6 py-5 dark:border-slate-800">
                    <p class="font-mono text-xs uppercase tracking-[0.18em] text-slate-500 dark:text-slate-400">État du service</p>
                    <h2 class="mt-1 text-lg font-semibold text-slate-950 dark:text-white">Configuration et worker</h2>
                </div>
                <div class="space-y-5 p-6">
                    <dl class="grid gap-4 sm:grid-cols-2">
                        <div class="rounded-xl bg-slate-50 p-4 dark:bg-slate-950/60">
                            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">Service</dt>
                            <dd class="mt-2 text-sm font-semibold <?= $queue_enabled ? 'text-teal-700 dark:text-teal-300' : 'text-slate-600 dark:text-slate-300' ?>">
                                <?= $queue_enabled ? 'Activé' : 'Désactivé' ?>
                            </dd>
                        </div>
                        <div class="rounded-xl bg-slate-50 p-4 dark:bg-slate-950/60">
                            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">Processus</dt>
                            <dd class="mt-2 text-sm font-semibold text-slate-900 dark:text-white">
                                <?= $worker_running ? 'PID ' . (int) $worker_pid : 'Aucun worker' ?>
                            </dd>
                        </div>
                    </dl>

                    <div class="flex flex-wrap gap-3">
                        <?php if ($worker_running): ?>
                            <form method="post" action="/dashboard/settings/queue/stop">
                                <input type="hidden" name="token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                <button class="<?= $button ?> bg-red-700 text-white hover:bg-red-600 focus-visible:ring-red-500/40"
                                    type="submit">
                                    <i class="fa-solid fa-stop" aria-hidden="true"></i> Arrêter le worker
                                </button>
                            </form>
                        <?php elseif ($queue_enabled): ?>
                            <form method="post" action="/dashboard/settings/queue/start">
                                <input type="hidden" name="token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                <button class="<?= $button ?> bg-teal-700 text-white hover:bg-teal-600 focus-visible:ring-teal-500/40"
                                    type="submit">
                                    <i class="fa-solid fa-play" aria-hidden="true"></i> Démarrer le worker
                                </button>
                            </form>
                        <?php endif; ?>

                        <form method="post" action="/dashboard/settings/queue">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="enabled" value="<?= $queue_enabled ? '0' : '1' ?>">
                            <button class="<?= $button ?> border border-slate-300 bg-white text-slate-800 hover:bg-slate-50 focus-visible:ring-teal-500/40 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                                type="submit" <?= $queue_enabled && $worker_running ? 'disabled title="Arrêtez le worker avant de désactiver le service."' : '' ?>>
                                <?= $queue_enabled ? 'Désactiver le service' : 'Activer le service' ?>
                            </button>
                        </form>
                    </div>

                    <?php if ($queue_enabled && !$worker_running): ?>
                        <p class="border-l-2 border-amber-500 pl-3 text-sm leading-6 text-slate-600 dark:text-slate-400">
                            Le service est activé, mais aucun worker ne consomme la file. Les emails continueront d’être
                            envoyés immédiatement jusqu’au démarrage du worker.
                        </p>
                    <?php endif; ?>
                </div>
            </section>

            <aside class="<?= $card ?> p-6">
                <p class="font-mono text-xs uppercase tracking-[0.18em] text-teal-700 dark:text-teal-300">Console</p>
                <h2 class="mt-1 text-lg font-semibold text-slate-950 dark:text-white">Commandes de service</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-400">
                    Les mêmes actions sont disponibles depuis la racine du projet.
                </p>
                <div class="mt-5 space-y-2 font-mono text-xs">
                    <?php foreach (['queue:start', 'queue:status', 'queue:stop'] as $command): ?>
                        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-slate-800 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-200">
                            <span class="mr-2 text-teal-600 dark:text-teal-400">$</span>php bin/console <?= $command ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="mt-4 text-xs leading-5 text-slate-500 dark:text-slate-400">
                    Le worker demande PHP CLI avec les extensions <code>pcntl</code> et <code>posix</code>. Son journal
                    est disponible dans la page <a class="font-semibold text-teal-700 underline dark:text-teal-300"
                        href="/dashboard/settings/logs">Gestion des logs</a> sous <code>queue-worker.log</code>.
                </p>
            </aside>
        </div>

        <section class="<?= $card ?> p-6">
            <h2 class="text-base font-semibold text-slate-950 dark:text-white">Pré-requis</h2>
            <ul class="mt-3 grid gap-2 text-sm leading-6 text-slate-600 dark:text-slate-400 sm:grid-cols-2">
                <li class="flex gap-2"><span class="text-teal-600 dark:text-teal-400">01</span> Base de données activée et configurée.</li>
                <li class="flex gap-2"><span class="text-teal-600 dark:text-teal-400">02</span> Schéma Queue appliqué via les migrations du projet.</li>
                <li class="flex gap-2"><span class="text-teal-600 dark:text-teal-400">03</span> Service activé avant le démarrage du worker.</li>
                <li class="flex gap-2"><span class="text-teal-600 dark:text-teal-400">04</span> Le worker utilise la queue configurée dans <code>QUEUE_DEFAULT_QUEUE</code>.</li>
            </ul>
        </section>
    </div>
</x-container>
