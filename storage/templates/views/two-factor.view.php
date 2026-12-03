@meta('csrf_token', $csrf_token)
@inlineScript("document.addEventListener('submit', function (event) { const form = event.target; const token =
document.querySelector('meta[name=\'csrf_token\']')?.getAttribute('content'); if (!token) { event.preventDefault();
throw new Error('CSRF token introuvable.'); } const input = document.createElement('input'); input.type = 'hidden';
input.name = 'csrf_token'; input.value = token; form.appendChild(input); });")
@title('Vérification en deux étapes - '. ucfirst(app()->config('app.name')))
<?php

/**
 * Attend :
 *   array  $errors   Messages d'erreur (code, credentials).
 *   string $action   URL de soumission du code.
 */
$messages = ['code' => ''];
if (!empty($errors)) {
  if (!empty($errors['code']))
    $messages['code'] = $errors['code'];
}
if (isset($method)):
  $subtitle = $method === 'totp'
    ? "Ouvrez votre application d'authentification et saisissez le code à 6 chiffres. Vous pouvez aussi utiliser un code de récupération."
    : "Un code à 6 chiffres vient de vous être envoyé par e-mail (valable 5 minutes).";
endif;

$focus = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-[#143632]';
$panel = 'rounded-md bg-white p-6 shadow-[0_6px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_6px_0_#3a5f59] sm:p-8';
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anybody:wdth,wght@50..150,100..900&display=swap">
<style>
  .shelf { font-family: 'Anybody', ui-sans-serif, system-ui, sans-serif; }
  .shelf-sign { transform-origin: 50% 0; transform: rotate(-1.2deg); }
</style>

<main class="shelf min-h-dvh w-full max-w-full overflow-x-clip bg-[#cfe8dc] text-[#10302c] antialiased dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
  <div class="mx-auto grid min-h-[calc(100dvh-160px)] w-full min-w-0 max-w-md content-center gap-6 px-4 py-8 sm:px-6 sm:py-16 lg:max-w-6xl lg:grid-cols-2 lg:items-center lg:gap-16 lg:px-8 xl:gap-24">

    <header class="min-w-0">
      <div class="shelf-sign w-fit max-w-[calc(100%-0.5rem)]">
        <div class="flex justify-between px-8" aria-hidden="true">
          <span class="h-8 w-px bg-[#10302c] dark:bg-[#8fb8ad] sm:h-12"></span>
          <span class="h-8 w-px bg-[#10302c] dark:bg-[#8fb8ad] sm:h-12"></span>
        </div>
        <h1 class="break-words rounded-xl bg-[#ff7a1a] px-5 py-3 text-2xl font-extrabold leading-none text-[#10302c] shadow-[0_6px_0_#10302c] [font-stretch:80%] [overflow-wrap:anywhere] dark:shadow-[0_6px_0_#3a5f59] sm:px-6 sm:py-4 sm:text-3xl lg:px-8 lg:py-5 lg:text-4xl">Vérification en deux étapes</h1>
      </div>
      <?php if (!empty($subtitle)): ?>
        <p class="mt-6 max-w-xl text-sm leading-6 sm:text-base sm:leading-7 lg:mt-8"><?= htmlspecialchars((string) $subtitle, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
    </header>

    <section class="min-w-0 break-words lg:w-full lg:max-w-lg lg:justify-self-end <?= $panel ?>">
      @if(!empty($errors['credentials']))
      <div class="mb-5">
        <x-alert :variant="$errors['alertVariant'] ?? 'danger'" :message="$errors['credentials']" />
      </div>
      @endif
      <form method="POST" action="{{ $action }}" x-data="{ loading: false }" @submit="loading = true" class="min-w-0 space-y-5 [&_input]:w-full [&_input]:min-w-0 [&_input]:max-w-full">
        <x-input name="code"
          icone='<path stroke-linecap="round" stroke-linejoin="round" d="M17.25 6.75L21 12l-3.75 5.25M6.75 6.75L3 12l3.75 5.25M14.25 3.75L9.75 20.25" />'
          type="text" label="Code de vérification"
          :placeholder="(isset($method) && $method === 'email') ? '123456' : '123456 ou AAAAA-AAAAA'"
          :maxlength="(isset($method) && $method === 'email') ? 6 : 11" :required="true"
          :error="$messages['code'] ?? []" />
        <x-button label="Valider le code" type="submit" loadingExpr="loading"
          loadingLabel="Vérification..."
          class="login inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md bg-[#ff7a1a] px-5 text-sm font-bold text-[#10302c] shadow-[0_4px_0_#10302c] transition hover:-translate-y-0.5 hover:bg-[#ff7a1a] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:bg-[#ff7a1a] dark:text-[#10302c] dark:shadow-[0_4px_0_#3a5f59] dark:hover:bg-[#ff7a1a] dark:focus-visible:ring-offset-[#143632] disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0" />
      </form>
      @if(isset($method) && $method === 'email')
      <form method="POST" action="/connexion/2fa/resend" class="mt-4 text-center">
        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-md bg-white px-5 text-sm font-bold text-[#10302c] shadow-[0_3px_0_#10302c] transition hover:-translate-y-0.5 dark:bg-[#cfe8dc] dark:text-[#0c1c1a] dark:shadow-[0_3px_0_#3a5f59] <?= $focus ?>">Renvoyer le code</button>
      </form>
      @endif
    </section>
  </div>
</main>