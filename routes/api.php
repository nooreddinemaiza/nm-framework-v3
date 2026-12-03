<?php

use App\Controllers\Api\ServicesController;
use App\Middleware\DbOnMiddleware;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\AuthMiddleware;
use Core\Middleware\CsrfMiddleware;
use Core\Routing\Router;
use Core\Services\Registry\CatalogManager;
use Core\Services\Registry\IndependentServiceManager;
use Core\Services\Registry\ServicePackageInstaller;
use Core\Services\Registry\IndependentServiceMigrationManager;

// ------------------------------------------------------------------
// API Routes
// ------------------------------------------------------------------
// $router->prefix('api')
//     ->middleware(AuthMiddleware::class)
//     ->group(function (Router $router) {

//         // ------------------------------------------------------------------
//         // Services Registry API
//         // ------------------------------------------------------------------


//         // ------------------------------------------------------------------
//         // Other API routes can be added here
//         // ------------------------------------------------------------------
//     });