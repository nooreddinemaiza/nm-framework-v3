(() => {
    'use strict';

    const root = document.getElementById('dashboard-root');
    if (!root || !window.Form || !window.api) return;

    const decodeOptions = (key) => {
        try {
            const value = JSON.parse(root.dataset[key] || '[]');
            return Array.isArray(value) ? value : [];
        } catch (error) {
            console.error(`[dashboard] Invalid ${key} options`, error);
            return [];
        }
    };

    const roles = decodeOptions('dashboardRoles');
    const categories = decodeOptions('dashboardCategories');
    const brands = decodeOptions('dashboardBrands');

    const submit = async (url, values, form) => {
        try {
            const result = await window.api.post(url, values, {toast: false});
            if (!result?.success) {
                if (result?.errors && typeof result.errors === 'object') {
                    form.setErrors(result.errors);
                } else {
                    form.setError(result?.message || result?.errors || 'La création a échoué.');
                }
                return;
            }

            form.close();
            window.Toaster?.success(result.message || 'Enregistrement effectué.');
            window.location.reload();
        } catch (error) {
            if (error?.errors && typeof error.errors === 'object') {
                form.setErrors(error.errors);
            } else {
                form.setError(error?.message || 'Une erreur est survenue pendant la création.');
            }
        }
    };

    const forms = {
        'new-user': () => window.Form.new({
            title: 'Créer un utilisateur',
            confirmText: 'Créer le compte',
            columns: 2,
            fields: [
                {name: 'name', label: 'Nom et prénom', type: 'text', required: true, minLength: 6, maxLength: 120},
                {name: 'email', label: 'Adresse e-mail', type: 'email', required: true, minLength: 10, maxLength: 120},
                {name: 'password', label: 'Mot de passe temporaire', type: 'password', required: true, minLength: 8},
                {name: 'type', label: 'Rôle', type: 'select', required: true, placeholder: 'Choisir un rôle', options: roles},
            ],
            onSubmit: (values, form) => submit('/dashboard/users/add', values, form),
        }),
        'new-product': () => window.Form.new({
            title: 'Créer un produit ou service',
            confirmText: 'Créer',
            columns: 2,
            fields: [
                {name: 'name', label: 'Nom', type: 'text', required: true, maxLength: 190, fullWidth: true},
                {
                    name: 'kind',
                    label: 'Type',
                    type: 'select',
                    required: true,
                    value: 'goods',
                    options: [
                        {value: 'goods', label: 'Produit physique'},
                        {value: 'service', label: 'Service'},
                    ],
                },
                {name: 'price', label: 'Prix', type: 'number', min: 0, step: 0.01, hint: 'Facultatif. La devise globale de l’application sera utilisée.'},
                {name: 'sku', label: 'Référence / SKU', type: 'text', maxLength: 100},
                {name: 'category_id', label: 'Catégorie', type: 'select', placeholder: 'Sans catégorie', options: categories},
                {name: 'brand_id', label: 'Marque', type: 'select', placeholder: 'Sans marque', options: brands},
                {name: 'description', label: 'Description', type: 'textarea', maxLength: 10000, fullWidth: true},
            ],
            onSubmit: (values, form) => submit('/dashboard/catalog/create', values, form),
        }),
        'new-group': () => window.Form.new({
            title: 'Créer un groupe',
            confirmText: 'Créer le groupe',
            fields: [
                {name: 'name', label: 'Nom du groupe', type: 'text', required: true, maxLength: 150},
                {name: 'description', label: 'Description', type: 'textarea', maxLength: 500},
                {name: 'is_private', label: 'Groupe privé', type: 'checkbox'},
                {name: 'is_leaveable', label: 'Les membres peuvent quitter le groupe', type: 'checkbox', value: true},
            ],
            onSubmit: (values, form) => submit('/dashboard/groups/add', values, form),
        }),
    };

    root.querySelectorAll('[data-dashboard-action]').forEach((button) => {
        button.addEventListener('click', () => {
            const openForm = forms[button.dataset.dashboardAction];
            if (!openForm) return;
            const menu = button.closest('details');
            if (menu) menu.open = false;
            openForm();
        });
    });
})();
