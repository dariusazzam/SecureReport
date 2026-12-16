<?php
declare(strict_types=1);

function app_config(?string $key = null, mixed $default = null): mixed
{
    static $config = null;

    if ($config === null) {
        $configPath = dirname(__DIR__) . '/config/app.php';
        if (!is_file($configPath) || !is_readable($configPath)) {
            throw new RuntimeException('File konfigurasi aplikasi belum tersedia.');
        }

        $loaded = require $configPath;
        if (!is_array($loaded)) {
            throw new RuntimeException('Format konfigurasi aplikasi tidak valid.');
        }

        $config = $loaded;
    }

    if ($key === null) {
        return $config;
    }

    $segments = explode('.', $key);
    $value = $config;

    foreach ($segments as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }

    return $value;
}
