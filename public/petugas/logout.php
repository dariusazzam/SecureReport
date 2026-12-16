<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
app_send_security_headers(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    app_abort(405, 'Metode Tidak Diizinkan', 'Permintaan keluar harus dikirim melalui formulir yang sah.');
}

if (!csrf_verify(input_string($_POST, '_csrf_token', false))) {
    app_abort(403, 'Akses Ditolak', 'Token keamanan sesi tidak valid.');
}

auth_logout();
header('Location: /petugas/login.php?logged_out=1', true, 303);
exit;
