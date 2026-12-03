@cdn('scripts', '/dashboard/assets/scripts/seo-files-management.js')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$json = static fn(mixed $value): string => htmlspecialchars(
    json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$columns = [
    ['key' => 'name', 'label' => 'Fichier', 'sortable' => true],
    [
        'key' => 'extension',
        'label' => 'Format',
        'sortable' => true,
        'filterable' => true,
        'filter' => 'select',
        'options' => ['XML', 'TXT', 'WEBMANIFEST'],
    ],
    [
        'key' => 'status',
        'label' => 'Mode',
        'sortable' => true,
        'filterable' => true,
        'filter' => 'select',
        'options' => ['Automatique', 'Manuel', 'Non créé', 'APP_URL requise'],
    ],
    ['key' => 'size', 'label' => 'Taille (octets)', 'type' => 'number', 'sortable' => true],
    ['key' => 'modified', 'label' => 'Dernière modification', 'sortable' => true, 'searchable' => false],
    ['key' => 'url', 'label' => 'URL publique', 'searchable' => false, 'sortable' => false],
    ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'searchable' => false, 'sortable' => false],
];
$inputClass = 'block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100';
$labelClass = 'flex flex-col gap-1 text-sm font-medium text-slate-700 dark:text-slate-200';
$primaryClass = 'inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-indigo-500 dark:hover:bg-indigo-400';
$secondaryClass = 'inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700';
?>
<section x-cloak x-data x-init="$store.seoFiles.initialize($el)"
    data-files="<?= $json($files) ?>"
    data-available-files="<?= $json($available_files) ?>"
    data-csrf="<?= $escape($csrf_token) ?>"
    class="mx-auto max-w-7xl space-y-5 px-3 pb-8 sm:px-6">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-indigo-600 dark:text-indigo-400">Système · Administration</p>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900 dark:text-white">Gestion des fichiers SEO</h1>
            <p class="mt-2 max-w-3xl text-sm text-slate-600 dark:text-slate-400">
                Retrouvez, filtrez et gérez les fichiers publiés. Les modifications du sitemap et de robots.txt remplacent leur génération automatique jusqu’à restauration.
            </p>
        </div>
        <button type="button" class="<?= $primaryClass ?>" @click="$store.seoFiles.openCreate()"
            :disabled="$store.seoFiles.availableFiles.length === 0">Ajouter un fichier</button>
    </header>

    <?php if ($available_files === []): ?>
        <p class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
            Tous les fichiers SEO supplémentaires pris en charge ont déjà été créés.
        </p>
    <?php endif ?>
    <?php if (array_filter($files, static fn(array $file): bool => $file['status'] === 'APP_URL requise') !== []): ?>
        <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            Configurez une URL publique HTTP ou HTTPS dans les paramètres de l’application pour générer le sitemap.
        </p>
    <?php endif ?>

    <x-table id="seo-files-table" variant="plain" :columns="$columns" :rows="$files" searchable sortable
        :page-size="10" :page-sizes="[10, 25, 50]" empty-message="Aucun fichier SEO"
        no-results-message="Aucun fichier ne correspond aux filtres">
        <x-slot:cell-name>
            <div class="flex flex-col">
                <span class="font-semibold text-slate-900 dark:text-white" x-text="row.name"></span>
                <span class="text-xs text-slate-500 dark:text-slate-400"
                    x-text="row.generated ? 'Fichier généré par le service' : 'Fichier géré manuellement'"></span>
            </div>
        </x-slot:cell-name>
        <x-slot:cell-status>
            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium"
                :class="row.status === 'Automatique' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300' : (row.status === 'Manuel' ? 'bg-indigo-100 text-indigo-800 dark:bg-indigo-500/10 dark:text-indigo-300' : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200')"
                x-text="row.status"></span>
        </x-slot:cell-status>
        <x-slot:cell-modified>
            <span class="whitespace-nowrap text-slate-600 dark:text-slate-300" x-text="row.modified || '—'"></span>
        </x-slot:cell-modified>
        <x-slot:cell-url>
            <a class="text-indigo-600 underline decoration-indigo-300 underline-offset-2 dark:text-indigo-300"
                :href="row.url" target="_blank" rel="noopener" x-text="row.url"></a>
        </x-slot:cell-url>
        <x-slot:cell-actions>
            <div class="flex justify-end gap-2">
                <button type="button" class="<?= $secondaryClass ?> !px-3 !py-1.5"
                    x-show="row.generated || row.status !== 'Non créé'"
                    @click="$store.seoFiles.openEdit(row)">Modifier</button>
                <button type="button" class="<?= $secondaryClass ?> !px-3 !py-1.5"
                    x-show="row.generated && row.status === 'Manuel'"
                    @click="$store.seoFiles.confirmRestore(row)">Automatique</button>
                <button type="button" class="inline-flex items-center rounded-lg border border-red-200 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50 dark:border-red-500/30 dark:text-red-300 dark:hover:bg-red-500/10"
                    x-show="!row.generated && row.status === 'Manuel'"
                    @click="$store.seoFiles.confirmDelete(row)">Supprimer</button>
            </div>
        </x-slot:cell-actions>
    </x-table>

    <x-modal id="seo-file-editor" title="Gestion du contenu SEO"
        open="editorOpen" store="$store.seoFiles" size="xl" :closable="true">
        <div class="space-y-5">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="min-w-64 flex-1">
                    <label class="<?= $labelClass ?>" x-show="$store.seoFiles.form.mode === 'create'">
                        Type de fichier
                        <select :value="$store.seoFiles.form.filename"
                            @change="$store.seoFiles.selectCreateFile($event.target.value)" class="<?= $inputClass ?>">
                            <template x-for="filename in $store.seoFiles.availableFiles" :key="filename">
                                <option :value="filename" x-text="filename"></option>
                            </template>
                        </select>
                    </label>
                    <div x-show="$store.seoFiles.form.mode === 'edit'">
                        <h2 class="text-lg font-semibold text-slate-900 dark:text-white" x-text="$store.seoFiles.form.filename"></h2>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" x-text="$store.seoFiles.typeDescription()"></p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="<?= $primaryClass ?>" x-show="!$store.seoFiles.directMode"
                        :disabled="$store.seoFiles.loadingContent || $store.seoFiles.submitting"
                        @click="$store.seoFiles.openRowForm()">Ajouter une ligne</button>
                    <button type="button" class="<?= $secondaryClass ?>" x-show="!$store.seoFiles.directMode"
                        @click="$store.seoFiles.directMode = true">Édition directe</button>
                    <button type="button" class="<?= $secondaryClass ?>" x-show="$store.seoFiles.directMode"
                        @click="$store.seoFiles.useStructuredEditor()">Retour au tableau</button>
                </div>
            </div>

            <div x-show="$store.seoFiles.form.generated" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                Enregistrer une ligne ou le contenu direct active le mode manuel. Vous pourrez rétablir la génération automatique depuis le tableau.
            </div>
            <p x-show="$store.seoFiles.error" x-text="$store.seoFiles.error" role="alert"
                class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200"></p>
            <p x-show="$store.seoFiles.loadingContent" class="py-8 text-center text-sm text-slate-500">Chargement du fichier…</p>

            <div x-show="!$store.seoFiles.directMode && !$store.seoFiles.loadingContent"
                class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                <div class="flex items-center justify-between bg-slate-50 px-4 py-3 dark:bg-slate-800">
                    <div>
                        <h3 class="font-semibold text-slate-900 dark:text-white" x-text="$store.seoFiles.typeLabel()"></h3>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            <span x-text="$store.seoFiles.rows.length"></span> ligne(s)
                        </p>
                    </div>
                </div>
                <div class="max-h-[55vh] overflow-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-700">
                        <thead class="sticky top-0 bg-white text-xs uppercase text-slate-500 dark:bg-slate-900 dark:text-slate-400">
                            <tr>
                                <th class="px-4 py-3" x-text="$store.seoFiles.editorType === 'sitemap' || $store.seoFiles.editorType === 'sitemap-index' ? 'URL' : ($store.seoFiles.editorType === 'manifest' ? 'Propriété' : ($store.seoFiles.editorType === 'humans' || $store.seoFiles.editorType === 'text' ? 'Ligne' : ($store.seoFiles.editorType === 'ads' ? 'Domaine' : 'Directive')))"></th>
                                <th class="px-4 py-3" x-text="$store.seoFiles.editorType === 'sitemap' || $store.seoFiles.editorType === 'sitemap-index' ? 'Métadonnées' : ($store.seoFiles.editorType === 'manifest' ? 'Valeur JSON' : ($store.seoFiles.editorType === 'ads' ? 'Identifiant · Relation · Certification' : ($store.seoFiles.editorType === 'humans' || $store.seoFiles.editorType === 'text' ? 'Contenu' : 'Valeur')))"></th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white dark:divide-slate-700 dark:bg-slate-900">
                            <template x-for="(row, index) in $store.seoFiles.rows" :key="index">
                                <tr class="align-top hover:bg-slate-50 dark:hover:bg-slate-800/70">
                                    <td class="max-w-md break-all px-4 py-3 font-medium text-slate-900 dark:text-slate-100"
                                        x-text="$store.seoFiles.rowLabel(row) || '—'"></td>
                                    <td class="max-w-xl whitespace-pre-wrap break-all px-4 py-3 text-slate-600 dark:text-slate-300"
                                        x-text="$store.seoFiles.rowValue(row)"></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <details class="relative inline-block text-left">
                                            <summary class="cursor-pointer list-none rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700">
                                                Actions
                                            </summary>
                                            <div class="absolute right-0 z-10 mt-1 min-w-36 rounded-lg border border-slate-200 bg-white p-1 shadow-lg dark:border-slate-700 dark:bg-slate-800">
                                                <button type="button" class="block w-full rounded px-3 py-2 text-left text-sm hover:bg-slate-100 dark:hover:bg-slate-700"
                                                    @click="$store.seoFiles.openRowForm(index)">Modifier</button>
                                                <button type="button" class="block w-full rounded px-3 py-2 text-left text-sm text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-500/10"
                                                    @click="$store.seoFiles.deleteRow(index)">Supprimer</button>
                                            </div>
                                        </details>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="$store.seoFiles.rows.length === 0">
                                <td colspan="3" class="px-4 py-12 text-center">
                                    <p class="font-medium text-slate-700 dark:text-slate-200">Aucune ligne pour le moment</p>
                                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Ajoutez une ligne pour commencer à construire ce fichier.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <x-form method="POST" id="seo-file-form" :attributes="['@submit.prevent' => '$store.seoFiles.saveDirect()']"
                :padded="false">
                <x-slot:components>
                    <div x-show="$store.seoFiles.directMode" class="space-y-3">
                        <div>
                            <h3 class="font-semibold text-slate-900 dark:text-white">Édition directe du fichier</h3>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Le contenu brut reste modifiable à tout moment. Les lignes doivent respecter le format du fichier.</p>
                        </div>
                        <label class="<?= $labelClass ?>">
                            Contenu brut
                            <textarea x-model="$store.seoFiles.form.content" rows="18" maxlength="262144" spellcheck="false"
                                :disabled="$store.seoFiles.loadingContent || $store.seoFiles.submitting"
                                class="<?= $inputClass ?> font-mono leading-6"></textarea>
                        </label>
                    </div>
                </x-slot:components>
                <x-slot:footer>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="<?= $secondaryClass ?>" @click="$store.seoFiles.closeEditor()">Fermer</button>
                        <button type="submit" class="<?= $primaryClass ?>" x-show="$store.seoFiles.directMode"
                            :disabled="$store.seoFiles.submitting || $store.seoFiles.loadingContent">
                            <span x-text="$store.seoFiles.submitting ? 'Enregistrement…' : 'Enregistrer le contenu brut'"></span>
                        </button>
                    </div>
                </x-slot:footer>
            </x-form>
        </div>
    </x-modal>

    <x-modal id="seo-file-delete" title="Supprimer le fichier" open="deleteOpen" store="$store.seoFiles"
        size="md" :closable="true">
        <x-form method="POST" id="seo-file-delete-form" :attributes="['@submit.prevent' => '$store.seoFiles.delete()']"
            :padded="false">
            <x-slot:components>
                <div class="space-y-5">
                    <p class="text-sm text-slate-600 dark:text-slate-300">
                        Supprimer <strong x-text="$store.seoFiles.pendingFile?.name"></strong> du répertoire public ?
                        Cette action est définitive.
                    </p>
                    <p x-show="$store.seoFiles.error" x-text="$store.seoFiles.error" role="alert"
                        class="text-sm text-red-700 dark:text-red-300"></p>
                </div>
            </x-slot:components>
            <x-slot:footer>
                <div class="flex justify-end gap-2">
                    <button type="button" class="<?= $secondaryClass ?>" @click="$store.seoFiles.deleteOpen = false">Annuler</button>
                    <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-50"
                        :disabled="$store.seoFiles.submitting">Supprimer le fichier</button>
                </div>
            </x-slot:footer>
        </x-form>
    </x-modal>

    <x-modal id="seo-file-restore" title="Restaurer la génération automatique" open="restoreOpen"
        store="$store.seoFiles" size="md" :closable="true">
        <div class="space-y-5">
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Le contenu manuel de <strong x-text="$store.seoFiles.pendingFile?.name"></strong> sera remplacé par le contenu généré automatiquement.
            </p>
            <p x-show="$store.seoFiles.error" x-text="$store.seoFiles.error" role="alert"
                class="text-sm text-red-700 dark:text-red-300"></p>
            <div class="flex justify-end gap-2">
                <button type="button" class="<?= $secondaryClass ?>" @click="$store.seoFiles.restoreOpen = false">Annuler</button>
                <button type="button" class="<?= $primaryClass ?>" :disabled="$store.seoFiles.submitting"
                    @click="$store.seoFiles.restore()">Restaurer</button>
            </div>
        </div>
    </x-modal>
</section>
