<?php
declare(strict_types=1);

function auth_current_officer(): ?array
{
    if (empty($_SESSION['officer_auth']) || !is_array($_SESSION['officer_auth'])) {
        return null;
    }

    $auth = $_SESSION['officer_auth'];
    $now = time();
    $idleTimeout = (int) app_config('security.session_idle_timeout', 1800);
    $absTimeout = (int) app_config('security.session_absolute_timeout', 14400);

    $loginAt = (int) ($auth['login_at'] ?? 0);
    $lastActivity = (int) ($auth['last_activity'] ?? 0);

    if ($loginAt <= 0 || $lastActivity <= 0) {
        auth_clear_session_data();
        return null;
    }

    if (($now - $lastActivity) > $idleTimeout || ($now - $loginAt) > $absTimeout) {
        auth_clear_session_data();
        $_SESSION['_auth_expired'] = true;
        return null;
    }

    $_SESSION['officer_auth']['last_activity'] = $now;

    return [
        'id' => (int) $auth['id'],
        'username' => (string) $auth['username'],
        'full_name' => (string) $auth['full_name'],
    ];
}

function auth_require_officer(): array
{
    $officer = auth_current_officer();
    if ($officer !== null) {
        return $officer;
    }

    $expired = !empty($_SESSION['_auth_expired']);
    unset($_SESSION['_auth_expired']);

    $target = $expired ? '/petugas/login.php?expired=1' : '/petugas/login.php';
    header('Location: ' . $target, true, 303);
    exit;
}

function auth_attempt_login(PDO $pdo, string $username, string $password): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, username, password_hash, full_name, is_active
         FROM officers
         WHERE username = :username
         LIMIT 1'
    );
    $stmt->execute([':username' => $username]);
    $row = $stmt->fetch();

    if (!$row || (int) $row['is_active'] !== 1) {
        
        password_verify($password, '$2y$10$usesomesillystringforsalt$abcdefghijklmnopqrstuu');
        return null;
    }

    if (!password_verify($password, (string) $row['password_hash'])) {
        return null;
    }

    
    session_regenerate_id(true);

    
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    unset($_SESSION['_auth_expired']);

    $now = time();
    $_SESSION['officer_auth'] = [
        'id' => (int) $row['id'],
        'username' => (string) $row['username'],
        'full_name' => (string) $row['full_name'],
        'login_at' => $now,
        'last_activity' => $now,
    ];

    $update = $pdo->prepare('UPDATE officers SET last_login_at = NOW() WHERE id = :id');
    $update->execute([':id' => $row['id']]);

    return [
        'id' => (int) $row['id'],
        'username' => (string) $row['username'],
        'full_name' => (string) $row['full_name'],
    ];
}

function auth_clear_session_data(): void
{
    unset($_SESSION['officer_auth']);
}

function auth_logout(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?: '',
                'secure' => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]
        );
    }

    session_destroy();
}

function tracking_session_set(int $reportId, string $reportCode): void
{
    session_regenerate_id(true);
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

    $ttl = (int) app_config('security.tracking_session_timeout', 3600);
    $now = time();

    $_SESSION['tracking_auth'] = [
        'report_id' => $reportId,
        'report_code' => $reportCode,
        'expires_at' => $now + $ttl,
    ];
}

function tracking_session_get(): ?array
{
    if (empty($_SESSION['tracking_auth']) || !is_array($_SESSION['tracking_auth'])) {
        return null;
    }

    $data = $_SESSION['tracking_auth'];
    $expiresAt = (int) ($data['expires_at'] ?? 0);
    if ($expiresAt <= time() || empty($data['report_id'])) {
        unset($_SESSION['tracking_auth']);
        return null;
    }

    
    $ttl = (int) app_config('security.tracking_session_timeout', 3600);
    $_SESSION['tracking_auth']['expires_at'] = time() + $ttl;

    return [
        'report_id' => (int) $data['report_id'],
        'report_code' => (string) ($data['report_code'] ?? ''),
        'expires_at' => (int) $_SESSION['tracking_auth']['expires_at'],
    ];
}

function tracking_session_clear(): void
{
    unset($_SESSION['tracking_auth']);
}
