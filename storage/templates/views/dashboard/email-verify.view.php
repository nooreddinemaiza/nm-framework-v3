@title(($title ?? "Vérification d'email").' - '. ucfirst(app()->config('app.name')))
<main class="mx-auto flex min-h-[calc(100vh-160px)] max-w-md flex-col justify-center px-6 py-16">
    <x-card :title="$title ?? 'Lien de vérification envoyé'" :subtitle="$subtitle ?? ''">
        <x-error title="Attention: " type="form" name="two_factor_method" :errors="$error ?? ''" />

        <x-alert :passed="isset($success) && !$success ? true : false" :variant="$alertVariant ?? 'success'"
            :title="$alertTitle ?? 'La vérification d\'e-mail'" :dismissible="false" :message="$message ?? ''" />
        <div class="card-actions">
            Vous pouvez fermer cette fenêtre
        </div>
    </x-card>
</main>