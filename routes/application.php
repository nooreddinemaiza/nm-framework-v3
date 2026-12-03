<?php

use App\Controllers\Realtime\TicketManager;
use App\Middleware\InstallationMiddleware;
use App\Models\User;
use App\Services\AccountRecoveryService;
use App\Services\Authentication;
use App\Services\Password;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Middleware\AuthMiddleware;
use Core\Middleware\CsrfMiddleware;
use Core\Middleware\RestorationMiddleware;
use Core\Routing\Router;
use Core\Security\Auth\AuthManager;
use Core\Security\Auth\UserProviderInterface;
use Core\View\Component\{Alert, Avatar, Badge, Breadcrumb, Button, Card, Checkbox, Flash, Form, Input, Lister, Modal, Pagination, Radio, Select, Table, Tabs, TabsContainer, Textarea, Toast, Accordion, Container, Spinner};

$factory = app()->viewFactory();

    // ------------------------------------------------------------------
    // Zone principale
    // ------------------------------------------------------------------
    $router->middleware(InstallationMiddleware::class)
        ->group(function (Router $router) use ($factory) {

            // --- Routes publiques : home + tests ---
            $router->group([], function (Router $router) use ($factory) {
                $router->get('/sitemap.xml', fn() => app()->get(\App\Seo\SitemapService::class)->sitemapResponse());
                $router->get('/robots.txt', fn() => app()->get(\App\Seo\SitemapService::class)->robotsResponse());
                $router->get('/privacy', fn() => $factory->render('public.privacy'));
                $router->get('/terms', fn() => $factory->render('public.terms'));
                $router->get('/register', function () use ($factory) {
                    $controller = new \App\Controllers\PublicRegistrationController(
                        $factory,
                        app()->session(),
                        new \App\Services\GroupInvitationService(
                            app()->get(\Core\Events\EventDispatcher::class),
                            app()->get(\Core\Security\Hasher::class),
                        ),
                    );
                    return $controller->view();
                });
                $router->post('/register', function (Request $request) use ($factory) {
                    $controller = new \App\Controllers\PublicRegistrationController(
                        $factory,
                        app()->session(),
                        new \App\Services\GroupInvitationService(
                            app()->get(\Core\Events\EventDispatcher::class),
                            app()->get(\Core\Security\Hasher::class),
                        ),
                    );
                    return $controller->register($request);
                });
                foreach (['sitemap-index.xml', 'ads.txt', 'security.txt', 'humans.txt', 'manifest.webmanifest'] as $seoFilename) {
                    $router->get('/' . $seoFilename, fn() => app()->get(\App\Seo\SitemapService::class)->publicFileResponse($seoFilename));
                }

                // ===========================================================================
                // Routes publiques gérées par les services indépendants
                // Ces routes sont définies dans les services: inventory-service, articles,
                // page-management, sales-service et online-payments
                // ===========================================================================
            });

            // ===========================================================================
            // Routes publiques du catalogue - gérées par inventory-service
            // Les routes suivantes sont remplacées par celles du service inventory-service
            // ===========================================================================

            $factory->components()->registerMany([
                'button' => Button::class,
                'card' => Card::class,
                'alert' => Alert::class,
                'badge' => Badge::class,
                'input' => Input::class,
                'select' => Select::class,
                'checkbox' => Checkbox::class,
                'modal' => Modal::class,
                'avatar' => Avatar::class,
                'toast' => Toast::class,
                'breadcrumb' => Breadcrumb::class,
                'pagination' => Pagination::class,
                'tabs' => Tabs::class,
                'form' => Form::class,
                'table' => Table::class,
                'textarea' => Textarea::class,
                'tabsContainer' => TabsContainer::class,
                'accordion' => Accordion::class,
                'loading' => \Core\View\Component\Loading::class,
                'confirm-dialog' => \Core\View\Component\ConfirmDialog::class,
                'flash' => Flash::class,
                'notification' => \Core\View\Component\Notification::class,
                'file-upload' => \Core\View\Component\FileUpload::class,
                'container' => Container::class,
                'radio' => Radio::class,
                'list' => Lister::class,
                'switch' => \Core\View\Component\Switcher::class,
                'error' => \Core\View\Component\Error::class,
                'col' => \Core\View\Component\Col::class,
                'spinner' => Spinner::class,
                'nav' => \Core\View\Component\Nav::class,
                'progress' => \Core\View\Component\Progress::class,
                'svg' => \Core\View\Component\Svg::class,
                'button-group' => \Core\View\Component\ButtonGroup::class,
                'empty-state' => \Core\View\Component\EmptyState::class,
                'stepper' => \Core\View\Component\Stepper::class,
                'link' => \Core\View\Component\Link::class,
                'field-group' => \Core\View\Component\FieldGroup::class,
                'stat-card' => \Core\View\Component\StatCard::class,
                'skeleton' => \Core\View\Component\Skeleton::class,
                'tooltip' => \Core\View\Component\Tooltip::class,
                'dropdown' => \Core\View\Component\Dropdown::class,
                'action-menu' => \Core\View\Component\ActionMenu::class,
                'drawer' => \Core\View\Component\Drawer::class,
            ]);

            // --- Récupération de compte ---
            $router->prefix('/restore')
                ->middleware(RestorationMiddleware::class)
                ->group(function (Router $router) use ($factory) {
                $auth = app()->get(AuthManager::class);
                $userProvider = app()->get(UserProviderInterface::class);
                $service = new AccountRecoveryService($factory, $auth, $userProvider, app()->session());

                $router->prefix('/account')->group(function (Router $router) use ($service) {
                    $router->getGroup([
                        '/identify' => fn() => $service->view(),
                    ]);
                    $router->postGroup([
                        '/identify' => fn(Request $request) => $service->identify($request),
                        '/secret' => fn(Request $request) => $service->secret($request),
                    ]);
                });
            });

            // --- Mot de passe oublié ---
            $router->prefix('/password')->group(function (Router $router) use ($factory) {
                $auth = app()->get(AuthManager::class);
                $userProvider = app()->get(UserProviderInterface::class);
                $service = new Password($factory, $auth, $userProvider, app()->session());

                $router->getGroup([
                    '/identify' => fn() => $service->view(),
                    '/restart' => fn() => $service->restart(),
                    '/reset' => fn() => $service->viewReset(),
                ]);
                $router->postGroup([
                    '/identify' => fn(Request $request) => $service->identify($request),
                    '/secret' => fn(Request $request) => $service->secret($request),
                    '/reset' => fn(Request $request) => $service->resetPassword($request),
                ]);
            });

            // --- Connexion / 2FA / déconnexion ---
            $router->prefix('/connexion')
                ->withoutMiddleware([\Core\Middleware\MaintenanceModeMiddleware::class])
                ->group(function (Router $router) use ($factory) {
                $auth = app()->get(AuthManager::class);
                $userProvider = app()->get(UserProviderInterface::class);
                $controller = new Authentication($factory, $auth, $userProvider, app()->session());

                $router->getGroup([
                    '/' => fn() => $controller->loginView(),
                    '/2fa' => fn() => $controller->twoFactorView(),
                    '/logout' => fn() => $controller->logout(),
                ]);
                $router->postGroup([
                    '/' => fn(Request $request) => $controller->loginPost($request),
                    '/2fa' => fn(Request $request) => $controller->twoFactorPost($request),
                    '/2fa/resend' => fn() => $controller->twoFactorResend(),
                ]);
                // Nommage explicite conservé
                $router->getRoutes()->getByName('connexion'); // no-op, l'API fluide reste possible :
                // ->name('connexion') peut être chaîné sur la route retournée si nécessaire.
            });

            // --- Ticket temps réel ---
            $router->prefix('realtime/')
                ->where(['channel', 'motif'], '[a-zA-Z]+')
                ->controller(TicketManager::class)
                ->group(function (Router $router) {
                    $router->get('/auth-ticket', 'ticket')
                        ->middleware([AuthMiddleware::class, 'access:' . User::MODERATOR_LEVEL]);
                });

            $router->group([], app()->files()->getPath('routes', 'dashboard.php'));
        });