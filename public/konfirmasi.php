<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
app_send_security_headers(true);

$result = $_SESSION['flash_tracking_result'] ?? null;
unset($_SESSION['flash_tracking_result']);

$pageTitle = 'Konfirmasi Pengaduan';
$activeNav = 'lapor';
$isOfficerArea = false;

require dirname(__DIR__) . '/app/views/layouts/header.php';
?>
<section class="container section-narrow">
  <?php if (is_array($result) && !empty($result['tracking_code'])): ?>
    <div class="panel-paper confirmation-box">
      <div class="status-banner status-banner-success">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <circle cx="12" cy="12" r="9.5" stroke="currentColor" stroke-width="1.75"/>
          <path d="m8.5 12.5 2.5 2.5 4.5-5" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span>Tiket pengaduan berhasil dibuat dan disimpan.</span>
      </div>

      <h1>Simpan Kode Pelacakan Rahasia Anda</h1>
      <p class="lead-muted">
        Kode pelacakan di bawah hanya ditampilkan <strong>satu kali</strong> dan tidak dapat dipulihkan jika hilang.
        Gunakan kode pelacakan tersebut—bukan nomor referensi tiket—untuk membuka kembali laporan Anda.
      </p>

      <div class="tracking-code-panel">
        <span class="tracking-label">Kode Pelacakan Rahasia (Kunci Akses Pelapor &middot; 32 Karakter)</span>
        <div class="tracking-code-row">
          <code id="tracking-code-value" class="tracking-code"><?= e($result['tracking_code']) ?></code>
          <button
            type="button"
            class="btn btn-secondary btn-copy"
            data-copy-target="tracking-code-value"
          >
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <rect x="9" y="9" width="13" height="13" rx="2" stroke="currentColor" stroke-width="1.75"/>
              <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" stroke="currentColor" stroke-width="1.75"/>
            </svg>
            <span data-copy-label>Salin Kode</span>
          </button>
        </div>
        <p class="copy-feedback" id="copy-feedback" aria-live="polite"></p>
      </div>

      <dl class="meta-grid">
        <div>
          <dt>Referensi Tiket (Publik Internal)</dt>
          <dd><code class="ref-code-badge"><?= e($result['report_code']) ?></code></dd>
        </div>
        <div>
          <dt>Kategori</dt>
          <dd><?= e($result['category']) ?></dd>
        </div>
        <div>
          <dt>Waktu Diterima</dt>
          <dd><?= e(format_datetime_id($result['created_at'])) ?></dd>
        </div>
      </dl>

      <div class="alert alert-warning">
        <strong>Petunjuk Penting:</strong>
        <ul>
          <li>Jangan membagikan kode pelacakan 32 karakter ini kepada siapa pun.</li>
          <li>Nomor referensi (<code><?= e($result['report_code']) ?></code>) hanya penanda administrasi petugas dan tidak dapat digunakan untuk melacak isi tiket.</li>
          <li>Setelah petugas memberikan solusi, Anda memiliki waktu 72 jam untuk mengonfirmasi penyelesaian.</li>
        </ul>
      </div>

      <div class="action-row">
        <a class="btn btn-primary" href="/lacak.php">Buka Halaman Pelacakan</a>
        <a class="btn btn-quiet" href="/index.php">Kembali ke Beranda</a>
      </div>
    </div>
  <?php else: ?>
    <div class="panel-paper">
      <p class="eyebrow">Konfirmasi Pengaduan</p>
      <h1>Kode Pelacakan Sudah Tidak Ditampilkan</h1>
      <p class="lead-muted">
        Demi menjaga kerahasiaan, kode pelacakan hanya ditampilkan satu kali tepat setelah pengaduan berhasil dikirim dan tidak muncul kembali saat halaman dimuat ulang.
      </p>
      <div class="action-row">
        <a class="btn btn-primary" href="/lacak.php">Buka Halaman Pelacakan</a>
        <a class="btn btn-secondary" href="/lapor.php">Buat Pengaduan Baru</a>
      </div>
    </div>
  <?php endif; ?>
</section>
<?php
require dirname(__DIR__) . '/app/views/layouts/footer.php';
