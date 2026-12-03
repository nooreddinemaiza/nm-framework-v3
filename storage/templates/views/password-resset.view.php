@layout('app')
@meta('csrf_token', $csrf_token)
@title(($pageTitle ?? 'Réinitialisation du mot de passe') .' - '. ucfirst(app()->config('app.name')))
@inlineScript("document.addEventListener('submit', function (event) { const form = event.target; const token =
document.querySelector('meta[name=\'csrf_token\']')?.getAttribute('content'); if (!token) { event.preventDefault();
throw new Error('CSRF token introuvable.'); } const input = document.createElement('input'); input.type = 'hidden';
input.name = 'csrf_token'; input.value = token; form.appendChild(input); });")
<?php

/**
 * Attend (optionnels) :
 *   array  $errors    Messages d'erreur d'authentification (email, password, credentials).
 *   string $oldEmail  Email resoumis après échec.
 *   string $action    URL de soumission du formulaire.
 */
$secret = str_ends_with($action ?? '', '/secret');
$canSetPassword = $canSetPassword ?? false;
$messages = [
  'email' => '',
  'password' => '',
];

if (!empty($errors)) {
  if (!empty($errors['email']))
    $messages['email'] = $errors['email'];
  if (!empty($errors['secret']))
    $messages['secret'] = $errors['secret'];
}

$focus = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-[#143632]';
$panel = 'rounded-md bg-white p-6 shadow-[0_6px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_6px_0_#3a5f59] sm:p-8';
$link = 'inline-flex min-h-11 items-center rounded font-bold underline underline-offset-4 ' . $focus;
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anybody:wdth,wght@50..150,100..900&display=swap">
<style>
  .shelf { font-family: 'Anybody', ui-sans-serif, system-ui, sans-serif; }
  .shelf-sign { transform-origin: 50% 0; transform: rotate(-1.2deg); }
</style>

<main class="shelf min-h-dvh w-full max-w-full overflow-x-clip bg-[#cfe8dc] text-[#10302c] antialiased dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
  <?php /* Petit écran : une colonne. Grand écran : enseigne à gauche, formulaire à droite. */ ?>
  <div class="mx-auto grid min-h-[calc(100dvh-160px)] w-full min-w-0 max-w-md content-center gap-6 px-4 py-8 sm:px-6 sm:py-16 lg:max-w-6xl lg:grid-cols-2 lg:items-center lg:gap-16 lg:px-8 xl:gap-24">

    <header class="min-w-0">
      <div class="shelf-sign w-fit max-w-[calc(100%-0.5rem)]">
        <div class="flex justify-between px-8" aria-hidden="true">
          <span class="h-8 w-px bg-[#10302c] dark:bg-[#8fb8ad] sm:h-12"></span>
          <span class="h-8 w-px bg-[#10302c] dark:bg-[#8fb8ad] sm:h-12"></span>
        </div>
        <h1 class="break-words rounded-xl bg-[#ff7a1a] px-5 py-3 text-2xl font-extrabold leading-none text-[#10302c] shadow-[0_6px_0_#10302c] [font-stretch:80%] [overflow-wrap:anywhere] dark:shadow-[0_6px_0_#3a5f59] sm:px-6 sm:py-4 sm:text-3xl lg:px-8 lg:py-5 lg:text-4xl"><?= htmlspecialchars((string) ($title ?? 'Connexion'), ENT_QUOTES, 'UTF-8') ?></h1>
      </div>
      <p class="mt-6 max-w-xl text-sm leading-6 sm:text-base sm:leading-7 lg:mt-8"><?= htmlspecialchars((string) ($subtitle ?? 'Accédez à votre tableau de bord.'), ENT_QUOTES, 'UTF-8') ?></p>
    </header>

    <section class="min-w-0 break-words lg:w-full lg:max-w-lg lg:justify-self-end <?= $panel ?>">
      <x-alert :variant="$errors['alertVariant'] ?? 'danger'" :passed="empty($errors['credentials'])"
        :message="$errors['credentials'] ?? ''" :dismissible="true" />
      <form method="POST" action="{{ $action }}" x-data="{ submitting: false, password: false }"
        @submit="submitting = true" class="min-w-0 space-y-5 [&_input]:w-full [&_input]:min-w-0 [&_input]:max-w-full">
        @if(!$canSetPassword)
        @if(!$secret)
        <x-input name="email" type="email" label="Adresse e-mail" placeholder="nooreddinemiza@example.com"
          :required="true" :error="$errors['email'] ?? []" :value="$oldEmail ?? ''" />
        @else
        <x-input name="secret" id="secret" type="text" label="Code de réinitialisation" placeholder="**********"
          :required="true" :error="$errors['secret'] ?? []" />
        @endif
        @else
        <x-input name="password" id="password" type="password" label="Nouveau mot de passe" placeholder="**********"
          :required="true" :error="$errors['password'] ?? []" />
        <x-input name="password_confirmation" id="password_confirmation" type="password" label="Confirmer le mot de passe"
          placeholder="**********" :required="true" :error="$errors['password_confirmation'] ?? []" />
        @endif
        <x-button :label="$btnText ?? 'Envoyer'" type="submit"
          class="login inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md bg-[#ff7a1a] px-5 text-sm font-bold text-[#10302c] shadow-[0_4px_0_#10302c] transition hover:-translate-y-0.5 hover:bg-[#ff7a1a] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:bg-[#ff7a1a] dark:text-[#10302c] dark:shadow-[0_4px_0_#3a5f59] dark:hover:bg-[#ff7a1a] dark:focus-visible:ring-offset-[#143632] disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0" />
      </form>
      @if($secret || $canSetPassword)
      <p class="mt-4 text-center text-sm">
        <span>Ce n'est pas vous ? <a class="<?= $link ?>" href="/password/restart">Recommencer</a></span>
      </p>
      @endif

      <p class="mt-4 text-center text-xs">
        <span>Retourner à la page de <a class="<?= $link ?>" href="/connexion">connexion</a></span>
      </p>
    </section>
  </div>
</main>