<?php

declare(strict_types=1);

use Core\Autoload\AutoloaderRegistry;
use Core\Autoload\ComposerAutoloaderBridge;
use Core\Autoload\Psr4Autoloader;

/**
 * Point d'entrée d'autoload du framework — à requérir à la place de vendor/autoload.php.
 *
 * Les classes de Core\Autoload sont elles-mêmes le mécanisme d'autoload : elles doivent
 * donc être chargées "à la main" ici (c'est le seul endroit du framework où on fait ça,
 * exactement comme Composer require lui-même ClassLoader.php avant de pouvoir l'utiliser).
 */


require 'AutoloaderInterface.php';
require 'Psr4Autoloader.php';
require 'ClassMapAutoloader.php';
require 'ComposerAutoloaderBridge.php';
require 'AutoloaderRegistry.php';

define("ROOT_DIR", (dirname(__DIR__, 3) . DIRECTORY_SEPARATOR));


$registry = new AutoloaderRegistry();

// Cœur du framework, toujours présent, zéro dépendance.
$core = new Psr4Autoloader();
$core->addNamespace('Core\\', ROOT_DIR . 'src/Core');
$registry->add($core);

// Code applicatif du projet.
$app = new Psr4Autoloader();
$app->addNamespace('App\\', ROOT_DIR . 'src/App');
$registry->add($app);

// Pont Composer enregistré EN DERNIER : si vendor/autoload.php existe, les packages
// installés deviennent utilisables ; sinon le framework démarre quand même normalement.
$registry->add(new ComposerAutoloaderBridge(ROOT_DIR . 'vendor/autoload.php'));

$registry->registerAll();

require ROOT_DIR . '/src/Core/Application/functions.php';

return [$registry];
