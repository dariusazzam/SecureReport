<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
app_send_security_headers(true);

if (auth_current_officer() !== null) {
    header('Location: /petugas/dashboard.php', true, 303);
    exit;
}

$errorMsg = null;
$infoMsg = null;

if (isset($_GET['expired']) && $_GET['expired'] === '1') {
    $infoMsg = 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan masuk kembali.';
} elseif (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
    $infoMsg = 'Anda telah keluar dari Portal Petugas.';
}

$usernameVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify(input_string($_POST, '_csrf_token', false))) {
        $errorMsg = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $username = input_string($_POST, 'username');
        $password = input_string($_POST, 'password', false);
        $usernameVal = $username ?? '';

        if ($username === null || $username === '' || $password === null || $password === '') {
            $errorMsg = 'Username dan password wajib diisi.';
        } else {
            try {
                $pdo = db_connection();
                $limit = rate_limit_check($pdo, 'login', 5, 600);

                if (!$limit['allowed']) {
                    $errorMsg = 'Terlalu banyak percobaan masuk yang gagal. Silakan tunggu sekitar '
                        . ceil($limit['retry_after'] / 60) . ' menit.';
                } else {
                    $officer = auth_attempt_login($pdo, $username, $password);
                    if ($officer === null) {
                        rate_limit_hit($pdo, 'login', 5, 600, 600);
                        $errorMsg = 'Username atau password salah.';
                    } else {
                        rate_limit_reset($pdo, 'login');
                        header('Location: /petugas/dashboard.php', true, 303);
                        exit;
                    }
                }
            } catch (Throwable $e) {
                app_log_error('officer_login', $e);
                $errorMsg = 'Proses masuk gagal karena gangguan sistem.';
            }
        }
    }
}

$pageTitle = 'Masuk Portal Petugas';
$activeNav = 'login';
$isOfficerArea = false;

require dirname(__DIR__, 2) . '/app/views/layouts/header.php';
?>
<section class="container section-auth">
  <div class="panel-paper auth-card">
    <p class="eyebrow">Akses Terbatas</p>
    <h1>Portal Petugas</h1>
    <p class="lead-muted">Masuk menggunakan akun petugas resmi untuk meninjau dan menanggapi pengaduan.</p>

    <?php if ($infoMsg !== null): ?>
      <div class="alert alert-info" role="status"><?= e($infoMsg) ?></div>
    <?php endif; ?>

    <?php if ($errorMsg !== null): ?>
      <div class="alert alert-error" role="alert"><?= e($errorMsg) ?></div>
    <?php endif; ?>

    <form method="post" action="/petugas/login.php" class="editorial-form">
      <?= csrf_field() ?>

      <div class="form-group">
        <label for="username">Username</label>
        <input
          type="text"
          id="username"
          name="username"
          value="<?= e($usernameVal) ?>"
          autocomplete="username"
          maxlength="50"
          required
        >
      </div>

      <div class="form-group">
        <label for="password">Password</label>
        <div class="password-input-wrap">
          <input
            type="password"
            id="password"
            name="password"
            autocomplete="current-password"
            required
          >
          <button
            type="button"
            class="password-toggle-btn"
            data-password-toggle="password"
            aria-label="Tampilkan password"
            aria-pressed="false"
          >
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" stroke="currentColor" stroke-width="1.75"/>
              <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.75"/>
            </svg>
            <span data-toggle-label>Lihat</span>
          </button>
        </div>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-full">Masuk ke Dashboard</button>
      </div>
    </form>
  </div>
</section>
<?php
require dirname(__DIR__, 2) . '/app/views/layouts/footer.php';
