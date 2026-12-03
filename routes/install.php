<?php

use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Routing\Router;

$factory = app()->viewFactory();

    // ------------------------------------------------------------------
    // Installation
    // ------------------------------------------------------------------
    $router->prefix('/install')
        ->withoutMiddleware([\Core\Middleware\MaintenanceModeMiddleware::class])
        ->group(function (Router $router) use ($factory) {
            $environment = app()->get(\Core\Config\Contracts\EnvironmentInterface::class);
            $session = app()->session();
            $hasher = app()->get(\Core\Security\Hasher::class);
            $storage = ROOT_DIR . '/storage/framework';

            $logger = app()->get(\Core\Logging\LoggerInterface::class);
            $credentials = new \App\Services\Installation\ConsoleCredentialsManager($environment, $logger);
            $throttle = new \App\Services\Installation\InstallationThrottle($storage . '/install_throttle.json', $logger);
            $lock = new \App\Services\Installation\InstallationLock($storage . '/install.lock');
            $access = new \App\Services\Installation\InstallationAccessManager($environment, $session, $credentials, $throttle);
            $auth = new \App\Controllers\InstallationAuthController($factory, $access, $session);
            $completionController = new \App\Controllers\InstallationCompletionController(
                $factory,
                $environment,
                $session,
                $lock,
                $logger,
            );

            // Non protégé par la session (mais refusé si non initialisé / déjà installé)
            $router->get('/login', fn() => $auth->loginView());
            $router->post('/login', fn(Request $r) => $auth->login($r));
            $router->post('/logout', fn(Request $r) => $auth->logout($r));
            $router->get('/complete', fn() => $completionController->view());
            $router->post('/complete/maintenance', fn(Request $r) => $completionController->chooseMaintenance($r));

            $document = static function (string $view) use ($factory, $environment): \Core\Http\Response {
                if ($environment->getBool('APP_INSTALLED', false)) {
                    throw new NotFoundHttpException();
                }

                return new \Core\Http\Response($factory->render($view, [
                    'documentationBase' => '/install/documentation',
                ]));
            };
            $router->get('/documentation', fn() => $document('documentation.index'));
            $router->get('/documentation/application', fn() => $document('documentation.application'));
            $router->get('/documentation/developpeur', fn() => $document('documentation.developpeur'));
            $router->get('/documentation/statistiques', fn() => $document('documentation.statistiques'));

            $router->middleware(function (Request $request, Closure $next) use ($access, $auth) {
                if (!$access->canAuthenticate()) {
                    throw new NotFoundHttpException;           // installé OU non initialisé
                }
                if (!$access->isAuthorized()) {
                    return $auth->redirect('/?stat=install');
                }
                return $next($request);
            })->group(function (Router $router) use ($factory, $environment, $session, $hasher, $lock) {
                $environment = app()->get(\Core\Config\Contracts\EnvironmentInterface::class);
                $session = app()->session();
                $hasher = app()->get(\Core\Security\Hasher::class);

                $installationController = new \App\Controllers\InstallationController(
                    $factory,
                    new \App\Services\Installation\InstallationService($environment),
                    new \App\Services\Installation\MailVerificationService($environment, $session, $hasher),
                    new \App\Services\Installation\AdminAccountService($hasher),
                    new \App\Services\Installation\AttemptsGuard($session),
                    $session,
                    $lock,
                );

                $router->get('', fn(Request $request) => $installationController->view());
                $router->post('/finish', fn(Request $request) => $installationController->finish($request));
                $router->post('/application', fn(Request $request) => $installationController->application($request));

                // --- database ---
                $router->prefix('/database')->group(function (Router $router) use ($installationController) {
                    $router->postGroup([
                        '/' => fn(Request $r) => $installationController->database($r),
                        '/migrate' => fn(Request $r) => $installationController->migrate($r),
                        '/seed' => fn(Request $r) => $installationController->seed($r),
                        '/clean' => fn(Request $r) => $installationController->clearDatabase($r),
                        '/clean-migration' => fn(Request $r) => $installationController->clearMigration($r),
                    ]);
                });

                // --- clean ---
                $router->prefix('/clean')->group(function (Router $router) use ($installationController) {
                    $router->postGroup([
                        '/database' => fn(Request $r) => $installationController->clearDatabase($r),
                        '/migration' => fn(Request $r) => $installationController->clearMigration($r),
                        '/seeders' => fn(Request $r) => $installationController->clearSeeders($r),
                    ]);
                    $router->post('/administrator', fn(Request $request) => $installationController->clearAdministrator($request));
                });

                // --- mail ---
                $router->prefix('/mail')->group(function (Router $router) use ($installationController) {
                    $router->postGroup([
                        '/' => fn(Request $r) => $installationController->mail($r),
                        '/resend-code' => fn(Request $r) => $installationController->resendMailVerificationCode($r),
                        '/change-vrification' => fn(Request $r) => $installationController->ChangeVerificationMail($r),
                        '/confirm' => fn(Request $r) => $installationController->confirmMail($r),
                    ]);
                });

                // --- websocket ---
                $router->prefix('/websocket')->group(function (Router $router) use ($installationController) {
                    $router->post('/', fn(Request $r) => $installationController->websocket($r));
                });

                // --- administrator ---
                $router->prefix('/administrator')->group(function (Router $router) use ($installationController) {
                    $router->postGroup([
                        '/create' => fn(Request $r) => $installationController->createAdministrator($r),
                        '/verify' => fn(Request $r) => $installationController->createAdminCredentials($r),
                    ]);
                    $router->post('/clean', fn(Request $request) => $installationController->clearAdministrator($request));
                });
            });
        });
