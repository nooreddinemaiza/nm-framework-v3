<?php

use Core\Security\Encrypter;

$config = require ROOT_DIR . 'config/config.php';
if ($config['MAINTENANCE']['MAINTENANCE_ON']) {
    $config['MAINTENANCE']['MAINTENANCE_MESSAGE'] = 'Application en maintenance, merci de revenir plus tard.';
    $config['MAINTENANCE']['MAINTENANCE_RETRY'] = 60;
    $config['MAINTENANCE']['MAINTENANCE_SECRET'] = Encrypter::generateKey();
    $config['MAINTENANCE']['MAINTENANCE_allowed'] = [];
    $config['MAINTENANCE']['MAINTENANCE_except'] = [];
}
return $config;
