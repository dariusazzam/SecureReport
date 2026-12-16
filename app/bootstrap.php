<?php
declare(strict_types=1);

require_once __DIR__ . '/config_loader.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security/escape.php';
require_once __DIR__ . '/security/csrf.php';
require_once __DIR__ . '/security/validator.php';
require_once __DIR__ . '/security/rate_limit.php';
require_once __DIR__ . '/security/auth.php';
require_once __DIR__ . '/crypto/vigenere.php';
require_once __DIR__ . '/crypto/key_store.php';
require_once __DIR__ . '/services/attachment_service.php';
require_once __DIR__ . '/services/report_service.php';

date_default_timezone_set((string) app_config('timezone', 'Asia/Jakarta'));

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

function app_is_https(): bool
{
    if (app_config('force_https', false) === true) {
        return true;
    }

    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    return isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443;
}

function app_log_error(string $context, Throwable $e): void
{
    $logsDir = (string) app_config('paths.logs_dir', dirname(__DIR__) . '/storage/logs');
    if (!is_dir($logsDir)) {
        @mkdir($logsDir, 0750, true);
    }

    $logFile = rtrim($logsDir, '/\\') . '/app.log';
    $line = sprintf(
        "[%s] [%s] %s: %s\n",
        date('Y-m-d H:i:s'),
        $context,
        get_class($e),
        $e->getMessage()
    );
    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

function app_send_security_headers(bool $noStore = false): void
{
    if (headers_sent()) {
        return;
    }

    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
    header(
        "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; " .
        "img-src 'self' data:; font-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self';"
    );

    if ($noStore) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

function app_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('SECUREREPORT_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => app_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function app_abort(int $statusCode, string $title, string $message): never
{
    http_response_code($statusCode);
    $pageTitle = $title;
    $errorCode = $statusCode;
    $errorTitle = $title;
    $errorMessage = $message;
    $activeNav = '';
    $isOfficerArea = false;

    require __DIR__ . '/views/errors/error.php';
    exit;
}

app_start_session();
