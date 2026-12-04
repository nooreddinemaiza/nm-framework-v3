<?php

use App\Models\User;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Routing\Router;
use Core\Support\Asset\AssetManager;

$factory = app()->viewFactory();

// ------------------------------------------------------------------
// Accueil public
// ------------------------------------------------------------------
$router->get('/', function () use ($factory) {
    $factory->share('public_view_theme_v2', false);

    return $factory->render('home', [
        'appInstalled' => app()->environment()->getBool('APP_INSTALLED', false),
    ]);
});
$router->get(
    '/documentation/installation',
    fn(): \Core\Http\Response => new \Core\Http\Response($factory->render('installation'))
);

// ------------------------------------------------------------------
// Choix de la langue
// ------------------------------------------------------------------
$router->post('/locale', [\App\Controllers\LocaleController::class, 'update']);

// ------------------------------------------------------------------
// Assets publics
// ------------------------------------------------------------------
$router->withoutMiddleware([
    \Core\Middleware\MaintenanceModeMiddleware::class,
    \Core\Middleware\HttpsOnlyMiddleware::class,
])->get('/favicon.ico', function (Request $request) {
    $filename = 'favicon.ico';
    $label = "image";
    /** @var AssetManager $assetManager */
    $assetManager = app()->get(AssetManager::class);
    return $assetManager->respond($request, $label, $filename);
});

$router->withoutMiddleware([
    \Core\Middleware\MaintenanceModeMiddleware::class,
    \Core\Middleware\HttpsOnlyMiddleware::class,
])
    ->prefix('/assets/')
    ->middleware('throttle:300')
    ->group(function (Router $router) {
        /** @var AssetManager $assetManager */
        $assetManager = app()->get(AssetManager::class);
        $router->get('{label}/{filename}', function (Request $request, string $label, string $filename) use ($assetManager) {
            return $assetManager->respond($request, $label, $filename);
        });
        $router->get('{label}/{sublabel}/{filename}', function (Request $request, string $label, string $sublabel, string $filename) use ($assetManager) {
            $files = app()->files();
            $asset_label = "{$label}_{$sublabel}";
            if (!$files->hasPath($asset_label)) {
                $files->setPath($asset_label, "public/assets/$label/$sublabel");
            }
            return $assetManager->respond($request, $asset_label, $filename);
        });
    });

// ------------------------------------------------------------------
// Documentation publique
// ------------------------------------------------------------------
$router->prefix('/documentation')->group(function (Router $router) use ($factory) {
    $document = static function (string $view) use ($factory): \Core\Http\Response {
        if (!app()->environment()->getBool('APP_INSTALLED', false)) {
            throw new NotFoundHttpException();
        }
        $userId = app()->session()->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
            throw new NotFoundHttpException();
        }
        return new \Core\Http\Response($factory->render($view, [
            'documentationBase' => '/documentation',
        ]));
    };
    $router->get('', fn() => $document('documentation.index'));
    $router->get('/application', fn() => $document('documentation.application'));
    $router->get('/developpeur', fn() => $document('documentation.developpeur'));
    $router->get('/statistiques', fn() => $document('documentation.statistiques'));
});

