<?php

use App\Controllers\DashboardController;
use App\Controllers\DevicesController;
use App\Controllers\NotificationsController;
use App\Controllers\NotificationManagementController;
use App\Controllers\PermissionManagementController;
use App\Controllers\Realtime\ChannelRuleManagementController;
use App\Controllers\Realtime\OrganisationController;
use App\Controllers\RoleManagementController;
use App\Controllers\GroupManagementController;
use App\Controllers\GroupMembershipController;
use App\Controllers\ProfileController;
use App\Controllers\TwoFactorSetupController;
use App\Controllers\UserController;
use App\Models\User;
use App\Services\VerificationService;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\AuthMiddleware;
use Core\Middleware\CsrfMiddleware;
use Core\Routing\Router;
use Core\Security\Auth\AuthManager;
use Core\Support\Factory;

// ------------------------------------------------------------------
// Dashboard
// ------------------------------------------------------------------
$router->prefix('dashboard/')
    ->middleware(['throttle:500', AuthMiddleware::class, 'access:' . User::MODERATOR_LEVEL])
    ->group(function (Router $router) {

        // --- Assets du dashboard ---
        $router->withoutMiddleware([AuthMiddleware::class, 'access:' . User::MODERATOR_LEVEL])->get('assets/{label}/{filename}', function (Request $request, string $label, string $filename) {
            /** @var \Core\Support\Asset\AssetManager $assetManager */
            $assetManager = app()->get(\Core\Support\Asset\AssetManager::class);
            $files = app()->get(\Core\Filesystem\FileInterface::class);
            $type = 'dashboard_assets';

            if ($label === 'profile-image') {
                $type = 'profile_images';
                $files->setPath('profile_images', 'storage/images/profile');
            } elseif ($label === 'group-image') {
                $type = 'group_images';
                $files->setPath('group_images', 'storage/images/group');
            } else {
                $files->setPath('dashboard_assets', "storage/assets/{$label}");
            }

            return $assetManager->respond($request, $type, $filename);
        });

        $router->controller(UserController::class)
            ->middleware(CsrfMiddleware::class)
            ->post('public-registration', 'savePublicRegistration');

        // --- Utilisateurs ---
        $router->prefix('users')
            ->controller(UserController::class)
            ->middleware(function (Request $request, Closure $next) {
            $user = app()->user();
            if (!$user->hasPermission('users.manage')) {
                throw new NotFoundHttpException;
            }
            return $next($request);
        })
            ->group(function (Router $router) {
            $router->get('', 'view');

            $router->middleware(CsrfMiddleware::class)->postGroup([
                '/public-registration' => 'savePublicRegistration',
                '/notify-all' => 'notifyBroadcast',
                '/notify' => 'notify',
                '/permissions-edit' => 'editPermissions',
                '/permissions' => 'effectivePermissions',
                '/groups' => 'userGroups',
                '/groups-edit' => 'updateUserGroup',
                '/toggle-status' => 'toggleStatus',
                '/toggle-role' => 'toggleRole',
                '/add' => 'add',
                '/edit' => 'update',
                '/verify-email' => 'verifyEmail',
                '/list' => 'list',
                '/stats' => 'stats',
                '/for-tickets' => 'forTickets',
                '/force-logout' => 'forceLogout',
            ]);

            $router->middleware(CsrfMiddleware::class)->deleteGroup([
                '/remove' => 'delete',
            ]);
        });

        // --- Dashboard racine ---
        $router->prefix('')->controller(DashboardController::class)->group(function (Router $router) {
            $router->get('', 'dashboard');
        });

        // --- Notifications ---
        $router->prefix('notifications')
            ->controller(NotificationManagementController::class)
            ->group(function (Router $router) {
            $router->get('', 'index');
            $router->middleware(CsrfMiddleware::class)->postGroup([
                'save' => 'save',
                'delete' => 'delete',
            ]);
            $router->middleware(CsrfMiddleware::class)->getGroup([
                'recipients' => 'recipients',
                'receivers' => 'receivers',
            ]);
        });

        // --- Permissions ---
        $router->prefix('permissions')->group(function (Router $router) {
            $controller = new PermissionManagementController(app()->viewFactory(), app()->session());
            $router->get('', fn(Request $request) => $controller->index($request));
            $router->postGroup([
                '/save' => fn(Request $request) => $controller->save($request),
                '/delete' => fn(Request $request) => $controller->delete($request),
            ]);
        });

        // --- Rôles ---
        $router->prefix('roles')->group(function (Router $router) {
            $controller = new RoleManagementController(app()->viewFactory(), app()->session());
            $router->get('', fn(Request $request) => $controller->index($request));
            $router->postGroup([
                '/save' => fn(Request $request) => $controller->save($request),
                '/delete' => fn(Request $request) => $controller->delete($request),
                '/permissions' => fn(Request $request) => $controller->permissions($request),
                '/permissions-edit' => fn(Request $request) => $controller->updatePermissions($request),
            ]);
        });

        // --- Realtime : tickets / websocket / channels ---
        $router->prefix('realtime/')->group(function (Router $router) {
            $router->middleware(CsrfMiddleware::class)->get('ticket', [\App\Controllers\Realtime\TicketManager::class, 'ticket']);

            $router->prefix('websocket')
                ->middleware(CsrfMiddleware::class)
                ->controller(\App\Controllers\Dashboard\WebsocketController::class)
                ->group(function (Router $router) {
                    $router->withoutMiddleware(CsrfMiddleware::class)->get('', 'view');
                    $router->postGroup([
                        '' => 'update',
                        'secret' => 'regenerateSecret',
                        'disable' => 'disable',
                    ]);
                });

            $router->prefix('channels/')->group(function (Router $router) {
                $router->prefix('rules')
                    ->middleware(CsrfMiddleware::class)
                    ->controller(ChannelRuleManagementController::class)
                    ->group(function (Router $router) {
                        $router->withoutMiddleware(CsrfMiddleware::class)->get('', 'index');
                        $router->post('list', 'list');
                        $router->postGroup([
                            'new' => 'new',
                            'edit' => 'edit',
                            'toggle-status' => 'toggleStatus',
                        ]);
                        $router->deleteGroup([
                            'remove' => 'delete',
                            'remove-selection' => 'deleteSelection',
                        ]);
                    });

                // Organisations / slugs
                $router->group([], function (Router $router) {
                    $router->middleware(CsrfMiddleware::class)
                        ->match(['post', 'get'], 'slugs', [OrganisationController::class, 'slugs']);

                    $router->controller(OrganisationController::class)
                        ->where('org', '[a-zA-Z]+')
                        ->getGroup(['' => 'index']);

                    $router->controller(OrganisationController::class)
                        ->middleware(CsrfMiddleware::class)
                        ->where('org', '[a-zA-Z]+')
                        ->postGroup([
                            'new' => 'new',
                            'list' => 'list',
                            'edit' => 'edit',
                            'toggle-status' => 'toggleStatus',
                        ]);

                    $router->controller(OrganisationController::class)
                        ->middleware(CsrfMiddleware::class)
                        ->deleteGroup([
                            'remove' => 'delete',
                            'remove-selection' => 'deleteSelection',
                        ]);
                });
            });
        });

        // --- Groupes ---
        $router->prefix('groups')->group(function (Router $router) {
            $router->get('', [GroupManagementController::class, 'index']);

            $router->controller(GroupManagementController::class)
                ->middleware(CsrfMiddleware::class)
                ->getGroup([
                    '/members' => 'members',
                    '/users' => 'users',
                    '/admin-candidates' => 'adminCandidates',
                    '/public' => 'publicGroup',
                ]);

            $router->controller(GroupManagementController::class)
                ->middleware(CsrfMiddleware::class)
                ->postGroup([
                    '/permissions' => 'groupPermissions',
                    '/permissions-edit' => 'updateGroupPermissions',
                    '/add' => 'new',
                    '/edit' => 'update',
                    '/delete' => 'delete',
                    '/membership' => 'membership',
                    '/notification' => 'sendGroupNotification',
                    '/leave' => 'leave',
                    '/for-tickets' => 'forTickets',
                    '/image' => 'updateImage',
                    '/image-delete' => 'deleteImage',
                    '/transfer' => 'transferOwnership',
                    '/public-registration-group' => 'savePublicRegistrationGroup',
                ]);

            $router->controller(\App\Controllers\GroupInvitationController::class)
                ->middleware(CsrfMiddleware::class)
                ->group(function (Router $router) {
                    $router->getGroup([
                        '/invitations' => 'index',
                        '/invitations/roles' => 'creationRoles',
                        '/invitations/counts' => 'counts',
                        '/invitations-list' => 'invitations',
                        '/join/preview' => 'preview',
                        '/requests' => 'requests',
                        '/join-requests' => 'joinRequests',
                    ]);
                    $router->postGroup([
                        '/invitations/create' => 'create',
                        '/invitations/revoke' => 'revoke',
                        '/join/accept' => 'accept',
                        '/requests/create' => 'requestJoin',
                        '/requests/cancel' => 'cancelRequest',
                        '/requests/review' => 'review',
                        '/join-requests/delete' => 'deleteRequest',
                        '/invitations/delete' => 'deleteInvitation',
                        '/join-requests/bulk-delete' => 'bulkDeleteRequests',
                        '/invitations/bulk-delete' => 'bulkDeleteInvitations',
                    ]);
                });
        });

        // --- Compte utilisateur ---
        $router->prefix('/account')->group(function (Router $router) {

            // Groupes (adhésions)
            $router->prefix('/groups')
                ->controller(GroupMembershipController::class)
                ->middleware(CsrfMiddleware::class)
                ->group(function (Router $router) {
                $router->withoutMiddleware(CsrfMiddleware::class)->getGroup([
                    '' => 'index',
                    'join/{token}' => [GroupMembershipController::class, 'join'],
                ]);
                $router->getGroup([
                    'notifications' => 'notifications',
                    'members' => 'members',
                ]);
                $router->postGroup([
                    'notifications/send' => 'sendNotification',
                    'members/remove' => 'removeMember',
                    'join' => 'joinPublic',
                    'leave' => 'leave',
                    'transfer-ownership' => [GroupManagementController::class, 'transferOwnership'],
                ]);
            });

            // Notifications du compte
            $router->prefix('/notifications')
                ->controller(NotificationsController::class)
                ->middleware(CsrfMiddleware::class)
                ->group(function (Router $router) {
                $router->get('', 'viewAll')->withoutMiddleware(CsrfMiddleware::class);
                $router->getGroup([
                    'news' => 'news',
                    'unreadcount' => 'getUnreadCount',
                ]);
                $router->delete('/remove', 'remove');
                $router->postGroup([
                    'read' => 'markAsRead',
                    'readAll' => 'markBunchAsRead',
                ]);
            });

            // Vérification e-mail
            $router->prefix('/email')->group(function (Router $router) {
                $service = new VerificationService(app()->session(), app()->viewFactory());
                $router->postGroup([
                    '/demand/code' => fn(Request $request) => $service->demand($request),
                    '/verify/code' => fn(Request $request) => $service->verifyCode($request),
                ]);
                $router->get('/verify/link', fn(Request $request) => $service->verifyLink($request));
            });

            // Profil
            $controller = new ProfileController(app()->viewFactory(), app()->session());

            $router->getGroup([
                '/profile' => [ProfileController::class, 'profile'],
                '' => [ProfileController::class, 'profile'],
            ]);

            $router->prefix('/desactivate')->group(function (Router $router) use ($controller) {
                $router->post('', fn(Request $request) => $controller->desactivationDemand($request));
                $router->post('/validate', fn(Request $request) => $controller->desactivate($request));
            });

            $router->prefix('/infos')->group(function (Router $router) use ($controller) {
                $router->post('/edit', fn(Request $request) => $controller->edit($request));
                $router->prefix('/avatar')->group(function (Router $router) use ($controller) {
                    $router->post('/edit', fn(Request $request) => $controller->editProfileImage($request));
                });
            });

            $router->prefix('/password')->group(function (Router $router) use ($controller) {
                $router->post('/change', fn(Request $request) => $controller->passwordChange($request));
            });

            // Sécurité
            $router->prefix('/securite')->group(function (Router $router) {
                $router->get('/', fn() => Factory::redirectRoute('dashboard'));

                $router->prefix('/2fa')->group(function (Router $router) {
                    $auth = app()->get(AuthManager::class);
                    $session = app()->session();
                    $controller = new TwoFactorSetupController(app()->viewFactory(), $auth, $session, new \Core\Security\Auth\TwoFactor\TotpVerificationService());

                    $router->postGroup([
                        '/enable' => fn(Request $request) => $controller->enable($request),
                        '/disable' => fn(Request $request) => $controller->disable($request),
                        '/change' => fn(Request $request) => $controller->change($request),
                    ]);

                    $router->prefix('/totp')->group(function (Router $router) use ($controller) {
                        $router->get('/setup', fn() => $controller->setup());
                        $router->post('/confirm', fn(Request $request) => $controller->confirm($request));
                    });
                });

                $router->prefix('/devices')->controller(DevicesController::class)->group(function (Router $router) {
                    $router->postGroup([
                        '' => 'list',
                        '/disconnect' => 'revoke',
                        '/disconnect-others' => 'revokeOthers',
                        '/disconnect-selection' => 'revokeSelection',
                        '/remove' => 'remove',
                        '/remove-selection' => 'removeSelection',
                    ]);
                });
            });

            // Activités
            $router->prefix('/activities')->group(function (Router $router) {
                $controller = new ProfileController(app()->viewFactory(), app()->session());
                $router->post('/list', fn(Request $request) => $controller->listActivities($request));
                $router->delete('/remove-all', fn(Request $request) => $controller->removeAllActivites($request));
            });
        });

        // ------------------------------------------------------------------
        // Paramètres
        // ------------------------------------------------------------------
        $router->prefix('settings')->group(function (Router $router) {

            // Services
            $router->prefix('services')->group(function (Router $router) {
                $controller = static fn(): \App\Controllers\Dashboard\ServicesController => new \App\Controllers\Dashboard\ServicesController(
                    app()->viewFactory(),
                    app()->get(\Core\Database\ConnectionManager::class)->connection(),
                    app()->session(),
                );
                $unavailable = static fn(): Response => new Response(
                    'La gestion des services nécessite une base de données configurée.',
                    503
                );
                $router->get('', fn() => env('DB_ON') ? $controller()->view() : $unavailable());
                $router->get('/discover', fn() => env('DB_ON') ? $controller()->view(true) : $unavailable());
                $router->middleware(CsrfMiddleware::class)->post('', fn(Request $request) => env('DB_ON')
                    ? $controller()->update($request)
                    : $unavailable());
                $router->middleware(CsrfMiddleware::class)->post('/registry/sync', fn(Request $request) => env('DB_ON')
                    ? $controller()->syncServiceRegistry($request)
                    : $unavailable());
                $router->middleware(CsrfMiddleware::class)->post('/registry/service', fn(Request $request) => env('DB_ON')
                    ? $controller()->manageRegistryService($request)
                    : $unavailable());
            });

            // Fichiers SEO publics
            $router->prefix('seo-files')
                ->controller(\App\Controllers\Dashboard\SeoFilesController::class)
                ->group(function (Router $router) {
                $router->get('', 'view');
                $router->get('content', 'content');
                $router->middleware(CsrfMiddleware::class)->postGroup([
                    'create' => 'create',
                    'update' => 'update',
                    'delete' => 'delete',
                    'restore' => 'restore',
                ]);
            });

            // Mail
            $router->prefix('mail')
                ->controller(\App\Controllers\Dashboard\MailSettingsController::class)
                ->group(function (Router $router) {
                $router->get('', 'view');
                $router->middleware(CsrfMiddleware::class)->postGroup([
                    '' => 'save',
                    'test' => 'test',
                    'disable' => 'disable',
                ]);
            });

            // Service Queue
            $router->prefix('queue')
                ->controller(\App\Controllers\Dashboard\QueueSettingsController::class)
                ->group(function (Router $router) {
                    $router->get('', 'view');
                    $router->middleware(CsrfMiddleware::class)->postGroup([
                        '' => 'update',
                        'start' => 'start',
                        'stop' => 'stop',
                    ]);
                });

            // Base de données + CRUD admin
            $router->prefix('database')
                ->controller(\App\Controllers\Dashboard\DatabaseSettingsController::class)
                ->group(function (Router $router) {
                $router->get('', 'view');
                $router->middleware(CsrfMiddleware::class)->postGroup([
                    '' => 'save',
                    'test' => 'test',
                    'disable' => 'disable',
                ]);

                $router->prefix('crud')
                    ->controller(\App\Controllers\Dashboard\AdminPanelController::class)
                    ->group(function (Router $router) {
                        $router->get('', 'view');

                        $router->getGroup([
                            'meta' => 'meta',
                            'list' => 'list',
                            'show' => 'show',
                            'stats' => 'stats',
                            'history' => 'history',
                            'relation-options' => 'relationOptions',
                            'import-template' => 'importTemplate',
                            'export' => 'export',
                        ]);

                        $router->middleware(CsrfMiddleware::class)->postGroup([
                            'save' => 'save',
                            'delete' => 'delete',
                            'restore' => 'restore',
                            'force-delete' => 'forceDelete',
                            'bulk' => 'bulk',
                            'bulk-update' => 'bulkUpdate',
                            'duplicate' => 'duplicate',
                            'toggle' => 'toggle',
                            'adjust' => 'adjust',
                            'import' => 'import',
                            'purge' => 'purge',
                            'seed' => 'seed',
                            'find-replace' => 'findReplace',
                            'merge' => 'merge',
                            'revert' => 'revert',
                        ]);
                    });

                $router->prefix('stats')
                    ->controller(\App\Controllers\Dashboard\StatsController::class)
                    ->group(function (Router $router) {
                        $router->get('', 'view');
                        $router->getGroup([
                            'meta' => 'metadata',
                            'data' => 'data',
                            'widget' => 'widget',
                            'export' => 'export',
                        ]);
                        $router->middleware(CsrfMiddleware::class)->postGroup([
                            'refresh' => 'refresh',
                        ]);
                    });

                $router->prefix('programmability')
                    ->controller(\App\Controllers\Dashboard\ProgrammabilityController::class)
                    ->group(function (Router $router) {
                        $router->get('', 'view');
                        $router->get('data', 'data');
                        $router->middleware(CsrfMiddleware::class)->post('action', 'action');
                    });
            });

            // Application
            $router->prefix('application')
                ->controller(\App\Controllers\Dashboard\ApplicationSettingsController::class)
                ->group(function (Router $router) {
                $router->get('', 'view');
                $router->post('', 'save');
                $router->post('/console-credentials', 'rotateConsoleCredentials');
                $router->middleware(CsrfMiddleware::class)->post('/logo', 'uploadLogo');
            });

            // Maintenance
            $router->prefix('maintenance')
                ->controller(\App\Controllers\Dashboard\MaintenanceController::class)
                ->group(function (Router $router) {
                $router->get('', 'view');
                $router->middleware(CsrfMiddleware::class)->postGroup([
                    'extend' => 'extend',
                    'mode' => 'mode',
                    'migrate' => 'migrate',
                    'seed' => 'seed',
                    'procedures' => 'procedures',
                    'diagnostics' => 'diagnostics',
                    'reset' => 'reset',
                ]);
            });
            // Logs
            $router->prefix('logs')
                ->controller(\App\Controllers\Dashboard\LogManagementController::class)
                ->group(function (Router $router) {
                $router->get('', 'view');
                $router->middleware(CsrfMiddleware::class)->postGroup([
                    'rotate' => 'rotate',
                    'clear' => 'clear',
                    'delete' => 'delete',
                ]);
                $router->middleware(CsrfMiddleware::class)->getGroup([
                    'files' => 'files',
                    'entries' => 'entries',
                    'stats' => 'stats',
                ]);
            });
        });
        $router->prefix('services/api')
            ->middleware(\App\Middleware\DbOnMiddleware::class)
            ->group(function (Router $router) {

                // Services controller instance with dependencies
                $servicesController = static fn(): \App\Controllers\Api\ServicesController => new \App\Controllers\Api\ServicesController(
                    app()->get(\Core\Services\Registry\CatalogManager::class),
                    app()->get(\Core\Services\Registry\IndependentServiceManager::class),
                    app()->get(\Core\Services\Registry\ServicePackageInstaller::class),
                    app()->get(\Core\Services\Registry\IndependentServiceMigrationManager::class),
                    app()->get(\Core\Http\SessionInterface::class)
                );

                // List services with pagination and filtering
                $router->get('', fn(Request $request): Response => $servicesController()->index($request));

                // Show single service details
                $router->get('/{id}', fn(Request $request): Response => $servicesController()->show($request))->where('id', '[a-z][a-z0-9-]*');

                // Sync registry
                $router->middleware(CsrfMiddleware::class)->post('/registry/sync', fn(Request $request): Response => $servicesController()->sync($request));

                // Service actions
                $router->middleware(CsrfMiddleware::class)->post('/action', fn(Request $request): Response => $servicesController()->action($request));

                // Migration management
                $router->middleware(CsrfMiddleware::class)->post('/{id}/migrate', fn(Request $request): Response => $servicesController()->migrateService($request));
                $router->middleware(CsrfMiddleware::class)->post('/{id}/rollback', fn(Request $request): Response => $servicesController()->rollbackService($request));
            });
    });