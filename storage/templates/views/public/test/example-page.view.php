@extends('public.layouts.ui-base')
<?php
$fruitOptions = ['member' => 'Membre', 'moderator' => 'Modérateur', 'admin' => 'Admin'];
$steps = [['label' => 'Compte', 'description' => 'Identifiants'], ['label' => 'Profil'], ['label' => 'Validation']];
$menu = [['label' => 'Modifier', 'click' => "Toaster.info('Modifier')"], ['divider' => true], ['label' => 'Supprimer', 'click' => "Toaster.danger('Supprimé')", 'danger' => true]];
$cols = [['key' => 'id', 'label' => 'ID', 'width' => '5rem'], ['key' => 'name', 'label' => 'Nom']];
?>
@section('content')
@title('Catalogue - ' . ucfirst(app()->config('app.name')))
<h1 class="mb-6 text-2xl font-semibold">Catalogue des composants</h1>

<div class="space-y-6" x-data="{ step: 0, demoOpen: false, saving: false, drawerOpen: false }">

    <x-card title="Actions">
        <div class="flex flex-wrap items-center gap-3">
            <x-button variant="primary" label="Principal" />
            <x-button variant="secondary" label="Secondaire" />
            <x-button variant="outline" label="Outline" />
            <x-button variant="ghost" label="Ghost" />
            <x-button variant="danger" label="Destructif" />
            <x-button variant="save" size="sm" loadingExpr="saving" :attributes="['@click' => 'saving = true; setTimeout(() => saving = false, 1500)']" />
            <x-button variant="primary" label="" :iconOnly="true" title="Ajouter" :icon="['name' => 'add']" />
            <x-link href="#" label="Lien simple" />
            <x-link href="https://example.com" label="Lien externe" :external="true" />
        </div>
        <x-button-group label="Vue" parent_class="mt-4">
            <x-button variant="outline" label="Jour" />
            <x-button variant="outline" label="Semaine" />
            <x-button variant="outline" label="Mois" />
        </x-button-group>
    </x-card>

    <x-card title="Formulaires">
        <form method="post" action="#" class="space-y-4">
            <x-input name="email" type="email" label="E-mail" placeholder="vous@exemple.com" :required="true" />
            <x-input name="code" type="text" :error="'Code invalide'" placeholder="Code" />
            <x-textarea name="message" label="Message" rows="3" maxlength="500" />
            <x-select name="role" :options="$fruitOptions" />
            <x-field-group legend="Notifications" help="Choisissez vos canaux.">
                <x-checkbox name="n_email" label="E-mail" :checked="true" />
                <x-checkbox name="n_sms" label="SMS" />
            </x-field-group>
            <x-field-group legend="Méthode" orientation="horizontal">
                <x-radio name="m" label="E-mail" value="email" />
                <x-radio name="m" label="SMS" value="sms" />
            </x-field-group>
            <x-switch name="active" label="Actif" color="success" :checked="true" />
        </form>
    </x-card>

    <x-card title="Affichage de données">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-stat-card label="Utilisateurs" value="1 284" delta="+12 %" trend="up" hint="vs mois dernier" />
            <x-stat-card label="Erreurs" value="23" delta="-4 %" trend="down" />
            <x-stat-card label="Chargement" :loading="true" />
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-3">
            <x-avatar name="Amina Benali" status="online" :src="$profile_image" />
            <x-avatar name="Karim" size="lg" :src="$profile_image"  />
            <x-badge style="success" label="Actif" />
            <x-badge style="danger" :dot="true" label="Erreur" />
            <x-badge style="secondary" :removable="true" label="Tag" />
            <x-tooltip text="Information" id="tip-demo"><x-button variant="ghost" label="Survolez-moi" :attributes="['aria-describedby' => 'tip-demo']" /></x-tooltip>
            <x-dropdown label="Actions" :items="$menu" />
        </div>
        <x-progress label="Stockage" :value="64" :showValue="true" parent_class="mt-4" />
    </x-card>

    <x-card title="Feedback">
        <x-alert variant="info" title="Information" message="Ceci est une alerte partagée." />
        <div class="mt-4 flex flex-wrap gap-2">
            <x-button variant="success" label="Toast succès" :attributes="['@click' => 'Toaster.success(\'Enregistré\')']" />
            <x-button variant="danger" label="Toast erreur" :attributes="['@click' => 'Toaster.danger(\'Erreur réseau\')']" />
        </div>
        <div class="mt-4 flex items-center gap-4"><x-spinner /><x-skeleton :lines="3" parent_class="w-64" /></div>
        <x-empty-state title="Aucun résultat" description="Modifiez vos filtres." variant="no-results">
            <x-slot:actions><x-button variant="outline" label="Réinitialiser" /></x-slot:actions>
        </x-empty-state>
    </x-card>

    <x-card title="Navigation">
        <x-stepper :steps="$steps" currentExpr="step" />
        <div class="mt-3 flex gap-2">
            <x-button variant="back" :attributes="['@click' => 'step = Math.max(0, step - 1)']" />
            <x-button variant="primary" label="Suivant" :attributes="['@click' => 'step = Math.min(2, step + 1)']" />
        </div>
        <x-tabs :attributes="['active' => 0, 'variant' => 'default']">
            <x-slot:components label="Aperçu">Contenu de l'onglet 1</x-slot:components>
            <x-slot:components label="Historique">Contenu de l'onglet 2</x-slot:components>
        </x-tabs>
    </x-card>

    <x-card title="Superpositions">
        <div class="flex gap-2">
            <x-button variant="primary" label="Ouvrir la modale" :attributes="['@click' => 'demoOpen = true']" />
            <x-button variant="outline" label="Ouvrir le panneau" :attributes="['@click' => '$dispatch(\'open-demo-drawer\')']" />
        </div>
        <x-modal id="demo-modal" open="demoOpen" title="Confirmer la suppression" :closable="true" size="sm">
            <p class="text-sm">Cette action est une simulation.</p>
            <x-slot:footer>
                <x-button variant="cancel" :attributes="['@click' => 'demoOpen = false']" />
                <x-button variant="delete" :attributes="['@click' => 'demoOpen = false; Toaster.success(\'Supprimé\')']" />
            </x-slot:footer>
        </x-modal>
        <x-drawer id="demo-drawer" open="drawerOpen" title="Panneau latéral">
            <p class="text-sm">Contenu du panneau.</p>
        </x-drawer>
    </x-card>

</div>
@endsection