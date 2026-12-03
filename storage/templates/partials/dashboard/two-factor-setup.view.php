<x-container :reduiceable="false" size="xxl">
  <x-slot:components>
    <x-alert title="Activer la double authentification">
      Utilisez votre application d'authentification (Google Authenticator, Authy...) pour scannez le code QR ou bien
      saissez la clé manuellement.
    </x-alert>
    <x-form :action="$action" method="post">
      <x-slot:components>
        <x-error title="Erreurs à vérifier" type="form" name="two_factor_method"
          :errors="$errors['credentials'] ?? []" />
      </x-slot:components>
      <x-slot:components>
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
          <x-card title="Entrez la clé manuellement">
            Si vous ne parvenez pas à scanner le QR code, vous pouvez saisir manuellement la clé suivante dans votre
            application d’authentification :
            <b
              class="inline-flex items-center rounded-md bg-pink-100 px-2 py-1 font-mono text-sm font-medium text-pink-700 dark:bg-pink-400/10 dark:text-pink-300">
              {{ $secret }}
            </b>
          </x-card>
          <x-card title="Scannez le code QR">
            <div class="mx-auto flex justify-center" data-totp-uri="{{ $uri }}">
              <img src="{{ $qrcode_data_uri }}" alt="Code QR de configuration de la double authentification" class="w-48">
            </div>
          </x-card>
        </div>
      </x-slot:components>
      <x-slot:footer>
        <div class="mx-auto flex w-full max-w-lg flex-col items-center justify-center gap-4 md:flex-row">
          <x-input name="code" :error="$errors['code'] ?? ''" placeholder="Code de vérification" maxlength="6"
            :attributes="['inputmode' => 'numeric']" :required="true" />
          <x-button :icon="['name' => 'shield']" parent_class="" class="activate" html="Vérifier" type="submit" />
          <x-button :icon="['name' => 'cancel']" click="window.location='/dashboard/account/profile?a1=1&a2=1'"
            class="cancel" html="Annuler" type="button" />
        </div>
      </x-slot:footer>
    </x-form>
  </x-slot:components>
</x-container>