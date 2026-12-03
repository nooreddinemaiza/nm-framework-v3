/**
 * Store Alpine « services » : gestion du catalogue de services indépendants
 * via une interface API JavaScript, sans rechargement de page.
 * Dépend de settings-client.js.
 *
 *   GET  /dashboard/services/api                    { page, per_page, search, status }
 *   POST /dashboard/services/api/registry/sync       { csrf_token }
 *   POST /dashboard/services/api/action             { action, service, csrf_token }
 */
document.addEventListener('alpine:init', () => {
    const ENDPOINT = '/dashboard/services/api';
    const client = () => window.SettingsClient;

    Alpine.store('services', {
        // Main data
        services: [],
        pagination: {
            current_page: 1,
            per_page: 6,
            total: 0,
            total_pages: 0,
        },
        filters: {
            status: 'all', // all, installed, not_installed, enabled, disabled
        },
        search: '',
        installedOnly: false,
        configurationServices: [],
        loading: {
            list: false,
            sync: false,
            action: {}, // serviceId -> bool
            migrate: {}, // serviceId -> bool
        },

        // Registry state
        registryEnabled: false,
        registryLastSync: null,

        // --- Lifecycle -------------------------------------------------------
        hydrate(initial) {
            this.services = initial.services ?? [];
            this.pagination = {
                current_page: initial.pagination?.current_page ?? 1,
                per_page: initial.pagination?.per_page ?? 6,
                total: initial.pagination?.total ?? 0,
                total_pages: initial.pagination?.total_pages ?? 0,
            };
            this.search = initial.search ?? '';
            this.installedOnly = initial.installed_only ?? false;
            this.configurationServices = initial.configuration_services ?? [];
            this.filters.status = this.installedOnly ? 'installed' : 'all';
            this.registryEnabled = initial.registry_enabled ?? false;
            this.registryLastSync = initial.registry_last_sync ?? null;

            // Initialize loading states for each service
            this.services.forEach(s => {
                this.loading.action[s.id] = false;
                if (s.has_migrations || s.has_seeders) {
                    this.loading.migrate[s.id] = false;
                }
            });
        },

        // --- Data fetching ---------------------------------------------------
        async fetchServices() {
            if (this.loading.list) return;
            this.loading.list = true;

            try {
                const result = await client().request(ENDPOINT, {
                    method: 'GET',
                    params: {
                        page: this.pagination.current_page,
                        per_page: this.pagination.per_page,
                        search: this.search,
                        status: this.filters.status,
                        installed_only: this.installedOnly,
                    },
                });

                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }

                this.services = result.data?.services ?? [];
                this.pagination = result.data?.pagination ?? {
                    current_page: 1,
                    per_page: 6,
                    total: 0,
                    total_pages: 0,
                };

                // Re-initialize loading states
                this.services.forEach(s => {
                    this.loading.action[s.id] = false;
                    if (s.has_migrations || s.has_seeders) {
                        this.loading.migrate[s.id] = false;
                    }
                });
            } catch (e) {
                client().notify('error', "Erreur lors de la récupération des services : " + e.message);
            } finally {
                this.loading.list = false;
            }
        },

        openConfiguration(serviceId) {
            const dialog = Array.from(document.querySelectorAll('[data-service-configuration]'))
                .find(element => element.dataset.serviceConfiguration === serviceId);
            if (!dialog) {
                client().notify('error', `La configuration du service « ${serviceId} » est introuvable.`);
                return;
            }
            dialog.showModal();
        },

        async syncRegistry() {
            if (this.loading.sync) return;
            this.loading.sync = true;

            try {
                const result = await client().request(`${ENDPOINT}/registry/sync`, {
                    body: { csrf_token: client().csrf() },
                });

                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }

                this.registryLastSync = new Date().toISOString();
                client().notify('info', result.message ?? 'Catalogue synchronisé avec succès.');

                // Refresh services list
                await this.fetchServices();
            } finally {
                this.loading.sync = false;
            }
        },

        // --- Actions ---------------------------------------------------------
        async performAction(serviceId, action) {
            if (this.loading.action[serviceId]) return;
            this.loading.action[serviceId] = true;

            try {
                const result = await client().request(`${ENDPOINT}/action`, {
                    body: {
                        service: serviceId,
                        action: action,
                        csrf_token: client().csrf(),
                    },
                });

                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }

                client().notify('success', result.message ?? 'Action exécutée avec succès.');

                // Refresh the current list so services enter or leave an installed-only view.
                await this.fetchServices();
            } finally {
                this.loading.action[serviceId] = false;
            }
        },

        async migrateService(serviceId) {
            if (this.loading.migrate[serviceId]) return;
            this.loading.migrate[serviceId] = true;

            try {
                const result = await client().request(`${ENDPOINT}/${serviceId}/migrate`, {
                    body: {
                        service: serviceId,
                        csrf_token: client().csrf(),
                    },
                });

                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }

                client().notify('success', result.message ?? 'Migrations exécutées avec succès.');

                // Re-fetch services to update status
                await this.fetchServices();
            } catch (e) {
                client().notify('error', "Erreur lors des migrations : " + e.message);
            } finally {
                this.loading.migrate[serviceId] = false;
            }
        },

        async rollbackService(serviceId) {
            if (this.loading.migrate[serviceId]) return;
            this.loading.migrate[serviceId] = true;

            try {
                const result = await client().request(`${ENDPOINT}/${serviceId}/rollback`, {
                    body: {
                        service: serviceId,
                        csrf_token: client().csrf(),
                    },
                });

                if (!result.success) {
                    if (!result.aborted) client().fail(result, this);
                    return;
                }

                client().notify('success', result.message ?? 'Migrations annulées avec succès.');

                // Re-fetch services to update status
                await this.fetchServices();
            } catch (e) {
                client().notify('error', "Erreur lors de l\'annulation des migrations : " + e.message);
            } finally {
                this.loading.migrate[serviceId] = false;
            }
        },

        async refreshService(serviceId) {
            try {
                const result = await client().request(`${ENDPOINT}/${encodeURIComponent(serviceId)}`, {
                    method: 'GET',
                    params: {},
                });

                if (result.success && result.data) {
                    const index = this.services.findIndex(s => s.id === serviceId);
                    if (index >= 0) {
                        this.services[index] = result.data;
                    }
                }
            } catch (e) {
                // Silent fail - service list will refresh on next fetch
            }
        },

        // --- Pagination helpers ----------------------------------------------
        goToPage(page) {
            if (page < 1 || page > this.pagination.total_pages) return;
            this.pagination.current_page = page;
            this.fetchServices();
        },

        // --- Status badge ----------------------------------------------------
        getStatusBadge(service) {
            if (!service.installed) {
                return { variant: 'inactive', label: 'Non installé' };
            }
            if (service.legacy) {
                return { variant: 'inactive', label: 'Géré séparément' };
            }
            if (!service.enabled) {
                return { variant: 'inactive', label: 'Désactivé' };
            }
            if (service.update_available) {
                return { variant: 'warning', label: 'Mise à jour' };
            }
            return { variant: 'active', label: 'Actif' };
        },

        // --- Action menu ------------------------------------------------------
        availableActions(service) {
            const actions = [];

            if (!service.legacy) {
                if (!service.installed) {
                    actions.push({ value: 'install', label: 'Installer (désactivé)', requiresConfirm: false });
                } else if (service.enabled) {
                    if (service.update_available) {
                        actions.push({ value: 'update', label: 'Mettre à jour', requiresConfirm: false });
                    }
                    actions.push({ value: 'disable', label: 'Désactiver', requiresConfirm: false });
                } else {
                    actions.push({ value: 'enable', label: 'Activer', requiresConfirm: false });
                    if (service.has_migrations || service.has_seeders) {
                        actions.push({ value: 'migrate', label: 'Exécuter migrations et seeders', requiresConfirm: false });
                    }
                    actions.push({ value: 'remove', label: 'Supprimer les fichiers', requiresConfirm: true });
                }
            }

            // Add GitHub link if available
            if (service.repository) {
                actions.push({
                    value: 'view-on-github',
                    label: 'Voir la version publiée',
                    isExternal: true,
                    url: service.service_url || service.repository,
                });
            }

            return actions;
        },

        async handleAction(serviceId, action, service) {
            const serviceUrl = service.service_url || service.repository;
            if (action === 'view-on-github' && serviceUrl) {
                window.open(serviceUrl, '_blank', 'noopener,noreferrer');
                return;
            }

            if (action === 'remove') {
                const ok = await client().confirm(
                    'Supprimer les fichiers de ce service ? Cette action est irréversible.',
                    { type: 'warning', confirmText: 'Supprimer' }
                );
                if (!ok) return;
            }

            await this.performAction(serviceId, action);
        },

        // --- Refresh ----------------------------------------------------------
        refreshAfterAction(serviceId) {
            // Small delay to show loading state, then refresh
            setTimeout(() => this.fetchServices(), 300);
        },
    });

    // Initialize the store on page load
    document.addEventListener('DOMContentLoaded', () => {
        const container = document.getElementById('services-store-hydrate');
        if (container) {
            const data = container.dataset;
            Alpine.store('services').hydrate({
                services: JSON.parse(data.services || '[]'),
                pagination: JSON.parse(data.pagination || '{"current_page":1,"per_page":6,"total":0,"total_pages":0}'),
                search: data.search || '',
                configuration_services: JSON.parse(data.configurationServices || '[]'),
                installed_only: data.installedOnly === 'true',
                registry_enabled: data.registryEnabled === 'true',
                registry_last_sync: data.registryLastSync || null,
            });
            Alpine.store('services').fetchServices();
        }
    });
});