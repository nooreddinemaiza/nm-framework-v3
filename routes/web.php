<?php

$router->group([], app()->files()->getPath('routes', 'install.php'));
$router->group([], app()->files()->getPath('routes', 'public.php'));
$router->group([], app()->files()->getPath('routes', 'application.php'));
$router->group([], app()->files()->getPath('routes', 'api.php'));
