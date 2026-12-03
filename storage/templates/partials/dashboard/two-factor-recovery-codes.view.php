@layout('app')
<x-container :reduiceable="false" size="xxl" test="test" :attributes="['x-data'=>'recoveryCodes()']">
    <x-slot:components>
        <x-card title="Double authentification activée">
            <x-slot:components>
                Enregistrez ces codes de récupération dans un endroit sûr. Chacun ne peut être utilisé qu'une seule fois
                si vous perdez l'accès à votre application d'authentification.
                <x-alert variant="warning"
                    message="Ces codes ne seront plus jamais affichés. Copiez-les ou téléchargez-les maintenant." />
                <div class="mt-4 grid grid-cols-2 gap-2">
                    <template x-for="(code,index) in codes" :key="index">
                        <button type="button" @click="copyOne(code,index)"
                            class="group relative rounded-lg bg-paper px-3 py-2.5 text-center font-mono text-sm text-ink outline-none transition hover:bg-teal/10 focus:ring-2 focus:ring-teal/20 dark:bg-ink dark:text-paper dark:hover:bg-teal/15"
                            :title="'Cliquer pour copier'">
                            <span x-show="copiedIndex !== index" x-text="code"></span>
                            <span x-show="copiedIndex === index" class="text-teal">Copié !</span>
                        </button>
                    </template>
                </div>
                <div class="mx-auto flex w-full max-w-lg flex-col items-center justify-center gap-4 md:flex-row">
                    <button type="button" @click="copyAll()"
                        class="mt-5 flex w-full items-center justify-center gap-2 rounded-lg border border-ink/15 px-4 py-2.5 text-sm font-medium text-ink transition hover:bg-ink/5 dark:border-paper/15 dark:text-paper dark:hover:bg-paper/5">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                        </svg>
                        <span x-show="!copiedAll">Copier tous les codes</span>
                        <span x-show="copiedAll" class="text-teal">Codes copiés !</span>
                    </button>
                    <a href="{{ $continueUrl ?? '/dashboard/account/profile' }}"
                        class="mt-3 block w-full rounded-lg bg-ink px-4 py-2.5 text-center text-sm font-medium text-paper hover:bg-ink/90 dark:bg-paper dark:text-ink">
                        Continuer
                    </a>
                </div>
            </x-slot:components>
        </x-card>
    </x-slot:components>
</x-container>
<script>
    function recoveryCodes() {return{codes:{!!$recoveryCodes!!}, copiedAll:false, copiedIndex:null, copyText(text) { if (navigator.clipboard && window.isSecureContext) { return navigator.clipboard.writeText(text); } return new Promise((resolve, reject) => { const textarea = document.createElement("textarea"); textarea.value = text; textarea.style.position = "fixed"; textarea.style.left = "-9999px"; textarea.style.top = "0"; document.body.appendChild(textarea); textarea.focus(); textarea.select(); try { document.execCommand("copy"); resolve(); } catch (err) { reject(err); } finally { document.body.removeChild(textarea); } }); }, copyAll() { this.copyText(this.codes.join("\n")).then(() => { this.copiedAll = true; setTimeout(() => this.copiedAll = false, 2000); }); }, copyOne(code, index) { this.copyText(code).then(() => { this.copiedIndex = index; setTimeout(() => this.copiedIndex = null, 1500); }); }}}
</script>