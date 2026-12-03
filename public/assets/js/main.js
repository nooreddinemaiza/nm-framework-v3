function toggleTheme() {
    var isDark = document.documentElement.classList.toggle('dark');
    localStorage.setItem('core-theme', isDark ? 'dark' : 'light');
}

function sessionExpired(lienReconnexion = '/connexion') { document.body.innerHTML = ''; document.body.className = 'min-h-screen flex items-center justify-center bg-gray-50 dark:bg-gray-900 transition-colors'; const container = document.createElement('div'); container.setAttribute('x-data', '{ show: false }'); container.setAttribute('x-init', 'setTimeout(() => show = true, 50)'); container.setAttribute('x-show', 'show'); container.setAttribute('x-transition:enter', 'transition ease-out duration-300'); container.setAttribute('x-transition:enter-start', 'opacity-0 scale-95'); container.setAttribute('x-transition:enter-end', 'opacity-100 scale-100'); container.className = 'max-w-sm w-full mx-4 p-8 bg-white dark:bg-gray-800  shadow-lg border border-gray-200 dark:border-gray-700 text-center'; container.innerHTML = `<div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-red-100 dark:bg-red-900/30"><svg class="h-7 w-7 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" /></svg></div><h1 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-2">Session expirée</h1><p class="text-sm text-gray-600 dark:text-gray-400 mb-6">Votre session a expiré. Veuillez vous reconnecter pour continuer.</p><a href="${lienReconnexion}"class="inline-flex w-full items-center justify-center rounded-lg bg-indigo-600 dark:bg-indigo-500 px-4 py-2.5 text-sm font-medium text-white hover:bg-indigo-700 dark:hover:bg-indigo-400 transition-colors">Se reconnecter</a>`; document.body.appendChild(container); }
function getCsrfToken() { const metaTag = document.querySelector('meta[name="csrf_token"]'); return metaTag ? metaTag.getAttribute('content') : ''; }
document.addEventListener('submit', function (event) { const form = event.target; const token = document.querySelector('meta[name="csrf_token"]')?.getAttribute('content'); if (!token) { event.preventDefault(); throw new Error('CSRF token introuvable.'); } const input = document.createElement('input'); input.type = 'hidden'; input.name = 'csrf_token'; input.value = token; form.appendChild(input); });

(function registerDashboardStores() {
    let registered = false;
    const register = function () {
        if (registered || !window.Alpine) return;
        registered = true;

        window.Alpine.store('inventory', {
            searches: {stock: '', products: ''},
            balances: [],
            productStocks: [],
            revision: 0,
            lastMutation: null,
            initialize(data = {}) {
                this.balances = data.balances || [];
                this.productStocks = data.productStocks || [];
            },
            matches(type, element) {
                const query = (this.searches[type] || '').trim().toLocaleLowerCase();
                return query === '' || element.textContent.toLocaleLowerCase().includes(query);
            },
            async mutate(url, payload) {
                const result = await window.api.post(url, payload, {toast: false});
                if (!result.success) throw new Error(result.message || 'Impossible d’enregistrer cette opération.');
                this.lastMutation = {url, data: result.data || {}, message: result.message || 'Opération enregistrée.'};
                this.revision++;
                this.applyMutation(url, payload, this.lastMutation.data);
                document.dispatchEvent(new CustomEvent('inventory:mutation', {detail: this.lastMutation}));
                return result;
            },
            async submit(url, payload, options = {}) {
                if (options.confirm) {
                    const confirmed = await window.Form.open({
                        variant: 'delete',
                        title: options.confirmTitle || 'Confirmer l’action',
                        message: options.confirm,
                        confirmText: options.confirmText || 'Confirmer',
                        cancelText: 'Annuler'
                    });
                    if (confirmed !== true) return false;
                }

                const result = await this.mutate(url, payload);
                try {
                    const refreshed = await window.api.get('/dashboard/inventory/data', {toast: false});
                    const data = refreshed.data;
                    if (!refreshed.success || !Array.isArray(data?.balances) || !Array.isArray(data?.productStocks)) {
                        throw new Error(refreshed.message || 'Impossible de recharger les soldes de stock.');
                    }
                    this.balances = data.balances;
                    this.productStocks = data.productStocks;
                } catch (error) {
                    window.Toaster.warning(`Opération enregistrée, mais l’affichage du stock n’a pas pu être actualisé : ${error.message}`);
                }

                const identifiers = result.data
                    ? Object.entries(result.data)
                        .filter(([key]) => key.endsWith('_id'))
                        .map(([key, value]) => `${key.replaceAll('_', ' ')} : ${value}`)
                        .join(' · ')
                    : '';
                window.Toaster.success([result.message || 'Opération enregistrée.', identifiers].filter(Boolean).join(' — '));
                return result;
            },
            applyMutation(url, payload, data) {
                if (url.endsWith('/movement')) {
                    const amount = Number(data.quantity);
                    if (Number.isFinite(amount) && amount !== 0) {
                        const itemId = String(payload.item_id);
                        const locationId = String(payload.location_id);
                        const lotId = String(payload.lot_id);
                        document.querySelectorAll('[data-product-row]').forEach((row) => {
                            if (row.dataset.itemId !== itemId) return;
                            this.adjustQuantity(row, '[data-physical-qty]', amount);
                            this.refreshAvailable(row);
                        });
                        document.querySelectorAll('[data-stock-row]').forEach((row) => {
                            if (row.dataset.itemId !== itemId || row.dataset.locationId !== locationId || row.dataset.lotId !== lotId) return;
                            this.adjustQuantity(row, '[data-physical-qty]', amount);
                            this.refreshAvailable(row);
                        });
                    }
                }
                const addOption = (select, value, label, attributes = {}) => {
                    if (!value || Array.from(select.options).some((option) => option.value === String(value))) return;
                    const option = new Option(label, String(value));
                    Object.entries(attributes).forEach(([key, attribute]) => { option.dataset[key] = String(attribute); });
                    select.add(option);
                };
                if (url.endsWith('/catalog/units')) {
                    const label = `${payload.code} — ${payload.name}`;
                    document.querySelectorAll('select[name="unit_id"]').forEach((select) => addOption(select, data.unit_id, label));
                } else if (url.endsWith('/catalog/items')) {
                    const variantSelect = document.querySelector('select[name="variant_id"]');
                    const unitSelect = document.querySelector('form[data-inventory-form] select[name="unit_id"]');
                    const label = variantSelect?.selectedOptions[0]?.textContent || `Article ${data.item_id}`;
                    const unitId = payload.unit_id || unitSelect?.value || '';
                    document.querySelectorAll('[data-item-select]').forEach((select) => addOption(select, data.item_id, label, {unit: unitId}));
                    if (variantSelect?.selectedOptions[0]) variantSelect.selectedOptions[0].remove();
                } else if (url.endsWith('/catalog/lots')) {
                    document.querySelectorAll('[data-lot-select]').forEach((select) => addOption(
                        select,
                        data.lot_id,
                        payload.lot_code,
                        {item: payload.item_id}
                    ));
                } else if (url.endsWith('/warehouses')) {
                    const label = `${payload.name} / ${payload.location_code} — ${payload.location_name}`;
                    document.querySelectorAll('select[name="location_id"]').forEach((select) => addOption(select, data.location_id, label));
                }
            },
            adjustQuantity(row, selector, amount) {
                const element = row.querySelector(selector);
                if (!element) return;
                const next = Number((Number(element.textContent.trim()) + amount).toFixed(6));
                element.textContent = String(next);
            },
            refreshAvailable(row) {
                const physical = Number(row.querySelector('[data-physical-qty]')?.textContent || 0);
                const reserved = Number(row.querySelector('[data-reserved-qty]')?.textContent || 0);
                const available = row.querySelector('[data-available-qty]');
                if (available) {
                    const quantity = Number((physical - reserved).toFixed(6));
                    available.textContent = String(quantity);
                    available.classList.toggle('text-red-600', quantity <= 0);
                    available.classList.toggle('dark:text-red-400', quantity <= 0);
                    available.classList.toggle('text-emerald-700', quantity > 0);
                    available.classList.toggle('dark:text-emerald-400', quantity > 0);
                }
            },
            showEmpty(type) {
                const selectors = {stock: '[data-stock-row]', products: '[data-product-row]'};
                const selector = selectors[type];
                const query = (this.searches[type] || '').trim();
                if (!selector || query === '') return false;
                return !Array.from(document.querySelectorAll(selector)).some((row) => this.matches(type, row));
            }
        });
    };

    document.addEventListener('alpine:init', register, {once: true});
    register();
})();
