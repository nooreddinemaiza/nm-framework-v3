@cdn('scripts','/dashboard/assets/scripts/programmability.js')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeJson = static fn(mixed $value): string => htmlspecialchars(
    json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$buttonClass = 'inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700';
$dangerClass = 'inline-flex items-center rounded-lg border border-red-300 bg-white px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50 dark:border-red-500/40 dark:bg-slate-800 dark:text-red-300 dark:hover:bg-red-500/10';
$inputClass = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100';
?>
<section x-cloak x-data="programmabilityDashboard" x-init="initialize($el)"
    data-procedures="<?= $safeJson($procedures) ?>"
    data-events="<?= $safeJson($events) ?>"
    data-scheduler-status="<?= $escape($schedulerStatus) ?>"
    data-supported="<?= $supported ? 'true' : 'false' ?>"
    data-csrf="<?= $escape($csrf_token) ?>"
    data-base="<?= $escape($baseUrl) ?>"
    class="mx-auto max-w-7xl space-y-5 px-3 pb-8 sm:px-6">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900 dark:text-white">Procédures et événements</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                Consultez les états et gérez les objets SQL de la base active.
            </p>
        </div>
        <button type="button" class="<?= $buttonClass ?>" @click="refresh()" :disabled="loading || !supported">
            Actualiser
        </button>
    </header>

    <?php if (!$supported): ?>
        <div role="alert" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            Cette gestion est disponible uniquement avec MySQL ou MariaDB.
        </div>
    <?php endif ?>
    <p x-show="message" x-text="message" role="status"
        class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200"></p>
    <p x-show="error" x-text="error" role="alert"
        class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200"></p>
    <p x-show="loading" role="status" class="text-sm text-slate-500">Chargement…</p>

    <x-card title="Procédures stockées" subtitle="Une procédure est disponible tant qu'elle est définie dans la base.">
        <div class="mb-4 flex justify-end">
            <button type="button" class="<?= $buttonClass ?>" :disabled="busy || !supported"
                @click="beginProcedureCreate()">Ajouter une procédure</button>
        </div>
        <form x-show="procedureEditorOpen" @submit.prevent="saveProcedure()" class="mb-5 space-y-3 rounded-xl border border-indigo-200 bg-indigo-50/50 p-4 dark:border-indigo-500/30 dark:bg-indigo-500/5">
            <h2 class="font-semibold text-slate-900 dark:text-white"
                x-text="procedureForm.mode === 'create' ? 'Nouvelle procédure' : 'Modifier la procédure'"></h2>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                Nom
                <input x-model="procedureForm.name" :readonly="procedureForm.mode === 'edit'"
                    pattern="[A-Za-z_][A-Za-z0-9_]*" required class="<?= $inputClass ?>" autocomplete="off">
            </label>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                Paramètres (signature SQL, sans parenthèses)
                <input x-model="procedureForm.signature" placeholder="IN p_id INT, IN p_name VARCHAR(100)"
                    class="<?= $inputClass ?>" autocomplete="off">
            </label>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                Corps SQL
                <textarea x-model="procedureForm.body" required rows="7"
                    placeholder="BEGIN&#10;    SELECT ...;&#10;END"
                    class="<?= $inputClass ?> font-mono"></textarea>
            </label>
            <p x-show="procedureForm.mode === 'edit'" class="text-xs text-amber-700 dark:text-amber-300">
                La modification recrée la procédure. Si la nouvelle définition est invalide, l’ancienne est restaurée.
            </p>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="<?= $buttonClass ?>" :disabled="busy"
                    x-text="procedureForm.mode === 'create' ? 'Créer' : 'Enregistrer'"></button>
                <button type="button" class="<?= $buttonClass ?>" @click="closeEditors()">Annuler</button>
            </div>
        </form>
        <div class="space-y-4">
            <template x-if="procedures.length === 0">
                <p class="text-sm text-slate-500 dark:text-slate-400">Aucune procédure stockée.</p>
            </template>
            <template x-for="procedure in procedures" :key="procedure.name">
                <article class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="break-all font-semibold text-slate-900 dark:text-white" x-text="procedure.name"></h2>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                Accès : <span x-text="procedure.data_access || '—'"></span>
                                <span class="mx-1">·</span>
                                Sécurité : <span x-text="procedure.security_type || '—'"></span>
                            </p>
                            <p x-show="procedure.comment" x-text="procedure.comment"
                                class="mt-1 break-words text-sm text-slate-600 dark:text-slate-300"></p>
                        </div>
                        <x-badge label="Disponible" variant="success" :pill="true" />
                    </div>

                    <form x-show="procedure.can_execute" @submit.prevent="runProcedure($event, procedure)"
                        class="space-y-3 border-t border-slate-100 pt-3 dark:border-slate-800">
                        <div x-show="procedure.parameters.length" class="grid gap-3 sm:grid-cols-2">
                            <template x-for="parameter in procedure.parameters" :key="parameter.name">
                                <label class="block text-sm">
                                    <span class="mb-1 block font-medium text-slate-700 dark:text-slate-300">
                                        <span x-text="parameter.name"></span>
                                        <span class="text-xs font-normal text-slate-500" x-text="'(' + parameter.data_type + ')'"></span>
                                    </span>
                                    <input :name="parameter.name" :type="inputType(parameter.data_type)"
                                        class="<?= $inputClass ?>" autocomplete="off">
                                </label>
                            </template>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="<?= $buttonClass ?>" :disabled="busy || !procedure.can_edit"
                                @click="beginProcedureEdit(procedure)">Modifier</button>
                            <button type="submit" class="<?= $buttonClass ?>" :disabled="busy">
                                Exécuter
                            </button>
                            <button type="button" class="<?= $dangerClass ?>" :disabled="busy"
                                @click="dropProcedure(procedure.name)">
                                Supprimer
                            </button>
                        </div>
                    </form>
                    <div x-show="!procedure.can_execute" class="space-y-3 border-t border-slate-100 pt-3 dark:border-slate-800">
                        <p class="text-sm text-amber-700 dark:text-amber-300">
                            Les paramètres OUT/INOUT ne peuvent pas être exécutés depuis ce panneau.
                        </p>
                        <button type="button" class="<?= $buttonClass ?>" :disabled="busy || !procedure.can_edit"
                            @click="beginProcedureEdit(procedure)">Modifier</button>
                        <button type="button" class="<?= $dangerClass ?>" :disabled="busy"
                            @click="dropProcedure(procedure.name)">
                            Supprimer
                        </button>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Modifiée : <span x-text="procedure.updated_at || '—'"></span>
                    </p>
                </article>
            </template>
        </div>
    </x-card>

    <x-card title="Événements planifiés" subtitle="L'état reflète l'activation dans le planificateur MySQL.">
        <div class="mb-4 flex justify-end">
            <button type="button" class="<?= $buttonClass ?>" :disabled="busy || !supported"
                @click="beginEventCreate()">Ajouter un événement</button>
        </div>
        <form x-show="eventEditorOpen" @submit.prevent="saveEvent()" class="mb-5 space-y-3 rounded-xl border border-indigo-200 bg-indigo-50/50 p-4 dark:border-indigo-500/30 dark:bg-indigo-500/5">
            <h2 class="font-semibold text-slate-900 dark:text-white"
                x-text="eventForm.mode === 'create' ? 'Nouvel événement' : 'Modifier l’événement'"></h2>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                Nom
                <input x-model="eventForm.name" :readonly="eventForm.mode === 'edit'"
                    pattern="[A-Za-z_][A-Za-z0-9_]*" required class="<?= $inputClass ?>" autocomplete="off">
            </label>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                Planification SQL
                <input x-model="eventForm.schedule" required placeholder="EVERY 1 DAY ou AT CURRENT_TIMESTAMP + INTERVAL 1 DAY"
                    class="<?= $inputClass ?> font-mono" autocomplete="off">
            </label>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">
                Corps SQL
                <textarea x-model="eventForm.body" required rows="7"
                    placeholder="BEGIN&#10;    DELETE FROM ...;&#10;END"
                    class="<?= $inputClass ?> font-mono"></textarea>
            </label>
            <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input type="checkbox" x-model="eventForm.enabled" class="rounded border-slate-300 text-indigo-600">
                Événement activé
            </label>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="<?= $buttonClass ?>" :disabled="busy"
                    x-text="eventForm.mode === 'create' ? 'Créer' : 'Enregistrer'"></button>
                <button type="button" class="<?= $buttonClass ?>" @click="closeEditors()">Annuler</button>
            </div>
        </form>
        <div class="mb-4 flex flex-wrap items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
            <span>Planificateur global :</span>
            <span class="rounded-full px-2 py-0.5 text-xs font-medium"
                :class="schedulerStatus === 'ON'
                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300'
                    : 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'"
                x-text="schedulerStatusLabel()"></span>
        </div>
        <div class="space-y-4">
            <template x-if="events.length === 0">
                <p class="text-sm text-slate-500 dark:text-slate-400">Aucun événement planifié.</p>
            </template>
            <template x-for="event in events" :key="event.name">
                <article class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="break-all font-semibold text-slate-900 dark:text-white" x-text="event.name"></h2>
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium"
                                :class="event.status === 'ENABLED'
                                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300'
                                    : 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'"
                                x-text="eventStatusLabel(event.status)"></span>
                        </div>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                            <span x-text="schedule(event)"></span>
                            <span class="mx-1">·</span>
                            Type : <span x-text="event.type || '—'"></span>
                        </p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            Dernière exécution : <span x-text="event.last_executed || 'Jamais'"></span>
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="<?= $buttonClass ?>" :disabled="busy || !event.can_edit"
                            @click="beginEventEdit(event)">Modifier</button>
                        <button type="button" class="<?= $buttonClass ?>" :disabled="busy"
                            @click="setEvent(event, event.status !== 'ENABLED')"
                            x-text="event.status === 'ENABLED' ? 'Désactiver' : 'Activer'"></button>
                        <button type="button" class="<?= $dangerClass ?>" :disabled="busy"
                            @click="dropEvent(event.name)">Supprimer</button>
                    </div>
                </article>
            </template>
        </div>
    </x-card>

    <div x-show="resultText">
        <x-card title="Résultat de l'exécution">
            <pre x-text="resultText" class="max-h-96 overflow-auto whitespace-pre-wrap break-words text-xs text-slate-700 dark:text-slate-200"></pre>
        </x-card>
    </div>
</section>
