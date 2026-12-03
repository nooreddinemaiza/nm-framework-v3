<section data-sales-cart hidden>
        <button
            type="button"
            data-cart-close
            tabindex="-1"
            aria-label="Fermer le panier"
            class="fixed inset-0 z-[70] cursor-default bg-[#0c1c1a]/60"
        ></button>
        <aside
            id="sales-cart-panel"
            role="dialog"
            aria-modal="true"
            aria-labelledby="sales-cart-title"
            tabindex="-1"
            class="fixed inset-y-0 right-0 z-[71] flex w-full max-w-md flex-col border-l-[14px] border-[#10302c] bg-[#cfe8dc] font-[Anybody,ui-sans-serif,system-ui,sans-serif] text-[#10302c] shadow-[0_8px_0_#10302c] outline-none dark:border-[#3a5f59] dark:bg-[#0c1c1a] dark:text-[#cfe8dc] dark:shadow-[0_8px_0_#3a5f59]"
        >
            <header class="flex items-center justify-between gap-3 border-b-2 border-dashed border-[#10302c]/40 px-4 py-4 dark:border-[#cfe8dc]/40 sm:gap-4 sm:px-5">
                <div>
                    <h2 id="sales-cart-title" class="text-3xl font-extrabold leading-none [font-stretch:75%]">Votre panier</h2>
                    <p class="mt-1 text-sm font-bold"><span data-cart-count-label>0 article</span></p>
                </div>
                <button type="button" data-cart-close class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md bg-white text-[#10302c] shadow-[0_3px_0_#10302c] transition hover:-translate-y-0.5 focus:outline-none focus-visible:ring-4 focus-visible:ring-[#ff7a1a]/40 dark:bg-[#cfe8dc] dark:text-[#0c1c1a] dark:shadow-[0_3px_0_#3a5f59]" aria-label="Fermer le panier">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" d="m6 6 12 12M18 6 6 18" />
                    </svg>
                </button>
            </header>
            <p data-cart-status role="status" aria-live="polite" class="sr-only"></p>
            <p data-cart-pricing-error hidden role="alert" class="mx-4 mt-4 rounded-md border-2 border-[#10302c] bg-white px-3 py-2 text-sm font-bold leading-5 text-[#10302c] dark:border-[#cfe8dc] dark:bg-[#cfe8dc] dark:text-[#0c1c1a] sm:mx-5"></p>
            <div class="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-5">
                <p data-cart-empty class="rounded-md border-2 border-dashed border-current px-5 py-8 text-center text-sm font-bold">
                    Votre panier est vide.
                </p>
                <ul data-cart-items class="space-y-3" aria-label="Articles du panier"></ul>
            </div>
            <footer class="space-y-4 border-t-2 border-dashed border-[#10302c]/40 px-4 py-4 dark:border-[#cfe8dc]/40 sm:px-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span data-cart-total-label class="text-sm font-extrabold">Sous-total</span>
                    <output data-cart-total class="max-w-full break-words rounded-md bg-[#ff7a1a] px-3 py-1.5 text-right text-lg font-extrabold tabular-nums leading-none text-[#10302c] shadow-[0_3px_0_#10302c] dark:shadow-[0_3px_0_#3a5f59] sm:text-xl">—</output>
                </div>
                <p data-cart-saving hidden class="text-right text-sm font-extrabold"></p>
                <a data-cart-checkout href="/checkout" hidden class="inline-flex min-h-11 w-full items-center justify-center rounded-md bg-[#ff7a1a] px-4 text-sm font-extrabold text-[#10302c] shadow-[0_4px_0_#10302c] transition hover:-translate-y-0.5 focus:outline-none focus-visible:ring-4 focus-visible:ring-[#ff7a1a]/40 dark:shadow-[0_4px_0_#3a5f59]">
                    Passer commande
                </a>
                <button type="button" data-cart-clear class="min-h-11 w-full rounded-md bg-white px-4 text-sm font-extrabold text-[#10302c] shadow-[0_4px_0_#10302c] transition hover:-translate-y-0.5 focus:outline-none focus-visible:ring-4 focus-visible:ring-[#ff7a1a]/40 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0 dark:bg-[#cfe8dc] dark:text-[#0c1c1a] dark:shadow-[0_4px_0_#3a5f59]" disabled>
                    Vider le panier
                </button>
            </footer>
        </aside>
    </section>