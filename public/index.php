<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
app_send_security_headers();

$pageTitle = 'Beranda';
$activeNav = 'home';
$isOfficerArea = false;

require dirname(__DIR__) . '/app/views/layouts/header.php';
?>
<section class="container editorial-hero">
  <div class="hero-main">
    <p class="eyebrow">Proyek Akademik &middot; Simulasi Sistem Pengaduan</p>
    <h1>Sampaikan pengaduan secara terstruktur, tanpa akun dan tanpa identitas pribadi.</h1>
    <p class="lead">
      SecureReport adalah prototipe sistem tiket pengaduan mahasiswa yang mendukung komunikasi dua arah secara
      asinkron antara pelapor dan petugas. Setiap tiket memiliki kode pelacakan rahasia untuk memantau riwayat
      penanganan hingga konfirmasi penyelesaian.
    </p>

    <div class="action-row">
      <a class="btn btn-primary" href="/lapor.php">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5Z" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span>Buat Pengaduan</span>
      </a>
      <a class="btn btn-secondary" href="/lacak.php">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.75"/>
          <path d="m20 20-3.5-3.5" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
        </svg>
        <span>Lacak Tiket</span>
      </a>
    </div>
  </div>

  <aside class="hero-ledger" aria-label="Alur mekanisme tiket pengaduan">
    <h2 class="ledger-title">Cara Kerja Sistem Tiket</h2>
    <ol class="ledger-list">
      <li>
        <span class="ledger-num">01</span>
        <div>
          <strong>Kirim pengaduan</strong>
          <p>Isi kategori, judul, dan uraian masalah tanpa registrasi atau identitas pribadi, dengan lampiran gambar opsional.</p>
        </div>
      </li>
      <li>
        <span class="ledger-num">02</span>
        <div>
          <strong>Simpan kode pelacakan</strong>
          <p>Anda memperoleh kode rahasia 32 karakter sekali tampil. Simpan kode tersebut secara mandiri.</p>
        </div>
      </li>
      <li>
        <span class="ledger-num">03</span>
        <div>
          <strong>Lacak dan beri tanggapan</strong>
          <p>Pantau riwayat penanganan, kirim informasi tambahan saat tiket aktif, dan baca tanggapan petugas.</p>
        </div>
      </li>
      <li>
        <span class="ledger-num">04</span>
        <div>
          <strong>Konfirmasi penyelesaian</strong>
          <p>Ketika solusi diberikan, nyatakan masalah selesai atau ajukan tindak lanjut ulang dalam batas waktu 72 jam.</p>
        </div>
      </li>
    </ol>
    <p class="ledger-footnote">
      Aplikasi ini merupakan proyek demonstrasi akademik dan bukan layanan resmi kampus yang beroperasi penuh.
      <a href="/privasi.php">Pelajari detail privasi &amp; keterbatasan</a>.
    </p>
  </aside>
</section>

<section class="container editorial-strip">
  <div class="strip-grid">
    <div class="strip-item">
      <h3>Komunikasi Dua Arah Terstruktur</h3>
      <p>Seluruh interaksi pelapor dan petugas tercatat dalam riwayat aktivitas kronologis yang tidak saling menimpa.</p>
    </div>
    <div class="strip-item">
      <h3>Akses Terbatas dengan Kode Unik</h3>
      <p>Kode pelacakan acak hanya membuka sesi untuk satu tiket terkait dan tidak disimpan sebagai plaintext di database.</p>
    </div>
    <div class="strip-item">
      <h3>Penyelesaian yang Dapat Dikonfirmasi</h3>
      <p>Pelapor dapat mengonfirmasi solusi atau mengembalikan tiket agar diproses kembali; tiket tanpa respons ditutup otomatis setelah 72 jam.</p>
    </div>
  </div>
</section>
<?php
require dirname(__DIR__) . '/app/views/layouts/footer.php';
