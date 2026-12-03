<x-container :reduiceable="true" size="xl" title="Filtres" class="my-1" :padded="false">
    <x-slot:actions>
        <!-- Actions groupées, visibles uniquement si une sélection existe -->
        <template x-if="$store.notsFormFilter.selectedIds.length > 0">
            <div class="flex items-center gap-2">
                <span class="text-xs text-slate-400 dark:text-slate-500"
                    x-text="$store.notsFormFilter.selectedIds.length + ' sélectionnée(s)'">
                </span>
                <x-button parent_class="mr-1" label="Marquer lu" class="primary" type="button"
                    :attributes="['@click'=>'$store.notsFormFilter.bulkMarkAsRead()']"
                    icon="<i class='fa-solid fa-check text-[11px]'></i>" />
                <x-button parent_class="mr-1" label="Supprimer" class="delete" type="button"
                    :attributes="['@click'=>'$store.notsFormFilter.bulkRemove()']"
                    icon="<i class='fa-solid fa-trash text-[11px]'></i>" />
            </div>
        </template>
        <!-- Barre d'actions : sélection + actions groupées + marquage global -->
        <x-button parent_class="mr-1" label="Sélectionner" class="archive" type="button"
            :attributes="['x-show'=>'!$store.notsFormFilter.selectedIds.length > 0','@click'=>'$store.notsFormFilter.selectAll()']"
            icon="<i class='fa-solid fa-check text-[11px]'></i>" />

        <x-button parent_class="mr-1" label="Désélectionner" class="archive" type="button"
            :attributes="['x-show'=>'$store.notsFormFilter.selectedIds.length > 0','@click'=>'$store.notsFormFilter.deselectAll()']"
            icon="<i class='fa-solid fa-x text-[11px]'></i>" />

        <!-- Marquage global de toutes les notifications comme lues -->
        <x-button parent_class="mr-1" label="Lire tous" class="confirm" type="button"
            :attributes="['x-show'=>'!$store.notsFormFilter.selectedIds.length > 0','@click'=>'$store.notsFormFilter.markAllAsRead()']"
            icon="<i class='fa-solid fa-check-double text-[11px]'></i>" />
        <x-button parent_class="mr-1" label="Actualiser" class="refresh" type="button"
            loadingExpr="$store.notsFormFilter.loading" click="$store.notsFormFilter.load();"
            icon="<i class='fa-solid fa-arrow-rotate-left text-[11px]'></i>" />
    </x-slot:actions>
    <x-slot:components>
        <x-form method="GET" id="notsFormFilter">
            <x-slot:components>
                <div class="p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <!-- Recherche -->
                    <x-input name="search" type="text" label="Recherche" placeholder="Rechercher…"
                        :attributes="['x-model'=>'$store.notsFormFilter.formData.search']"
                        :error="$errors['search'] ?? ''" />
                    <!-- Date début -->
                    <x-input name="date_from" :value="$oldData['date_from'] ?? ''" type="date" label="Du"
                        placeholder="YYYY-MM-DD" :error="$errors['date_from'] ?? ''"
                        :attributes="['x-model'=>'$store.notsFormFilter.formData.date_from']" />
                    <!-- Date fin -->
                    <x-input name="date_to" :value="$oldData['date_to'] ?? ''" type="date" label="Au"
                        placeholder="YYYY-MM-DD" :error="$errors['date_to'] ?? ''"
                        :attributes="['x-model'=>'$store.notsFormFilter.formData.date_to']" />
                    <!-- Tri + ordre -->
                    <div class="flex flex-col gap-1">
                        <label for="perPage" class="label">Trier par</label>

                        <div class="flex gap-1">
                            <x-select class="flex-1 px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg 
                           bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-100 
                           focus:outline-none focus:ring-2 focus:ring-indigo-400 focus:border-transparent
                           appearance-none transition duration-150 ease-in-out
                           cursor-pointer" name="sort_by" xModel="$store.notsFormFilter.formData.sort_by" :options="
                                [
                                    ['label'=>'Tous','value'=>'all'],
                                    ['label'=>'Date','value'=>'date'],
                                    ['label'=>'Lus','value'=>'readed'],
                                    ['label'=>'Non lus','value'=>'notreaded'],
                                ]" :error="$errors['sort_by'] ?? ''" />
                            <?php
                            $icon = ($oldData['sort_order'] ?? 'DESC') === 'ASC'
                                ? "<i class='fa-solid fa-arrow-up-wide-short text-sm'></i>"
                                : "<i class='fa-solid fa-arrow-down-wide-short text-sm'></i>";
                            ?>
                            <x-button id="sort_order_btn" :html="$icon" variant="approve" type="button"
                                :events="['x-html'=>'$store.notsFormFilter.orderIcon','@click'=>'$store.notsFormFilter.sortOrderIcon()']"
                                class="px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-600 hover:border-indigo-400 dark:hover:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-400 transition duration-150 ease-in-out flex items-center justify-center" />
                            <input name="sort_order" id="sort_order" value="<?= $oldData['sort_order'] ?? 'DESC' ?>"
                                type="hidden" />
                        </div>
                    </div>

                    <!-- Lignes par page-->
                    <div class="flex flex-col gap-1">
                        <label for="perPage" class="label">Lignes / page</label>
                        <x-select parent_class="flex col items-right my-3 px-3" name="perPage" id="perPage"
                            xModel="$store.notsFormFilter.formData.perPage" :options="[
                    ['label'=>'5 lignes/page','value'=>'5'],
                    ['label'=>'10 lignes/page','value'=>'10'],
                    ['label'=>'25 lignes/page','value'=>'25'],
                    ['label'=>'50 lignes/page','value'=>'50'],
                    ['label'=>'100 lignes/page','value'=>'100'],
                ]" />
                    </div>

                </div>
                <div class="flex justify-center gap-1">
                    <x-button html="<i class='fa-solid fa-filter mr-1'></i> Filtrer"
                        :events="['@click'=>'$store.notsFormFilter.applyFilters()']" class="primary" type="button"
                        subClass="mr-2" />
                    <x-button html="<i class='fa-solid fa-xmark mr-1'></i> Réinitialiser" type="reset" class="cancel"
                        :events="['@click'=>'$store.notsFormFilter.reset()']" />
                </div>
            </x-slot:components>
        </x-form>
    </x-slot:components>
</x-container>
<x-container :reduiceable="false" :scrollable="true" maxHeight="420px" size="xl" class="my-1">
    <x-slot:components>
        <!-- Liste -->
        <div class="flex flex-col gap-1.5 max-h-[calc(100vh-220px)] overflow-y-auto scrollbar-thin pr-1">

            <template x-if="$store.notsFormFilter.list.length === 0">
                <div class="px-4 py-16 text-center">
                    <i class="fa-solid fa-bell-slash text-3xl text-slate-300 dark:text-slate-600 mb-3"></i>
                    <p class="text-sm text-slate-400 dark:text-slate-500">Aucune notification pour l'instant</p>
                </div>
            </template>

            <template x-for="n in $store.notsFormFilter.list" :key="n.id">
                <div class="group relative flex gap-2.5 px-3 py-2.5 rounded-lg border border-slate-100 dark:border-slate-800
                        bg-white dark:bg-slate-900 hover:border-slate-200 dark:hover:border-slate-700
                        hover:shadow-sm dark:hover:shadow-black/20 transition-colors" :class="[!n.read && 'bg-indigo-50/40 dark:bg-indigo-500/[0.06] border-indigo-100 dark:border-indigo-900/50',
                         $store.notsFormFilter.isSelected(n.id) && 'ring-2 ring-indigo-300 dark:ring-indigo-700']">

                    <!-- Case à cocher de sélection -->
                    <div class="mt-1 shrink-0 flex items-start">
                        <input type="checkbox" class="cursor-pointer w-4 h-4 rounded border-slate-300 dark:border-slate-600 text-indigo-600
                               focus:ring-indigo-400 focus:ring-offset-0"
                            :checked="$store.notsFormFilter.isSelected(n.id)"
                            @change="$store.notsFormFilter.toggleSelect(n.id)" />
                    </div>

                    <!-- Pastille type -->
                    <div class="mt-0.5 shrink-0 w-8 h-8 rounded-full grid place-items-center" :class="{
                    'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400': n.type === 'success',
                    'bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400': n.type === 'alert',
                    'bg-indigo-50 text-indigo-600 dark:bg-indigo-500/10 dark:text-indigo-400': n.type === 'info',
                    'bg-red-50 text-red-600 dark:bg-red-500/10 dark:text-red-400': n.type === 'danger',
                    'bg-orange-50 text-orange-600 dark:bg-orange-500/10 dark:text-orange-400': n.type === 'warning',
                    'bg-slate-100 text-slate-600 dark:bg-slate-500/10 dark:text-slate-400': n.type === 'default',
                    'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400': n.type === 'pending',
                    'bg-violet-50 text-violet-600 dark:bg-violet-500/10 dark:text-violet-400': n.type === 'system'
                    }">
                        <svg x-show="n.type === 'success'" xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 6 9 17l-5-5" />
                        </svg>
                        <svg x-show="n.type === 'alert'" xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path
                                d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                        </svg>
                        <svg x-show="n.type === 'info'" xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10" />
                            <path d="M12 16v-4M12 8h.01" />
                        </svg>
                        <svg x-show="n.type === 'danger'" xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10" />
                            <path d="m15 9-6 6M9 9l6 6" />
                        </svg>
                        <svg x-show="n.type === 'warning'" xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path
                                d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                        </svg>
                        <svg x-show="n.type === 'default'" xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
                            <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
                        </svg>
                        <svg x-show="n.type === 'pending'" xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10" />
                            <path d="M12 6v6l4 2" />
                        </svg>
                        <svg x-show="n.type === 'system'" xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="3" />
                            <path
                                d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z" />
                        </svg>
                    </div>

                    <!-- Contenu -->
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-[13px] font-semibold text-slate-800 dark:text-slate-100 leading-snug truncate"
                                x-text="n.title"></p>
                            <span x-show="!n.read" class="mt-1 shrink-0 w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 leading-snug mt-0.5 line-clamp-1"
                            x-text="n.message"></p>

                        <div class="flex items-center gap-3 mt-1.5">
                            <span class="text-[11px] text-slate-400 dark:text-slate-500" x-text="n.time"></span>

                            <!-- Lien vers la ressource liée -->
                            <a x-show="n.url" :href="n.url ?? '#'" class="inline-flex items-center gap-1 text-[11px] font-medium text-indigo-600 dark:text-indigo-400
                                hover:text-indigo-800 dark:hover:text-indigo-300 transition-colors">
                                <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                                Voir
                            </a>

                            <button x-show="n.read == false" @click="$store.notsFormFilter.markAsRead(n.id, n.read)"
                                class="cursor-pointer inline-flex items-center gap-1 text-[11px] font-medium text-emerald-600 dark:text-emerald-400
                                hover:text-emerald-800 dark:hover:text-emerald-300 transition-colors">
                                <i class="fa-solid fa-check text-[10px]"></i>
                                Marquer lu
                            </button>

                            <!-- Bouton suppression -->
                            <button @click="$store.notsFormFilter.remove(n.id)" class="cursor-pointer ml-auto inline-flex items-center justify-center w-6 h-6 rounded-full
                                text-slate-400 dark:text-slate-500 opacity-0 group-hover:opacity-100
                                hover:text-red-600 dark:hover:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40
                                transition-all">
                                <i class="fa-solid fa-trash text-[11px]"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </x-slot:components>
</x-container>

<x-container :reduiceable="false" class="my-1">
    <x-slot:components>
        <x-pagination type="store" store="notsFormFilter" store-page-key="metaData.current_page"
            store-last-page-key="metaData.last_page" store-total-key="metaData.total"
            store-per-page-key="metaData.per_page" max-visible="999" :show-first-last="false" show-summary color="blue"
            variant="chip" show-labels />
    </x-slot:components>
</x-container>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.store('notsFormFilter', {
            loading: false,
            list: {!! json_encode($data ?? [], \Core\Support\Data\Data:: JSON_JS_SAFE)!!},
        metaData: {!! json_encode($metaData ?? [], \Core\Support\Data\Data:: JSON_JS_SAFE)!!},
        orderIcon: "<i class='fa-solid fa-arrow-down-wide-short text-sm'></i>",
        selectedIds: [],
        formData: {
        search: '',
        date_from: '',
        date_to: '',
        sort_by: '',
        sort_order: 'DESC',
        perPage: '10',
        page: 1,
    },
        _abortController: null,
        _lastRequestAt: 0,
        _minInterval: 400,

        init() {
        // Synchronise l'icône de tri avec la valeur initiale du formulaire
        this.orderIcon = this.formData.sort_order === 'ASC'
            ? "<i class='fa-solid fa-arrow-up-wide-short text-sm'></i>"
            : "<i class='fa-solid fa-arrow-down-wide-short text-sm'></i>";
    },
        sortOrderIcon() {
        this.formData.sort_order = this.formData.sort_order === 'ASC' ? 'DESC' : 'ASC';
        this.orderIcon = this.formData.sort_order === 'ASC'
            ? "<i class='fa-solid fa-arrow-up-wide-short text-sm'></i>"
            : "<i class='fa-solid fa-arrow-down-wide-short text-sm'></i>";
    },

        validate() {
        if(this.formData.date_from && this.formData.date_to && this.formData.date_from > this.formData.date_to) {
        Toaster.warning("La date de début ne peut pas être supérieure à la date de fin.");
        return false;
    }
    if (this.formData.perPage && !['5', '10', '25', '50', '100'].includes(this.formData.perPage)) {
        Toaster.warning("Le nombre de lignes par page doit être l'une des valeurs suivantes : 10, 25, 50, 100.");
        return false;
    }
    if (this.formData.sort_by && !['date', 'readed', 'all', 'notreaded'].includes(this.formData.sort_by)) {
        Toaster.warning("Le critère de tri doit être l'une des valeurs suivantes : date, lus, non lus, tous.");
        return false;
    }
    if (this.formData.sort_order && !['ASC', 'DESC'].includes(this.formData.sort_order)) {
        Toaster.warning("L'ordre de tri doit être l'une des valeurs suivantes : ASC, DESC.");
        return false;
    }
    return true;
            },

    // ---- Sélection multiple ----
    isSelected(id) {
        return this.selectedIds.includes(id);
    },
    toggleSelect(id) {
        const idx = this.selectedIds.indexOf(id);
        if (idx > -1) {
            this.selectedIds.splice(idx, 1);
        } else {
            this.selectedIds.push(id);
        }
    },
    selectAll() {
        this.selectedIds = this.list.map(n => n.id);
    },
    deselectAll() {
        this.selectedIds = [];
    },

            async _request(url, options = {}) {
        if (this._abortController) {
            this._abortController.abort();
        }

        const now = Date.now();
        const elapsed = now - this._lastRequestAt;
        if (elapsed < this._minInterval) {
            await new Promise(resolve => setTimeout(resolve, this._minInterval - elapsed));
        }

        this._abortController = new AbortController();
        this._lastRequestAt = Date.now();
        this.loading = true;

        try {
            const response = await fetch(url, {
                ...options,
                signal: this._abortController.signal,
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'x-csrf-token': getCsrfToken(),
                    ...(options.headers || {}),
                },
            });

            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            const result = await response.json();

            if (!result.success) {
                if (result.errors) {
                    Toaster.warning(result.errors);
                }
                if (result.sessionExpired) {
                    sessionExpired();
                }
            }

            return result;
        } catch (error) {
            // Une requête annulée (AbortError) n'est pas une vraie erreur : on l'ignore silencieusement
            if (error.name !== 'AbortError') {
                Toaster.warning('Erreur de connexion. Veuillez réessayer.');
            }
            return null;
        } finally {
            this.loading = false;
        }
    },
            async markAsRead(id, alreadyAsRead) {
        if (alreadyAsRead) return;

        const result = await this._request('/dashboard/account/notifications/read', {
            method: 'POST',
            body: JSON.stringify({ csrf_token: getCsrfToken(), id }),
        });
        if (!result || !result.success) return;

        const n = this.list.find(n => n.id === id);
        if (n) {
            n.read = true;
            Alpine.store('notifications').notReaded--;
            Alpine.store('notifications').unreadCount--;
        }
    },async remove(id) {
        const ok = await Toaster.confirm('Supprimer cette notification définitivement ?', {
            type: 'danger',
            title: 'Confirmation requise',
            confirmText: 'Supprimer',
            cancelText: 'Annuler',
        });
        if (!ok) return;

        const result = await this._request('/dashboard/account/notifications/remove', {
            method: 'DELETE',
            body: JSON.stringify({ csrf_token: getCsrfToken(), id }),
        });
        if (!result || !result.success) return;

        Toaster.info("Suppression avec succès");

        const n = this.list.find(n => n.id === id);
        if (n) {
            const index = this.list.indexOf(n);
            if (index > -1) {
                this.list.splice(index, 1);
                this.metaData.total--;
            }
        }
        const selIdx = this.selectedIds.indexOf(id);
        if (selIdx > -1) {
            this.selectedIds.splice(selIdx, 1);
        }

        // Si la page se retrouve vide alors qu'il reste des résultats ailleurs, on recharge
        if (this.list.length === 0 && this.metaData.total > 0) {
            this.formData.page = Math.max(1, this.formData.page - 1);
            await this.load();
        }
    },

            // ---- Actions groupées sur la sélection ----
            async bulkMarkAsRead() {
        if (this.selectedIds.length === 0) return;

        const result = await this._request('/dashboard/account/notifications/readAll', {
            method: 'POST',
            body: JSON.stringify({ csrf_token: getCsrfToken(), ids: this.selectedIds }),
        });
        if (!result || !result.success) return;

        this.list.forEach(n => {
            if (this.selectedIds.includes(n.id)) {
                n.read = true;
                Alpine.store('notifications').notReaded--;
                Alpine.store('notifications').unreadCount--;
            }
        });
        this.selectedIds = [];
    },

            async bulkRemove() {
        if (this.selectedIds.length === 0) return;

        const ok = await Toaster.confirm(
            `Supprimer les ${this.selectedIds.length} notification(s) sélectionnée(s) définitivement ?`, {
            type: 'danger',
            title: 'Confirmation requise',
            confirmText: 'Supprimer',
            cancelText: 'Annuler',
        });
        if (!ok) return;

        const result = await this._request('/dashboard/account/notifications/remove', {
            method: 'DELETE',
            body: JSON.stringify({ csrf_token: getCsrfToken(), ids: this.selectedIds }),
        });
        if (!result || !result.success) return;

        Toaster.info("Suppression avec succès");
        this.list = this.list.filter(n => !this.selectedIds.includes(n.id));
        this.metaData.total = this.metaData.total - this.selectedIds.length;
        this.selectedIds = [];

        if (this.list.length === 0 && this.metaData.total > 0) {
            this.formData.page = Math.max(1, this.formData.page - 1);
            await this.load();
        }
    },

            async markAllAsRead() {
        const result = await this._request('/dashboard/account/notifications/readAll', {
            method: 'POST',
            body: JSON.stringify({ csrf_token: getCsrfToken() }),
        });
        if (!result || !result.success) return;

        Alpine.store('notifications').notReaded = 0;
        Alpine.store('notifications').unreadCount = 0;
        this.list.forEach(n => { n.read = true; });
    },

            // ---- Chargement des données (filtres + pagination courante) ----
            // Utilisé par le bouton "Actualiser" ainsi que par submit/applyFilters/goToPage
            async load() {
        if (!this.validate()) return;

        const params = new URLSearchParams(this.formData);
        const result = await this._request('/dashboard/account/notifications?' + params.toString(), {
            method: 'GET',
        });
        if (!result) return;

        if (result.success) {
            this.list = result.data;
            this.metaData = result.metaData;
            if (!this.metaData.total) {
                Toaster.warning("Aucune notification pour l'instant");
            }
            // On nettoie la sélection : ne garder que les ids encore présents dans la nouvelle liste
            const newIds = this.list.map(n => n.id);
            this.selectedIds = this.selectedIds.filter(id => newIds.includes(id));
        }
    },

            // Alias conservé pour compatibilité avec le code existant
            async submit() {
        await this.load();
    },

            // Appelé par le bouton "Filtrer" : revient toujours à la page 1
            async applyFilters() {
        this.formData.page = 1;
        await this.load();
    },

            // Navigation pagination (recharge depuis le serveur)
            async goToPage(page) {
        if (page >= 1 && page <= this.metaData.last_page && page !== this.metaData.current_page) {
            this.formData.page = page;
            await this.load();
        }
    },

    reset() {
        this.formData = {
            search: '',
            date_from: '',
            date_to: '',
            sort_by: '',
            sort_order: 'DESC',
            perPage: '10',
            page: 1,
        };
        this.orderIcon = "<i class='fa-solid fa-arrow-down-wide-short text-sm'></i>";
        this.selectedIds = [];
    },
        });
    });
</script>