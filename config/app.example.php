<?php
declare(strict_types=1);

return [
    'app_name' => 'SecureReport',
    'app_env' => 'local',
    'timezone' => 'Asia/Jakarta',
    'force_https' => false,

    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'securereport',
        'user' => 'securereport_app',
        'pass' => 'GANTI_DENGAN_PASSWORD_KUAT',
        'charset' => 'utf8mb4',
    ],

    'security' => [
        'rate_limit_pepper' => 'GANTI_DENGAN_STRING_ACAK_64_KARAKTER',
        'session_idle_timeout' => 1800,
        'session_absolute_timeout' => 14400,
        'tracking_session_timeout' => 3600,
        'vigenere_key_length' => 64,
    ],

    'paths' => [
        'keys_dir' => dirname(__DIR__) . '/storage/keys',
        'attachments_dir' => dirname(__DIR__) . '/storage/attachments',
        'logs_dir' => dirname(__DIR__) . '/storage/logs',
    ],
];
