<?php
declare(strict_types=1);

function csrf_token(): string
{
    if (
        empty($_SESSION['_csrf_token']) ||
        !is_string($_SESSION['_csrf_token']) ||
        strlen($_SESSION['_csrf_token']) !== 64
    ) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(?string $submittedToken): bool
{
    if (!is_string($submittedToken) || $submittedToken === '') {
        return false;
    }

    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        return false;
    }

    return hash_equals($_SESSION['_csrf_token'], $submittedToken);
}

function submit_nonce_create(): string
{
    $nonce = bin2hex(random_bytes(16));

    if (!isset($_SESSION['_submit_nonces']) || !is_array($_SESSION['_submit_nonces'])) {
        $_SESSION['_submit_nonces'] = [];
    }

    $_SESSION['_submit_nonces'][$nonce] = time();

    
    if (count($_SESSION['_submit_nonces']) > 5) {
        asort($_SESSION['_submit_nonces']);
        $_SESSION['_submit_nonces'] = array_slice($_SESSION['_submit_nonces'], -5, 5, true);
    }

    return $nonce;
}

function submit_nonce_consume(?string $nonce): bool
{
    if (!is_string($nonce) || $nonce === '' || !isset($_SESSION['_submit_nonces'][$nonce])) {
        return false;
    }

    $createdAt = (int) $_SESSION['_submit_nonces'][$nonce];
    unset($_SESSION['_submit_nonces'][$nonce]);

    
    return (time() - $createdAt) <= 7200;
}
