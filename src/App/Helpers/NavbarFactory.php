<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Models\User;
use Core\Services\Registry\IndependentServiceManager;
use Core\View\Component\NavItem;
use Core\View\Component\NavTree;

final class NavbarFactory
{
    /**
     * @return array<string, mixed> configuration prête pour la navigation publique
     */
    public static function publicNavbar(?string $active = null, bool $elements = true): array
    {
        $enabledServices = $elements ? self::enabledIndependentServiceIds() : [];
        $storefrontEnabled = in_array('inventory-service', $enabledServices, true);
        $cartEnabled = $storefrontEnabled && in_array('sales-service', $enabledServices, true);
        $items = [
            NavItem::link('Accueil', '/', 'home')->icon('home')->match('exact'),
        ];

        if ($elements) {
            $items = [
                ...$items,
                NavItem::group('Boutique', [
                    NavItem::link('Tous les produits', '/boutique', 'shop')->icon('shop')->match('exact'),
                    NavItem::link('Catégories', '/categories', 'categories')->icon('category')->match('prefix'),
                    NavItem::link('Marques', '/brands', 'brands')->icon('brand')->match('prefix'),
                ], 'sales')->icon('shop')->open(false)->when($storefrontEnabled),
                NavItem::link('Devis', '/quotes/catalog', 'quote-catalog')->icon('document-text')->when(
                    in_array('quotes', $enabledServices, true)
                ),
                NavItem::link('Articles', '/articles', 'articles')->icon('document-text')->when(
                    in_array('articles', $enabledServices, true)
                ),

                NavItem::link('Connexion', '/connexion', 'login')->match('prefix')->icon('login')->when(!app()->session()->isAuthenticated()),
                NavItem::link('Tableau de bord', '/dashboard', 'dashboard')->match('prefix')->icon('cog')->when(app()->session()->isAuthenticated()),
            ];
        }

        return [
            'items' => $items,
            'cart_enabled' => $cartEnabled,
            'orientation' => 'horizontal',
            'variant' => 'default',
            'active' => $active,
            'size' => 'md',
            'collapsible' => true,
            'attributes' => ['id' => 'public-primary-nav'],
            'label' => 'Navigation principale',
            'classes' => ['end' => 'hidden md:flex'],
        ];
    }

    /**
     * @param array<string, mixed>  $badges  ['users' => 5, 'notifications' => ['text' => 12, 'variant' => 'danger']]
     * @return array<string, mixed>          configuration prête pour <x-nav>
     */
    public static function navbar(
        User $user,
        ?string $active = null,
        string $orientation = 'vertical',
        string $variant = 'sidebar',
        string $size = 'md',
        bool $collapsible = true,
        bool $hideable = true,
        bool $sidebarCollapsible = true,
        array $attributes = ['id' => 'app-sidebar'],
        array $badges = []
    ): array {
        $config = [
            'items' => [],
            'orientation' => $orientation,
            'variant' => $variant,
            'active' => $active,
            'size' => $size,
            'collapsible' => $collapsible,
            'hideable' => $hideable,
            'sidebarCollapsible' => $sidebarCollapsible,
            'attributes' => $attributes,
        ];

        $enabledServices = self::enabledIndependentServiceIds();
        $messagingServiceEnabled = in_array('messaging', $enabledServices, true);
        $config['messaging_enabled'] = $messagingServiceEnabled;

        $level = $user->highestRoleLevel();
        $permissions = $user->effectivePermissions('string');
        $is_super = $user->isSuper();
        $has = static fn(string $permission): bool => in_array($permission, $permissions, true);
        $salesServiceEnabled = in_array('sales-service', $enabledServices, true);
        $canSeeSales = $salesServiceEnabled
            && ($is_super || $has('sales.orders.view') || $has('sales.orders.manage'));
        $quotesServiceEnabled = in_array('quotes', $enabledServices, true);
        $canSeeQuotes = $quotesServiceEnabled
            && ($is_super || $has('quotes.view') || $has('quotes.create')
                || $has('quotes.manage_status') || $has('quotes.manage_items')
                || $has('quotes.manage_responses'));
        $canManageQuoteCatalog = $quotesServiceEnabled
            && ($is_super || $has('quotes.catalog.manage'));
        $cashServiceEnabled = $salesServiceEnabled
            && in_array('cash-register', $enabledServices, true);
        $canSeeCash = $cashServiceEnabled && ($is_super || array_intersect([
            'cash.registers.view',
            'cash.sessions.open',
            'cash.sessions.close',
            'cash.reports.view',
        ], $permissions) !== []);
        $onlinePaymentsServiceEnabled = $salesServiceEnabled
            && in_array('online-payments', $enabledServices, true);
        $canSeeOnlinePayments = $onlinePaymentsServiceEnabled
            && ($is_super || array_intersect([
                'online_payments.view',
                'online_payments.settings.manage',
                'online_payments.refunds.create',
                'online_payments.reconciliation.manage',
            ], $permissions) !== []);
        $catalogServiceEnabled = in_array('inventory-service', $enabledServices, true);
        $articlesServiceEnabled = in_array('articles', $enabledServices, true);
        $newsletterServiceEnabled = in_array('newsletter', $enabledServices, true);
        $pageManagementEnabled = in_array('page-management', $enabledServices, true);
        $canSeeSalesStatistics = $canSeeSales && $catalogServiceEnabled;

        // Structure complète et stable même sans droit d'affichage : l'appelant
        // peut toujours lire $config['variant'], etc.
        if ($level < User::MODERATOR_LEVEL) {
            if ($canSeeSales || $canSeeQuotes || $canManageQuoteCatalog || $canSeeCash || $canSeeOnlinePayments) {
                $config['items'] = NavTree::filter([
                    NavItem::group('Ventes', [
                        NavItem::link('Commandes', '/dashboard/sales', 'sales-orders')
                            ->icon('credit-card')
                            ->when($canSeeSales),
                        NavItem::link('Devis', '/dashboard/quotes', 'quotes')
                            ->icon('document-text')
                            ->when($canSeeQuotes),
                        NavItem::link('Catalogue devis', '/dashboard/quotes/catalog', 'quotes-catalog')
                            ->icon('archive-box')
                            ->when($canManageQuoteCatalog),
                        NavItem::link('Statistiques des produits', '/dashboard/sales/statistics', 'sales-statistics')
                            ->icon('chart-bar')
                            ->when($canSeeSalesStatistics),
                        NavItem::link('Caisses', '/dashboard/cash', 'cash-registers')
                            ->icon('credit-card')
                            ->when($canSeeCash),
                        NavItem::link('Paiement en ligne', '/dashboard/online-payments', 'online-payments')
                            ->icon('credit-card')
                            ->when($canSeeOnlinePayments),
                    ], 'sales')->icon('credit-card'),
                ], static fn(array $item): bool => empty($item['hidden']));
            }
            return $config;
        }

        // --- Droits : un nom par règle, lisible d'un coup d'œil -------------
        $isAdmin = $level >= User::ADMIN_LEVEL;

        $canManageGroups = $is_super
            || $has('group.management')
            || $has(\App\Models\Permission::SINGLE_ADMIN_PUBLIC_REGISTRATION_GROUP);
        // Accès aux sections « Administration » et « Application ».
        $canSeeAdminAreas = $isAdmin || $canManageGroups;

        $canSeeUsers = $isAdmin && ($is_super || ($has('users.manage') && $has('users.view')));
        $canSeeNotifications = $isAdmin && ($is_super || array_intersect(
            ['notifications.create', 'notifications.send', 'notifications.manage'],
            $permissions
        ) !== []);
        $canSeePermissions = $isAdmin && ($is_super || $has('permissions.management'));
        $canSeeRoles = $isAdmin && ($is_super || $has('roles.view'));
        $canSeeConversations = $messagingServiceEnabled && $has('conversations.management');
        $serviceEnabled = $catalogServiceEnabled;
        $canSeeInventory = $serviceEnabled && ($is_super || array_intersect([
            'inventory.stock.view',
            'inventory.catalog.view',
            'inventory.catalog.manage',
            'inventory.warehouse.view',
            'inventory.warehouse.manage',
            'inventory.stock.receive',
            'inventory.stock.issue',
            'inventory.stock.adjust',
            'inventory.stock.reserve',
            'inventory.stock.count',
            'inventory.discount.view',
            'inventory.discount.manage',
        ], $permissions) !== []);
        $canSeeCatalog = $serviceEnabled && ($is_super || array_intersect([
            'catalog.product.view',
            'catalog.product.create',
            'catalog.product.update',
            'catalog.product.archive',
            'catalog.category.manage',
            'catalog.brand.manage',
            'inventory.discount.view',
            'inventory.discount.manage',
        ], $permissions) !== []);

        // --- Arbre : when() remplace les if ; un groupe sans enfant visible
        //     est retiré automatiquement (voir NavTree::filter plus bas). -----
        $realtimeItems = [
            NavItem::link('Configuration', '/dashboard/realtime/websocket', 'realtime-config')
                ->icon('settings'),
        ];
        if (app()->getConfig()->getBool('realtime.on')) {
            array_unshift(
                $realtimeItems,
                NavItem::link('Canaux', '/dashboard/realtime/channels', 'realtime-channels')
                    ->icon('rooms'),
                NavItem::link('Règles', '/dashboard/realtime/channels/rules', 'realtime-channel-rules')
                    ->icon('rules'),
            );
        }
        $items = [
            NavItem::link('Tableau de bord', '/dashboard', 'dashboard')
                ->icon('dashboard'),
            NavItem::group('Gestion stock', [
                NavItem::link('Produits', '/dashboard/catalog', 'catalog')
                    ->icon('archive-box')
                    ->when($canSeeCatalog),
                NavItem::link('Catégories', '/dashboard/catalog/categories', 'catalog-categories')
                    ->icon('folder')
                    ->when($canSeeCatalog),
                NavItem::link('Marques', '/dashboard/catalog/brands', 'catalog-brands')
                    ->icon('tag')
                    ->when($canSeeCatalog),
                NavItem::link('Inventaire', '/dashboard/inventory', 'inventory')
                    ->icon('inventory')
                    ->when($canSeeInventory),
            ], 'catalog-inventory')->icon('archive-box')
                ->when($canSeeInventory || $canSeeCatalog),
            NavItem::group('Ventes', [
                NavItem::link('Commandes', '/dashboard/sales', 'sales-orders')
                    ->icon('credit-card')
                    ->when($canSeeSales),
                NavItem::link('Devis', '/dashboard/quotes', 'quotes')
                    ->icon('document-text')
                    ->when($canSeeQuotes),
                NavItem::link('Catalogue devis', '/dashboard/quotes/catalog', 'quotes-catalog')
                    ->icon('archive-box')
                    ->when($canManageQuoteCatalog),
                NavItem::link('Statistiques des produits', '/dashboard/sales/statistics', 'sales-statistics')
                    ->icon('chart-bar')
                    ->when($canSeeSalesStatistics),
                NavItem::link('Caisses', '/dashboard/cash', 'cash-registers')
                    ->icon('credit-card')
                    ->when($canSeeCash),
                NavItem::link('Paiement en ligne', '/dashboard/online-payments', 'online-payments')
                    ->icon('credit-card')
                    ->when($canSeeOnlinePayments),
            ], 'sales')->icon('credit-card')->when($canSeeSales || $canSeeQuotes || $canManageQuoteCatalog || $canSeeCash || $canSeeOnlinePayments),
            NavItem::group('Pages', [
                NavItem::link('Gestion des pages', '/dashboard/pages', 'pages')
                    ->icon('document-text')
                    ->when($pageManagementEnabled && ($is_super || $has('pages.view'))),
            ], 'page-management')->icon('document-text')
                ->when($pageManagementEnabled && ($is_super || $has('pages.view'))),
            NavItem::group('Articles', [
                NavItem::link('Gestion', '/dashboard/articles', 'articles')
                    ->icon('document-text')
                    ->when($articlesServiceEnabled && ($is_super || $has('articles.view'))),
                NavItem::link('Statistiques', '/dashboard/articles/statistics', 'article-statistics')
                    ->icon('chart-bar')
                    ->when($articlesServiceEnabled && ($is_super || $has('articles.stats.view'))),
            ], 'articles-group')->icon('document-text')->when(
                $articlesServiceEnabled && ($is_super || $has('articles.view') || $has('articles.stats.view'))
            ),
            NavItem::group('Utilisateurs', [
                NavItem::link('Utilisateurs', '/dashboard/users', 'users-list')
                    ->icon('users')
                    ->when($canSeeAdminAreas && $canSeeUsers),
                NavItem::link('Groupes', '/dashboard/groups', 'groups')
                    ->icon('my-groups')
                    ->when($canSeeAdminAreas && $canManageGroups),
            ], 'users')->icon('users'),

            NavItem::group('Communication', [
                NavItem::link('Notifications', '/dashboard/notifications', 'notifications')
                    ->icon('bell')
                    ->when($canSeeAdminAreas && $canSeeNotifications),
                NavItem::link('Newsletter', '/dashboard/newsletter', 'newsletter')
                    ->icon('mail')
                    ->when($canSeeAdminAreas && $is_super && $newsletterServiceEnabled),
                NavItem::link('Conversations', '/dashboard/conversations/admin', 'conversations')
                    ->icon('conversations')
                    ->when($canSeeAdminAreas && $canSeeConversations),
            ], 'communication')->icon('chat-bubble-left-right'),

            NavItem::group('Sécurité', [
                NavItem::link('Permissions', '/dashboard/permissions', 'permissions')
                    ->icon('permissions')
                    ->when($canSeeAdminAreas && $canSeePermissions),
                NavItem::link('Rôles', '/dashboard/roles', 'roles')
                    ->icon('roles-utilisateur')
                    ->when($canSeeAdminAreas && $canSeeRoles),
            ], 'security')->icon('shield'),

            NavItem::group('Système', [
                NavItem::group('Application', [
                    NavItem::link('Application', '/dashboard/settings/application', 'application')
                        ->icon('application'),
                    NavItem::link('Fichiers SEO', '/dashboard/settings/seo-files', 'seo-files')
                        ->icon('document-text'),
                    NavItem::link('Fichiers Logs', '/dashboard/settings/logs', 'logs')
                        ->icon('log'),
                ], 'application-group')->icon('application'),
                NavItem::group('Temps réel', $realtimeItems, 'realtime')
                    ->icon('signal'),
                NavItem::group('Base de données', [
                    NavItem::link('Configuration', '/dashboard/settings/database', 'database')
                        ->icon('settings'),
                    NavItem::link('Administration', '/dashboard/settings/database/crud', 'crud')
                        ->icon('seeder'),
                    NavItem::link('Statistiques', '/dashboard/settings/database/stats', 'stats')
                        ->icon('chart-bar')
                        ->when($is_super && (bool) env('DB_ON')),
                    NavItem::link('Procédures et événements', '/dashboard/settings/database/programmability', 'programmability')
                        ->icon('database')
                        ->when($is_super && (bool) env('DB_ON')),
                ])->icon('database'),
                NavItem::link('Mail', '/dashboard/settings/mail', 'mail')
                    ->icon('mail'),
                NavItem::link('Queues', '/dashboard/settings/queue', 'queue-service')
                    ->icon('archive-box'),
                NavItem::link('Maintenance', '/dashboard/settings/maintenance', 'maintenance')
                    ->icon('maintenance'),
                NavItem::link('Gestion des services', '/dashboard/settings/services', 'services')
                    ->icon('archive-box'),
            ], 'system')->icon('cog')->when($is_super),

            NavItem::group('Espace personnel', [
                NavItem::link('Ma messagerie', '/dashboard/conversations', 'my-conversations')
                    ->icon('my-conversations')
                    ->when($messagingServiceEnabled),
                NavItem::link('Mes groupes', '/dashboard/account/groups', 'my-groups')
                    ->icon('my-groups'),
                NavItem::link('Profil', '/dashboard/account/profile', 'profile')
                    ->icon('profil'),
                NavItem::link('Déconnexion', '/connexion/logout', 'logout')
                    ->icon('logout')->iconClass('text-red-500'),
            ], 'account')->icon('user'),
        ];

        // Badges posés par clé, à n'importe quel niveau (groupes compris).
        $items = NavTree::setBadges($items, $badges);

        // Retire les items masqués puis les groupes devenus vides : $config['items']
        // ne contient que ce qui sera réellement affiché.
        $config['items'] = NavTree::filter($items, static fn(array $item): bool => empty($item['hidden']));

        return $config;
    }

    /**
     * @return list<string>
     */
    private static function enabledIndependentServiceIds(): array
    {
        if (!(bool) env('DB_ON', false)) {
            return [];
        }

        return app()->get(IndependentServiceManager::class)->enabledInstalledIds();
    }
}
