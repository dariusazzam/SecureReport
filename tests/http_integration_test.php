<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$studentCookie = tempnam(sys_get_temp_dir(), 'sr_stu_');
$officerCookie = tempnam(sys_get_temp_dir(), 'sr_off_');
$anonCookie = tempnam(sys_get_temp_dir(), 'sr_anon_');
$tmpImg = tempnam(sys_get_temp_dir(), 'sr_img_') . '.png';

$im = imagecreatetruecolor(64, 48);
imagepng($im, $tmpImg);
imagedestroy($im);

$base = 'http://127.0.0.1:8000';

function http_req(string $url, ?array $post = null, string $cookieFile = '', bool $multipart = false): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    if ($cookieFile !== '') {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $post : http_build_query($post));
    }
    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('cURL error: ' . $err);
    }
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    curl_close($ch);
    return ['code' => $code, 'headers' => $headers, 'body' => $body];
}

function extract_input(string $html, string $name): ?string
{
    if (preg_match('/name="' . preg_quote($name, '/') . '"\s+value="([^"]*)"/', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    return null;
}

$pass = 0;
$fail = 0;
$check = function (string $id, string $msg, bool $ok) use (&$pass, &$fail): void {
    if ($ok) {
        $pass++;
        echo "[PASS] {$id}: {$msg}\n";
    } else {
        $fail++;
        echo "[FAIL] {$id}: {$msg}\n";
    }
};

$rHome = http_req("{$base}/index.php", null, $studentCookie);
$rPriv = http_req("{$base}/privasi.php", null, $studentCookie);
$check(
    'HTTP-01',
    'Beranda & Privasi HTTP 200 serta menampilkan Tim Pengembang sesuai urutan NPM',
    $rHome['code'] === 200
        && $rPriv['code'] === 200
        && str_contains($rHome['body'], 'Darius Fikram Azzam')
        && str_contains($rHome['body'], '24670089')
        && str_contains($rHome['body'], 'Eka Bayu P.')
        && str_contains($rHome['body'], 'Adinda Zahwa Aprilia')
);

$rLaporGet = http_req("{$base}/lapor.php", null, $studentCookie);
$csrf = extract_input($rLaporGet['body'], '_csrf_token');
$nonce = extract_input($rLaporGet['body'], '_submit_nonce');

$rLaporPost = http_req("{$base}/lapor.php", [
    '_csrf_token' => $csrf,
    '_submit_nonce' => $nonce,
    'category' => 'Fasilitas & Sarana Prasarana',
    'title' => "Lampu koridor mati <script>alert('xss')</script>",
    'body' => 'Lampu di lantai 2 koridor gedung B padam sejak kemarin malam.',
    'attachments[0]' => new CURLFile($tmpImg, 'image/png', 'bukti.png'),
], $studentCookie, true);
$check('HTTP-02', 'POST /lapor.php dengan lampiran redirect 303 ke /konfirmasi.php', $rLaporPost['code'] === 303 && str_contains($rLaporPost['headers'], 'Location: /konfirmasi.php'));

$rKonf1 = http_req("{$base}/konfirmasi.php", null, $studentCookie);
$hasCode = preg_match('/id="tracking-code-value"[^>]*>([a-f0-9]{32})</', $rKonf1['body'], $mCode) === 1;
$trackingCode = $hasCode ? $mCode[1] : '';
$rKonf2 = http_req("{$base}/konfirmasi.php", null, $studentCookie);
$check('HTTP-03', 'Kode pelacakan tampil 1x di konfirmasi dan hilang saat refresh', $hasCode && !str_contains($rKonf2['body'], $trackingCode));

$rLacakGet = http_req("{$base}/lacak.php", null, $studentCookie);
$csrfTrack = extract_input($rLacakGet['body'], '_csrf_token');
$rLookup = http_req("{$base}/lacak.php", [
    '_csrf_token' => $csrfTrack,
    'action' => 'lookup',
    'tracking_code' => $trackingCode,
], $studentCookie);
$rLacakView = http_req("{$base}/lacak.php", null, $studentCookie);

preg_match('/\/lampiran\.php\?id=(\d+)/', $rLacakView['body'], $mAtt);
$attId = $mAtt[1] ?? '0';

$rAttStudent = http_req("{$base}/lampiran.php?id={$attId}", null, $studentCookie);
$rAttAnon = http_req("{$base}/lampiran.php?id={$attId}", null, $anonCookie);
$check(
    'HTTP-04',
    'Pelacakan membuka sesi tiket, XSS ter-escape, lampiran diakses pelapor & ditolak (403) untuk anonim',
    $rLookup['code'] === 303
        && str_contains($rLacakView['body'], '&lt;script&gt;alert(&#039;xss&#039;)&lt;/script&gt;')
        && $rAttStudent['code'] === 200
        && str_contains($rAttStudent['headers'], 'X-Content-Type-Options: nosniff')
        && $rAttAnon['code'] === 403
);

$csrfReply = extract_input($rLacakView['body'], '_csrf_token');
$rStuReply = http_req("{$base}/lacak.php", [
    '_csrf_token' => $csrfReply,
    'action' => 'reply',
    'content' => 'Tambahan lokasi: dekat tangga darurat sayap timur.',
], $studentCookie);
$rLacakAfterReply = http_req("{$base}/lacak.php", null, $studentCookie);
$check('HTTP-05', 'Mahasiswa dapat mengirim tanggapan lanjutan tanpa akun', $rStuReply['code'] === 303 && str_contains($rLacakAfterReply['body'], 'dekat tangga darurat sayap timur'));

$rUnauth = http_req("{$base}/petugas/dashboard.php", null, $anonCookie);
$rLoginGet = http_req("{$base}/petugas/login.php", null, $officerCookie);
$rLoginPost = http_req("{$base}/petugas/login.php", [
    '_csrf_token' => extract_input($rLoginGet['body'], '_csrf_token'),
    'username' => 'petugas1',
    'password' => 'SecureReport#2026',
], $officerCookie);
$rDash = http_req("{$base}/petugas/dashboard.php", null, $officerCookie);
preg_match('/href="\/petugas\/detail\.php\?id=(\d+)"/', $rDash['body'], $mRid);
$rid = $mRid[1] ?? '0';

$rDet1 = http_req("{$base}/petugas/detail.php?id={$rid}", null, $officerCookie);
$rStartProc = http_req("{$base}/petugas/detail.php?id={$rid}", [
    '_csrf_token' => extract_input($rDet1['body'], '_csrf_token'),
    'action' => 'start_processing',
], $officerCookie);
$rDet2 = http_req("{$base}/petugas/detail.php?id={$rid}", null, $officerCookie);
$rGiveSol = http_req("{$base}/petugas/detail.php?id={$rid}", [
    '_csrf_token' => extract_input($rDet2['body'], '_csrf_token'),
    'action' => 'give_solution',
    'content' => 'Lampu koridor gedung B sudah diganti dengan unit baru.',
], $officerCookie);
$check(
    'HTTP-06',
    'Dashboard terproteksi, petugas login, memulai penanganan, dan mengirim solusi resmi',
    $rUnauth['code'] === 303 && $rLoginPost['code'] === 303 && $rStartProc['code'] === 303 && $rGiveSol['code'] === 303
);

$rLacakSol = http_req("{$base}/lacak.php", null, $studentCookie);
$rAccept = http_req("{$base}/lacak.php", [
    '_csrf_token' => extract_input($rLacakSol['body'], '_csrf_token'),
    'action' => 'accept_solution',
], $studentCookie);
$rLacakFinal = http_req("{$base}/lacak.php", null, $studentCookie);
$check(
    'HTTP-07',
    'Mahasiswa mengonfirmasi solusi & tiket menjadi Selesai (confirmed_by_student)',
    $rAccept['code'] === 303
        && str_contains($rLacakFinal['body'], 'Dikonfirmasi Pelapor')
        && str_contains($rLacakFinal['body'], 'Selesai')
);

$rDashOut = http_req("{$base}/petugas/dashboard.php", null, $officerCookie);
$rOffLogout = http_req("{$base}/petugas/logout.php", ['_csrf_token' => extract_input($rDashOut['body'], '_csrf_token')], $officerCookie);
$rOffAfter = http_req("{$base}/petugas/dashboard.php", null, $officerCookie);
$rStuEnd = http_req("{$base}/lacak.php", ['_csrf_token' => extract_input($rLacakFinal['body'], '_csrf_token'), 'action' => 'end_session'], $studentCookie);
$rAttAfterEnd = http_req("{$base}/lampiran.php?id={$attId}", null, $studentCookie);

$check(
    'HTTP-08',
    'Logout petugas & tutup sesi pelacakan mencabut otorisasi',
    $rOffLogout['code'] === 303 && $rOffAfter['code'] === 303 && $rStuEnd['code'] === 303 && $rAttAfterEnd['code'] === 403
);

@unlink($studentCookie);
@unlink($officerCookie);
@unlink($anonCookie);
@unlink($tmpImg);

echo "\nHTTP v1.0 Integration Summary: {$pass} PASS, {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);
