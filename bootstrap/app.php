<?php

use App\Events\ActivityLogSubscriber;
use Core\Bootstrap\DatabaseBootstrapper;
use Core\Middleware\AccessMiddleware;
use Core\Middleware\ThrottleMiddleware;
use Core\Routing\Router;

require __DIR__ . '/../src/Core/Autoload/Autoload.php';

$registryConfigPath = ROOT_DIR . 'config/service_registry.php';
$registryConfig = is_file($registryConfigPath) ? require $registryConfigPath : [];
if (!is_array($registryConfig)) {
    throw new RuntimeException('La configuration config/service_registry.php doit retourner un tableau.');
}

$application = new \App\Application(
    basePath: ROOT_DIR,
    config: ['service' => ['registry' => $registryConfig]],
);
$application->call(new DatabaseBootstrapper());
$application->call(new \Core\Bootstrap\ServiceRegistryBootstrapper());
$timezone = app()->env('APP_TIMEZONE', 'UTC');
if (is_string($timezone) && in_array($timezone, timezone_identifiers_list(), true)) {
    date_default_timezone_set($timezone);
}

$files = app()->files();
if (!$files->hasPath('routes')) {
    $files->setPath('routes', 'routes');
}

/**
 * @var \Core\Events\EventDispatcher $dispatcher
 */
$dispatcher = app()->dispatcher();
$dispatcher->subscribe(new ActivityLogSubscriber());

$factory = app()->viewFactory();
$factory->finder()->addPath((function () {
    $files = app()->files();
    if (!$files->hasPath('public_views')) {
        $files->setPath(
            'public_views',
            'storage/templates/views/public'
        );
    }
    return $files->getDirectoryPath('public_views');
})());

$factory->share('appName', (string) app()->env('APP_NAME', 'NM Framwork'));
$factory->share('version', \Core\Application\Application::VERSION);
$factory->share('URL', (string) app()->env('APP_URL', '/'));
$factory->share('public_view_theme_v2', \App\View\PublicViewContext::usesRevue());
app()->exceptionHandler()->setViewFactory($factory);

$router = app()->router();
$router->prependGlobalMiddleware(\Core\Middleware\TranslationMiddleware::class);
$router->aliasMiddleware('throttle', ThrottleMiddleware::class);
$router->aliasMiddleware('throthle', ThrottleMiddleware::class);
$router->aliasMiddleware('access', AccessMiddleware::class);
app()->bootstrapper('crud', new \App\Database\CrudBootstrapper());
app()->bootstrapper('stats', new \App\Database\StatsBootstrapper());

$cacheEnabled = app()->environment()->getBool('APP_CACHE', app()->config('env') === 'production');
$routeCachePath = $files->getPath('cache', 'routes.php');
app()->routes(function (Router $router) use ($files, $cacheEnabled, $routeCachePath): void {
    if ($cacheEnabled && $router->loadCachedRoutes($routeCachePath)) {
        return;
    }

    $router->group([], $files->getPath('routes', 'web.php'));

    if (!$cacheEnabled) {
        return;
    }

    $problems = [];
    foreach ([...$router->getRoutes()->all(), ...$router->getRoutes()->getFallbacks()] as $route) {
        array_push($problems, ...$route->getCacheProblems());
    }

    if ($problems !== []) {
        app()->logger()->warning('Cache des routes non genere : certaines routes ne sont pas exportables.', [
            'count' => count($problems),
            'first_problem' => $problems[0],
        ]);
        return;
    }

    $router->cacheRoutes($routeCachePath);
});
