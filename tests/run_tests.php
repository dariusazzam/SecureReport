<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/config_loader.php';
require_once $rootDir . '/app/security/escape.php';
require_once $rootDir . '/app/security/csrf.php';
require_once $rootDir . '/app/security/validator.php';
require_once $rootDir . '/app/security/rate_limit.php';
require_once $rootDir . '/app/crypto/vigenere.php';
require_once $rootDir . '/app/crypto/key_store.php';
require_once $rootDir . '/app/services/attachment_service.php';
require_once $rootDir . '/app/services/report_service.php';

$cfg = app_config();
$testDbName = 'securereport_test';

$pdoRoot = new PDO(
    sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $cfg['db']['host'], (int) $cfg['db']['port']),
    'root',
    '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$pdoRoot->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
$schemaSql = str_replace('`securereport`', "`{$testDbName}`", (string) file_get_contents($rootDir . '/database/schema.sql'));
$pdoRoot->exec($schemaSql);

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['db']['host'], (int) $cfg['db']['port'], $testDbName),
    'root',
    '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

$pdo->prepare('INSERT INTO officers (username, password_hash, full_name, is_active) VALUES (:u, :h, :n, 1)')
    ->execute([
        ':u' => 'tester_officer',
        ':h' => password_hash('TestPassword#2026', PASSWORD_DEFAULT),
        ':n' => 'Petugas Penguji',
    ]);
$officerId = (int) $pdo->lastInsertId();

$passed = 0;
$failed = 0;

function check_test(string $id, string $desc, bool $cond): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$id}: {$desc}\n";
    } else {
        $failed++;
        echo "[FAIL] {$id}: {$desc}\n";
    }
}

$createdKeyIds = [];
$createdAttachments = [];

try {
    
    check_test(
        'CIP-01',
        'Known-answer test: ATTACKATDAWN + LEMON = LXFOPVEFRNHR',
        vigenere_encrypt('ATTACKATDAWN', 'LEMON') === 'LXFOPVEFRNHR'
            && vigenere_decrypt('LXFOPVEFRNHR', 'LEMON') === 'ATTACKATDAWN'
    );

    $longText = str_repeat("Laporan Fasilitas Lab 304B! Nominal Rp 250.000 — Café ☕\n", 20);
    $rk1 = vigenere_generate_key(64);
    $rk2 = vigenere_generate_key(64);
    $encLong = vigenere_encrypt($longText, $rk1);
    check_test(
        'CIP-02',
        'Round-trip mixed case, angka, spasi, tanda baca, Unicode, dan konten panjang',
        strlen($rk1) === 64
            && vigenere_decrypt($encLong, $rk1) === $longText
            && $encLong !== vigenere_encrypt($longText, $rk2)
    );

    $badKey = false;
    try {
        vigenere_encrypt('Test', '123!');
    } catch (InvalidArgumentException) {
        $badKey = true;
    }
    check_test('CIP-03', 'Menolak kunci non-alfabet', $badKey);

    
    $travBlocked = false;
    try {
        key_store_validate_id('../config/app');
    } catch (InvalidArgumentException) {
        $travBlocked = true;
    }
    check_test('KEY-01', 'Menolak path traversal pada key_id', $travBlocked);

    
    $tmpPng = tempnam(sys_get_temp_dir(), 'sr_png_');
    $im = imagecreatetruecolor(40, 30);
    imagepng($im, $tmpPng);
    imagedestroy($im);

    $storedPng = attachment_validate_and_store_batch([
        'name' => ['bukti.png'],
        'tmp_name' => [$tmpPng],
        'error' => [UPLOAD_ERR_OK],
        'size' => [filesize($tmpPng)],
    ], false);
    $createdAttachments = array_merge($createdAttachments, $storedPng);
    check_test(
        'ATT-01',
        'Menerima PNG valid, memberi nama acak, dan merekam dimensi',
        count($storedPng) === 1
            && preg_match('/^[a-f0-9]{32}\.png$/', $storedPng[0]['stored_filename']) === 1
            && $storedPng[0]['width'] === 40
    );
    @unlink($tmpPng);

    
    $tmpFake = tempnam(sys_get_temp_dir(), 'sr_fake_');
    file_put_contents($tmpFake, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $fakeRejected = false;
    try {
        attachment_validate_and_store_batch([
            'name' => ['evil.jpg'],
            'tmp_name' => [$tmpFake],
            'error' => [UPLOAD_ERR_OK],
            'size' => [filesize($tmpFake)],
        ], false);
    } catch (InvalidArgumentException) {
        $fakeRejected = true;
    }
    @unlink($tmpFake);
    check_test('ATT-02', 'Menolak file SVG/berbahaya yang menyamar sebagai .jpg', $fakeRejected);

    
    $t0 = new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('Asia/Jakarta'));
    $t1 = report_create($pdo, 'Akademik', 'Jadwal Ujian Bentrok', 'Mohon penyesuaian jadwal ujian mata kuliah X dan Y.', $storedPng, $t0);

    
    $kRow = $pdo->prepare('SELECT title_key_id, body_key_id FROM reports WHERE id = :id');
    $kRow->execute([':id' => $t1['id']]);
    $kr = $kRow->fetch();
    $createdKeyIds[] = $kr['title_key_id'];
    $createdKeyIds[] = $kr['body_key_id'];

    check_test('TKT-01', 'Tiket baru berstatus Diajukan dan menghasilkan kode pelacakan 32-hex', strlen($t1['tracking_code']) === 32);

    
    $illegalSol = false;
    try {
        report_officer_action($pdo, $t1['id'], $officerId, 'give_solution', 'Solusi langsung tanpa proses.', [], $t0);
    } catch (InvalidArgumentException) {
        $illegalSol = true;
    }
    check_test('TKT-02', 'Transisi ilegal Diajukan -> Menunggu Konfirmasi ditolak backend', $illegalSol);

    
    report_student_action($pdo, $t1['id'], 'reply', 'Tambahan informasi: bentrok terjadi di ruang A2.', [], $t0->modify('+1 hour'));
    
    report_officer_action($pdo, $t1['id'], $officerId, 'start_processing', '', [], $t0->modify('+2 hours'));
    
    report_officer_action($pdo, $t1['id'], $officerId, 'reply', 'Kami sedang berkoordinasi dengan bagian akademik.', [], $t0->modify('+3 hours'));
    
    report_officer_action($pdo, $t1['id'], $officerId, 'give_solution', 'Jadwal ujian telah dipindahkan ke sesi siang.', [], $t0->modify('+4 hours'));

    $detWait = report_get_full_detail($pdo, $t1['id'], $t0->modify('+5 hours'));
    check_test(
        'TKT-03',
        'Alur tanggapan dua arah & pemberian solusi mengubah status ke Menunggu Konfirmasi dengan tenggat 72 jam',
        $detWait !== null
            && $detWait['status'] === 'Menunggu Konfirmasi'
            && count($detWait['activities']) === 5
            && $detWait['confirmation_deadline_at'] === '2026-12-04 14:00:00'
    );

    
    report_student_action($pdo, $t1['id'], 'reject_solution', 'Jadwal sesi siang masih bentrok dengan praktikum.', [], $t0->modify('+6 hours'));
    $detReopen = report_get_full_detail($pdo, $t1['id'], $t0->modify('+7 hours'));
    check_test(
        'TKT-04',
        'Pernyataan belum terselesaikan mengembalikan status ke Diproses dan menghapus tenggat lama',
        $detReopen !== null && $detReopen['status'] === 'Diproses' && $detReopen['confirmation_deadline_at'] === null
    );

    
    report_officer_action($pdo, $t1['id'], $officerId, 'give_solution', 'Jadwal dipindahkan ke hari berikutnya pukul 08.00.', [], $t0->modify('+8 hours'));
    report_student_action($pdo, $t1['id'], 'accept_solution', '', [], $t0->modify('+9 hours'));
    $detDone = report_get_full_detail($pdo, $t1['id'], $t0->modify('+10 hours'));
    check_test(
        'TKT-05',
        'Konfirmasi mahasiswa menutup tiket sebagai Selesai (confirmed_by_student)',
        $detDone !== null && $detDone['status'] === 'Selesai' && $detDone['closure_type'] === 'confirmed_by_student'
    );

    
    $lockedReply = false;
    try {
        report_student_action($pdo, $t1['id'], 'reply', 'Mencoba balas setelah selesai.', [], $t0->modify('+11 hours'));
    } catch (InvalidArgumentException) {
        $lockedReply = true;
    }
    check_test('TKT-06', 'Tiket final Selesai menolak tanggapan lanjutan', $lockedReply);

    
    $t2 = report_create($pdo, 'Administrasi & Layanan', 'Keterlambatan Surat Aktif', 'Pengajuan surat keterangan aktif belum terbit.', [], $t0);
    $kRow2 = $pdo->prepare('SELECT title_key_id, body_key_id FROM reports WHERE id = :id');
    $kRow2->execute([':id' => $t2['id']]);
    $kr2 = $kRow2->fetch();
    $createdKeyIds[] = $kr2['title_key_id'];
    $createdKeyIds[] = $kr2['body_key_id'];

    report_officer_action($pdo, $t2['id'], $officerId, 'start_processing', '', [], $t0->modify('+1 hour'));
    report_officer_action($pdo, $t2['id'], $officerId, 'give_solution', 'Surat sudah diterbitkan dan dapat diambil.', [], $t0->modify('+2 hours'));

    $beforeDeadline = report_process_auto_close($pdo, $t2['id'], $t0->modify('+73 hours'));
    $afterDeadline1 = report_process_auto_close($pdo, $t2['id'], $t0->modify('+74 hours +1 minute'));
    $afterDeadline2 = report_process_auto_close($pdo, $t2['id'], $t0->modify('+75 hours'));
    $detAuto = report_get_full_detail($pdo, $t2['id'], $t0->modify('+75 hours'));

    check_test(
        'AUTO-01',
        'Penutupan otomatis 72 jam bekerja tepat setelah tenggat & bersifat idempotent',
        $beforeDeadline === 0
            && $afterDeadline1 === 1
            && $afterDeadline2 === 0
            && $detAuto !== null
            && $detAuto['status'] === 'Selesai'
            && $detAuto['closure_type'] === 'auto_closed_72h'
    );

    
    $t3 = report_create($pdo, 'Lainnya', 'Permohonan Tidak Relevan', 'Uji penolakan tiket oleh petugas di backend.', [], $t0);
    $kRow3 = $pdo->prepare('SELECT title_key_id, body_key_id FROM reports WHERE id = :id');
    $kRow3->execute([':id' => $t3['id']]);
    $kr3 = $kRow3->fetch();
    $createdKeyIds[] = $kr3['title_key_id'];
    $createdKeyIds[] = $kr3['body_key_id'];

    $emptyReject = false;
    try {
        report_officer_action($pdo, $t3['id'], $officerId, 'reject', 'singkat', [], $t0->modify('+1 hour'));
    } catch (InvalidArgumentException) {
        $emptyReject = true;
    }
    report_officer_action($pdo, $t3['id'], $officerId, 'reject', 'Laporan berada di luar kewenangan layanan ini.', [], $t0->modify('+1 hour'));
    $detRej = report_get_full_detail($pdo, $t3['id'], $t0->modify('+2 hours'));
    check_test(
        'REJ-01',
        'Penolakan mewajibkan alasan >= 10 karakter dan menutup tiket sebagai Ditolak',
        $emptyReject && $detRej !== null && $detRej['status'] === 'Ditolak' && $detRej['closure_type'] === 'rejected_by_officer'
    );

    
    $attId = (int) $detWait['initial_attachments'][0]['id'];
    $idorDenied = attachment_find_authorized($pdo, $attId, null, ['report_id' => $t2['id'], 'report_code' => $t2['report_code'], 'expires_at' => time() + 600]) === null;
    $ownerAllowed = attachment_find_authorized($pdo, $attId, null, ['report_id' => $t1['id'], 'report_code' => $t1['report_code'], 'expires_at' => time() + 600]) !== null;
    check_test('SEC-01', 'Akses lampiran menolak IDOR tiket lain dan mengizinkan pemilik tiket', $idorDenied && $ownerAllowed);

    
    $actKeys = $pdo->query('SELECT content_key_id FROM report_activities WHERE content_key_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($actKeys as $ak) {
        $createdKeyIds[] = (string) $ak;
    }
} finally {
    key_store_delete_many($createdKeyIds);
    attachment_delete_files($createdAttachments);
    $pdoRoot->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
}

echo "\nRingkasan v1.0 Unit & Service Tests: {$passed} PASS, {$failed} FAIL\n";
exit($failed > 0 ? 1 : 0);
