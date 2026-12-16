<?php
declare(strict_types=1);

function rate_limit_identifier(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    if (!is_string($ip) || $ip === '') {
        $ip = '127.0.0.1';
    }

    $pepper = (string) app_config('security.rate_limit_pepper', 'securereport-local-pepper');
    return hash_hmac('sha256', $ip, $pepper);
}

function rate_limit_check(PDO $pdo, string $scope, int $maxAttempts, int $windowSeconds): array
{
    $identifier = rate_limit_identifier();
    $now = new DateTimeImmutable('now');

    
    if (random_int(1, 50) === 1) {
        $cutoff = $now->modify('-24 hours')->format('Y-m-d H:i:s');
        $cleanup = $pdo->prepare('DELETE FROM rate_limits WHERE window_start < :cutoff');
        $cleanup->execute([':cutoff' => $cutoff]);
    }

    $stmt = $pdo->prepare(
        'SELECT attempts, window_start, blocked_until
         FROM rate_limits
         WHERE scope = :scope AND identifier_hash = :identifier
         LIMIT 1'
    );
    $stmt->execute([
        ':scope' => $scope,
        ':identifier' => $identifier,
    ]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['allowed' => true, 'retry_after' => 0];
    }

    if (!empty($row['blocked_until'])) {
        $blockedUntil = new DateTimeImmutable((string) $row['blocked_until']);
        if ($blockedUntil > $now) {
            return [
                'allowed' => false,
                'retry_after' => max(1, $blockedUntil->getTimestamp() - $now->getTimestamp()),
            ];
        }
    }

    $windowStart = new DateTimeImmutable((string) $row['window_start']);
    if (($now->getTimestamp() - $windowStart->getTimestamp()) >= $windowSeconds) {
        return ['allowed' => true, 'retry_after' => 0];
    }

    if ((int) $row['attempts'] >= $maxAttempts) {
        $remaining = max(1, ($windowStart->getTimestamp() + $windowSeconds) - $now->getTimestamp());
        return ['allowed' => false, 'retry_after' => $remaining];
    }

    return ['allowed' => true, 'retry_after' => 0];
}

function rate_limit_hit(PDO $pdo, string $scope, int $maxAttempts, int $windowSeconds, int $blockSeconds): void
{
    $identifier = rate_limit_identifier();
    $now = new DateTimeImmutable('now');
    $nowStr = $now->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare(
        'SELECT id, attempts, window_start
         FROM rate_limits
         WHERE scope = :scope AND identifier_hash = :identifier
         LIMIT 1'
    );
    $stmt->execute([
        ':scope' => $scope,
        ':identifier' => $identifier,
    ]);
    $row = $stmt->fetch();

    if (!$row) {
        $blockedUntil = $maxAttempts <= 1
            ? $now->modify('+' . $blockSeconds . ' seconds')->format('Y-m-d H:i:s')
            : null;
        $insert = $pdo->prepare(
            'INSERT INTO rate_limits (scope, identifier_hash, attempts, window_start, blocked_until)
             VALUES (:scope, :identifier, 1, :window_start, :blocked_until)'
        );
        $insert->execute([
            ':scope' => $scope,
            ':identifier' => $identifier,
            ':window_start' => $nowStr,
            ':blocked_until' => $blockedUntil,
        ]);
        return;
    }

    $windowStart = new DateTimeImmutable((string) $row['window_start']);
    $isExpiredWindow = ($now->getTimestamp() - $windowStart->getTimestamp()) >= $windowSeconds;

    if ($isExpiredWindow) {
        $update = $pdo->prepare(
            'UPDATE rate_limits
             SET attempts = 1, window_start = :window_start, blocked_until = NULL
             WHERE id = :id'
        );
        $update->execute([
            ':window_start' => $nowStr,
            ':id' => $row['id'],
        ]);
        return;
    }

    $nextAttempts = (int) $row['attempts'] + 1;
    $blockedUntil = $nextAttempts >= $maxAttempts
        ? $now->modify('+' . $blockSeconds . ' seconds')->format('Y-m-d H:i:s')
        : null;

    $update = $pdo->prepare(
        'UPDATE rate_limits
         SET attempts = :attempts, blocked_until = :blocked_until
         WHERE id = :id'
    );
    $update->execute([
        ':attempts' => $nextAttempts,
        ':blocked_until' => $blockedUntil,
        ':id' => $row['id'],
    ]);
}

function rate_limit_reset(PDO $pdo, string $scope): void
{
    $stmt = $pdo->prepare(
        'DELETE FROM rate_limits WHERE scope = :scope AND identifier_hash = :identifier'
    );
    $stmt->execute([
        ':scope' => $scope,
        ':identifier' => rate_limit_identifier(),
    ]);
}
