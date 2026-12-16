<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit;
}

$rawId = input_string($_GET, 'id');
$attId = ($rawId !== null)
    ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if ($attId === false) {
    http_response_code(404);
    exit;
}

$officer = auth_current_officer();
$trackingAuth = tracking_session_get();

if ($officer === null && $trackingAuth === null) {
    http_response_code(403);
    exit;
}

try {
    $pdo = db_connection();
    $att = attachment_find_authorized($pdo, (int) $attId, $officer, $trackingAuth);
    if ($att === null) {
        http_response_code(403);
        exit;
    }

    $filePath = attachment_file_path($att['stored_filename']);
    if (!is_file($filePath) || !is_readable($filePath)) {
        http_response_code(404);
        exit;
    }

    header('Content-Type: ' . $att['mime_type']);
    header('Content-Length: ' . (string) filesize($filePath));
    header('Content-Disposition: inline; filename="lampiran-' . (int) $att['id'] . '"');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    readfile($filePath);
    exit;
} catch (Throwable $e) {
    app_log_error('serve_attachment', $e);
    http_response_code(500);
    exit;
}
