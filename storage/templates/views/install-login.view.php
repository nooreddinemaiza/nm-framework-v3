<?php /* À placer à côté de la vue `install` (même moteur de templates). POST uniquement, jamais d'identifiants dans l'URL. */ ?>
@meta('csrf_token', $csrf_token)
@extends('layouts.app')
@section('content')
@title(($appName ?? 'NM Framework') . ' - Authentification')
<div class="min-h-screen bg-gray-50 dark:bg-gray-950 py-10 px-4">
    <main class="mx-auto max-w-md">
        <h1 class="mb-6 text-center text-2xl font-bold text-gray-900 dark:text-white">Authentification console</h1>
        @if(!empty($alerts))
        <x-alert :variant="$alerts['variant']" :message="$alerts['message']" />
        @endif
        <x-card title="Accès à l'installation" subtitle="Installation initiée depuis « php bin/console install:init ». Utilisez les identifiants console affichés une seule fois.">
            <x-form method="post" action="/install/login" class="space-y-5">
                <x-slot:components>
                    <x-input name="username" type="text" label="Login console" :required="true"
                        :error="$errors['username'] ?? []" :attributes="['autocomplete'=>'off']" />
                    <x-input name="password" type="password" label="Mot de passe console" :required="true"
                        :error="$errors['password'] ?? []" :attributes="['autocomplete'=>'off']" />
                    <x-button html="Se connecter" type="submit" class="save" parent_class="my-3" />
                </x-slot:components>
            </x-form>
        </x-card>
    </main>
</div>
@endsection
