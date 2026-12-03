<?php

declare(strict_types=1);

use Core\Logging\LogLevel;
use Core\Security\Encrypter;
// 'iscefkntjfxzkemz';
return [
    'debug' => true,
    'APP' => [
        'APP_NAME' => 'NM-FRAEWORK-V3',
        'APP_ENV' => 'local',
        'APP_URL' => '',
        'APP_CURRENCY' => 'MAD',
    ],

    // Logging
    'LOG' => [
        'LOG_LEVEL' => LogLevel::Debug,
        'LOG_CHANNEL' => 'daily',
        'LOG_PATH' => ROOT_DIR . 'storage/logs/app.log',
    ],
    // MAINTENANCE
    'MAINTENANCE' => [
        'MAINTENANCE_ON' => false,
        'MAINTENANCE_MESSAGE' => 'Application en maintenance, merci de revenir plus tard.',
        'MAINTENANCE_RETRY' => 60,
        'MAINTENANCE_SECRET' => Encrypter::generateKey(),
        'MAINTENANCE_allowed' => [],
        'MAINTENANCE_except' => [],
    ],

    // Cache
    'CACHE' => [
        'CACHE_DRIVER' => 'file',
        'CACHE_PREFIX' => 'app_cache'
    ],

    // Session
    'SESSION' => [
        'SESSION_DRIVER' => 'file',
        'SESSION_LIFETIME' => '120',
    ],

    // SMTP_GENERIC
    'SMTP_GENERIC' => [
        'SMTP_HOST' => 'smtp.mon-fournisseur.com',
        'SMTP_PORT' => '587',
        'SMTP_ENCRYPTION' => 'tls', # none | tls | ssl
        'SMTP_AUTH' => 'plain', # none | plain | login | xoauth2
        'SMTP_USERNAME' => 'contact@monsite.com',
        'SMTP_PASSWORD' => 'xxxxxxxxxxxxxxxx',
    ],
    // SMTP_OUTLOOK
    'SMTP_OUTLOOK' => [
        'MS_TENANT_ID' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
        'MS_CLIENT_ID' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
        'MS_CLIENT_SECRET' => 'xxxxxxxxxxxxxxxxxxxxxxxx',
        'MS_REFRESH_TOKEN' => 'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'OUTLOOK_USERNAME' => 'contact@monsite.com',
    ],
    # --- Driver par défaut -----------------------------------------------------
    'MAILER' => [
        'MAIL_ON' => false,
        'MAIL_DRIVER' => 'smtp-gmail-oauth2',
    ],   # sendmail | log | array | smtp-gmail | smtp-gmail-oauth2 | smtp-outlook-oauth2 | smtp-custom

    # --- Gmail : mot de passe d'application (driver smtp-gmail) ---------------
    'SMTP_GMAIL' => [
        'GMAIL_USERNAME' => 'contact@monsite.com',
        'GMAIL_APP_PASSWORD' => 'xxxx xxxx xxxx xxxx'
    ],

    # --- Gmail : OAuth2 (driver smtp-gmail-oauth2) -----------------------------
    'SMTP_GMAIL_OAUTH2' => [
        'GOOGLE_CLIENT_ID' => 'xxxxxxxxxx.apps.googleusercontent.com',
        'GOOGLE_CLIENT_SECRET' => 'xxxxxxxxxxxxxxxxxxxxxxxx',
        'GOOGLE_REFRESH_TOKEN' => '1'
    ],

    // Database
    'DATABASE' => [
        'DB_ON' => false,
        'DB_DRIVER' => 'mysql',
        'DB_HOST' => 'localhost',
        'DB_PORT' => '3306',
        'DB_DATABASE' => 'database',
        'DB_USERNAME' => 'root',
        'DB_PASSWORD' => 'null',
        'DB_CHARSET' => 'utf8mb4',
    ],

    // Inventory
    'inventory' => [
        'enabled' => true,
        'multi_warehouse' => false,
        'quantity_scale' => 6,
        'allow_backdating' => false,
        'concurrent_movement_mode' => 'snapshot_adjust',
        'transaction_mode' => 'join',
    ],

];
