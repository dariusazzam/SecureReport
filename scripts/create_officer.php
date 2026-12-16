<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Skrip ini hanya dapat dijalankan melalui CLI.');
}

require_once dirname(__DIR__) . '/app/config_loader.php';
require_once dirname(__DIR__) . '/app/db.php';

$options = getopt('', ['username:', 'name:', 'password::']);

$username = isset($options['username']) ? trim((string) $options['username']) : '';
$fullName = isset($options['name']) ? trim((string) $options['name']) : '';
$password = isset($options['password']) ? (string) $options['password'] : '';

if ($username === '' || $fullName === '') {
    fwrite(STDERR, "Penggunaan: php scripts/create_officer.php --username=<user> --name=\"<Nama Lengkap>\" [--password=<sandi>]\n");
    exit(1);
}

if (preg_match('/^[a-zA-Z0-9_.-]{4,50}$/', $username) !== 1) {
    fwrite(STDERR, "Error: Username harus 4-50 karakter (huruf, angka, titik, garis bawah, atau hubung).\n");
    exit(1);
}

if ($password === '') {
    fwrite(STDOUT, 'Masukkan password petugas (minimal 10 karakter): ');
    $password = trim((string) fgets(STDIN));
}

if (strlen($password) < 10) {
    fwrite(STDERR, "Error: Password minimal 10 karakter.\n");
    exit(1);
}

try {
    $pdo = db_connection();

    $check = $pdo->prepare('SELECT id FROM officers WHERE username = :username LIMIT 1');
    $check->execute([':username' => $username]);
    if ($check->fetch()) {
        fwrite(STDERR, "Error: Username '{$username}' sudah terdaftar.\n");
        exit(1);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $insert = $pdo->prepare(
        'INSERT INTO officers (username, password_hash, full_name, is_active) VALUES (:username, :hash, :name, 1)'
    );
    $insert->execute([
        ':username' => $username,
        ':hash' => $hash,
        ':name' => $fullName,
    ]);

    fwrite(STDOUT, "Akun petugas '{$username}' ({$fullName}) berhasil dibuat.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Gagal membuat akun petugas: ' . $e->getMessage() . "\n");
    exit(1);
}
