<?php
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
        <h1 class="break-words rounded-xl bg-[#ff7a1a] px-5 py-3 text-2xl font-extrabold leading-none text-[#10302c] shadow-[0_6px_0_#10302c] [font-stretch:80%] [overflow-wrap:anywhere] dark:shadow-[0_6px_0_#3a5f59] sm:px-6 sm:py-4 sm:text-3xl lg:px-8 lg:py-5 lg:text-4xl">Activer la double authentification</h1>
      </div>
      <p class="mt-6 max-w-xl text-sm leading-6 sm:text-base sm:leading-7 lg:mt-8">
        Utilisez votre application d'authentification (Google Authenticator, Authy...) pour scanner le code QR ou bien
        saisissez la clé manuellement.
      </p>
    </header>

    <section class="min-w-0 break-words lg:w-full lg:max-w-lg lg:justify-self-end <?= $panel ?>">
      <x-error title="Erreurs à vérifier" type="form" name="two_factor_method" :errors="$errors['credentials'] ?? []" />
      <p class="mb-2 text-xs font-bold opacity-75">Clé manuelle</p>
      <div class="mb-4 break-all rounded-md border-2 border-dashed border-[#10302c] bg-[#e4f3eb] px-4 py-3 text-center font-mono text-sm font-bold dark:border-[#3a5f59] dark:bg-[#0c1c1a]">
        {{ $secret }}
      </div>
      <p class="mb-2 text-xs font-bold opacity-75">Code QR</p>
      <?php /* Fond clair conservé en mode sombre : un QR doit rester lisible par l'appareil photo. */ ?>
      <div class="mb-4 flex justify-center break-all rounded-md border-2 border-[#10302c] bg-white p-3 dark:border-[#3a5f59]"
        data-totp-uri="{{ $uri }}">
        <img class="h-auto max-h-56 w-auto max-w-full" src="{{ $qrcode_data_uri }}" alt="Code QR de configuration de la double authentification">
      </div>
      <form method="POST" action="{{ $action }}" class="min-w-0 space-y-5 [&_input]:w-full [&_input]:min-w-0 [&_input]:max-w-full">
        <x-input name="code" :error="$errors['code'] ?? ''" label="Code de vérification" maxlength="6"
          :attributes="['inputmode'=>'numeric']" :required="true" />

        <x-button :icon="['name' => 'shield']" html="Activer" type="submit"
          class="activate inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md bg-[#ff7a1a] px-5 text-sm font-bold text-[#10302c] shadow-[0_4px_0_#10302c] transition hover:-translate-y-0.5 hover:bg-[#ff7a1a] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:bg-[#ff7a1a] dark:text-[#10302c] dark:shadow-[0_4px_0_#3a5f59] dark:hover:bg-[#ff7a1a] dark:focus-visible:ring-offset-[#143632] disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0" />
      </form>
    </section>
  </div>
</main>