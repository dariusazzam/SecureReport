<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Skrip ini hanya dapat dijalankan melalui CLI.');
}

$rootDir = dirname(__DIR__);
$options = getopt('', [
    'non-interactive',
    'db-host:',
    'db-port:',
    'db-name:',
    'db-user:',
    'db-pass::',
    'officer-user:',
    'officer-name:',
    'officer-pass:',
]);
$nonInteractive = isset($options['non-interactive']);

function prompt_line(string $label, string $default = '', bool $allowEmpty = true): string
{
    $suffix = $default !== '' ? " [{$default}]" : '';
    fwrite(STDOUT, $label . $suffix . ': ');
    $input = trim((string) fgets(STDIN));
    if ($input === '' && $default !== '') {
        return $default;
    }
    if ($input === '' && !$allowEmpty) {
        fwrite(STDOUT, "Input tidak boleh kosong.\n");
        return prompt_line($label, $default, $allowEmpty);
    }
    return $input;
}

fwrite(STDOUT, "=== SecureReport v1.0 Setup ===\n");
fwrite(STDOUT, "Lokasi proyek: {$rootDir}\n\n");

fwrite(STDOUT, "[1/6] Memeriksa PHP & ekstensi...\n");
if (version_compare(PHP_VERSION, '8.1.0', '<')) {
    fwrite(STDERR, 'Error: Membutuhkan PHP >= 8.1. Versi terdeteksi: ' . PHP_VERSION . "\n");
    exit(1);
}
$requiredExts = ['pdo_mysql', 'mbstring', 'gd', 'fileinfo', 'json', 'openssl'];
$missingExts = [];
foreach ($requiredExts as $ext) {
    if (!extension_loaded($ext)) {
        $missingExts[] = $ext;
    }
}
if (!empty($missingExts)) {
    fwrite(STDERR, 'Error: Ekstensi PHP berikut belum aktif di php.ini: ' . implode(', ', $missingExts) . "\n");
    exit(1);
}
fwrite(STDOUT, '  PHP ' . PHP_VERSION . " dan seluruh ekstensi yang diperlukan aktif.\n");

fwrite(STDOUT, "[2/6] Menyiapkan direktori penyimpanan...\n");
foreach (['storage/keys', 'storage/attachments', 'storage/logs'] as $relDir) {
    $fullDir = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relDir);
    if (!is_dir($fullDir) && !mkdir($fullDir, 0750, true) && !is_dir($fullDir)) {
        fwrite(STDERR, "Error: Gagal membuat direktori {$relDir}\n");
        exit(1);
    }
}
fwrite(STDOUT, "  Direktori storage/keys, storage/attachments, dan storage/logs siap.\n");

fwrite(STDOUT, "[3/6] Mengonfigurasi koneksi MySQL...\n");
$configPath = $rootDir . '/config/app.php';
$examplePath = $rootDir . '/config/app.example.php';

$dbHost = (string) ($options['db-host'] ?? ($nonInteractive ? '127.0.0.1' : prompt_line('Host MySQL', '127.0.0.1')));
$dbPort = (int) ($options['db-port'] ?? ($nonInteractive ? 3306 : prompt_line('Port MySQL', '3306')));
$dbName = (string) ($options['db-name'] ?? ($nonInteractive ? 'securereport' : prompt_line('Nama database', 'securereport')));
$dbUser = (string) ($options['db-user'] ?? ($nonInteractive ? 'root' : prompt_line('Username MySQL (untuk setup schema)', 'root')));
$dbPass = array_key_exists('db-pass', $options)
    ? (string) $options['db-pass']
    : ($nonInteractive ? '' : prompt_line('Password MySQL (kosongkan jika tanpa password)', ''));

if (preg_match('/^[a-zA-Z0-9_]{1,64}$/', $dbName) !== 1) {
    fwrite(STDERR, "Error: Nama database hanya boleh berisi huruf, angka, dan garis bawah.\n");
    exit(1);
}

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};port={$dbPort};charset=utf8mb4",
        $dbUser,
        $dbPass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    fwrite(STDOUT, "  Koneksi ke MySQL berhasil.\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Error: Gagal terhubung ke MySQL ({$e->getMessage()}).\n");
    fwrite(STDERR, "Solusi: Pastikan layanan MySQL di Laragon sudah dijalankan.\n");
    exit(1);
}

fwrite(STDOUT, "[4/6] Menyiapkan database `{$dbName}` dan tabel...\n");
$schemaFile = $rootDir . '/database/schema.sql';
$schemaSql = file_get_contents($schemaFile);
if ($schemaSql === false) {
    fwrite(STDERR, "Error: File database/schema.sql tidak ditemukan.\n");
    exit(1);
}
$schemaSql = str_replace('`securereport`', "`{$dbName}`", $schemaSql);
$pdo->exec($schemaSql);
fwrite(STDOUT, "  Database dan struktur tabel v1.0 siap.\n");

fwrite(STDOUT, "[5/6] Menyiapkan konfigurasi config/app.php...\n");
$writeConfig = true;
if (is_file($configPath) && !$nonInteractive) {
    $ans = strtolower(prompt_line('File config/app.php sudah ada. Timpa konfigurasi? (y/n)', 'n'));
    $writeConfig = ($ans === 'y' || $ans === 'ya');
}

if ($writeConfig) {
    $pepper = bin2hex(random_bytes(32));
    $tpl = file_get_contents($examplePath);
    if ($tpl === false) {
        fwrite(STDERR, "Error: config/app.example.php tidak ditemukan.\n");
        exit(1);
    }

    $cfgContent = str_replace(
        [
            "'host' => '127.0.0.1'",
            "'port' => 3306",
            "'name' => 'securereport'",
            "'user' => 'securereport_app'",
            "'pass' => 'GANTI_DENGAN_PASSWORD_KUAT'",
            "'rate_limit_pepper' => 'GANTI_DENGAN_STRING_ACAK_64_KARAKTER'",
        ],
        [
            "'host' => " . var_export($dbHost, true),
            "'port' => " . $dbPort,
            "'name' => " . var_export($dbName, true),
            "'user' => " . var_export($dbUser, true),
            "'pass' => " . var_export($dbPass, true),
            "'rate_limit_pepper' => " . var_export($pepper, true),
        ],
        $tpl
    );
    file_put_contents($configPath, $cfgContent);
    fwrite(STDOUT, "  File config/app.php berhasil dibuat dengan secret lokal acak.\n");
} else {
    fwrite(STDOUT, "  File config/app.php dipertahankan.\n");
}

fwrite(STDOUT, "[6/6] Pemeriksaan akun petugas...\n");
$pdoDb = new PDO(
    "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4",
    $dbUser,
    $dbPass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$existingOfficers = (int) $pdoDb->query('SELECT COUNT(*) FROM officers')->fetchColumn();

$createOfficer = false;
if ($nonInteractive && isset($options['officer-user'], $options['officer-pass'])) {
    $createOfficer = true;
} elseif (!$nonInteractive) {
    $defaultChoice = $existingOfficers === 0 ? 'y' : 'n';
    $ans = strtolower(prompt_line("Terdapat {$existingOfficers} akun petugas. Buat akun petugas baru? (y/n)", $defaultChoice));
    $createOfficer = ($ans === 'y' || $ans === 'ya');
}

if ($createOfficer) {
    $oUser = (string) ($options['officer-user'] ?? prompt_line('Username petugas (4-50 karakter alfanumerik)', 'petugas1', false));
    $oName = (string) ($options['officer-name'] ?? prompt_line('Nama tampilan petugas', 'Petugas Kemahasiswaan', false));
    $oPass = (string) ($options['officer-pass'] ?? prompt_line('Password petugas (minimal 10 karakter)', '', false));

    if (preg_match('/^[a-zA-Z0-9_.-]{4,50}$/', $oUser) !== 1) {
        fwrite(STDERR, "Error: Format username petugas tidak valid.\n");
        exit(1);
    }
    if (strlen($oPass) < 10) {
        fwrite(STDERR, "Error: Password petugas minimal 10 karakter.\n");
        exit(1);
    }

    $chk = $pdoDb->prepare('SELECT id FROM officers WHERE username = :u LIMIT 1');
    $chk->execute([':u' => $oUser]);
    if ($chk->fetch()) {
        fwrite(STDOUT, "  Akun '{$oUser}' sudah ada, tidak ditimpa.\n");
    } else {
        $ins = $pdoDb->prepare(
            'INSERT INTO officers (username, password_hash, full_name, is_active) VALUES (:u, :h, :n, 1)'
        );
        $ins->execute([
            ':u' => $oUser,
            ':h' => password_hash($oPass, PASSWORD_DEFAULT),
            ':n' => $oName,
        ]);
        fwrite(STDOUT, "  Akun petugas '{$oUser}' berhasil dibuat.\n");
    }
}

fwrite(STDOUT, "\nSetup SecureReport v1.0 selesai! Jalankan start.bat untuk memulai server lokal.\n");
exit(0);
