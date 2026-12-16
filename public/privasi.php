<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
app_send_security_headers();

$pageTitle = 'Privasi dan Keterbatasan Sistem';
$activeNav = 'privasi';
$isOfficerArea = false;

require dirname(__DIR__) . '/app/views/layouts/header.php';
?>
<section class="container section-narrow">
  <div class="page-intro">
    <p class="eyebrow">Transparansi Sistem</p>
    <h1>Privasi &amp; Keterbatasan Sistem</h1>
    <p class="lead-muted">
      Penjelasan jujur mengenai cara kerja perlindungan data, mekanisme tiket, serta batas teknis dari proyek demonstrasi akademik ini.
    </p>
  </div>

  <div class="panel-paper editorial-prose">
    <h2>1. Status Proyek Akademik</h2>
    <p>
      SecureReport adalah aplikasi demonstrasi akademik untuk mata kuliah Pengantar Keamanan Siber, bukan kanal layanan
      pengaduan resmi kampus yang beroperasi secara publik. Data yang digunakan ditujukan untuk simulasi dan pengujian lokal.
    </p>

    <h2>2. Tanpa Registrasi &amp; Tanpa Permintaan Identitas</h2>
    <p>
      Mahasiswa tidak perlu mendaftar atau masuk akun. Formulir pengaduan tidak meminta nama, NPM/NIM, email, maupun nomor telepon.
      Untuk pembatasan spam (rate limiting), sistem hanya memproses hash satu arah dari alamat IP dengan pepper lokal tanpa menyimpan IP mentah di database.
    </p>

    <h2>3. Batasan Anonimitas Jaringan</h2>
    <p>
      Meskipun aplikasi tidak meminta identitas pribadi, sistem tidak menjamin anonimitas absolut. Metadata koneksi jaringan dan log server
      pada tingkat infrastruktur tetap dapat tersedia di luar kendali kode aplikasi.
    </p>

    <h2>4. Risiko Identitas di Dalam Teks atau Gambar</h2>
    <p>
      Kerahasiaan pelapor tetap bergantung pada isi yang dikirimkan. Jangan menuliskan nama, NPM, nomor kontak, atau mengunggah gambar
      yang menampilkan wajah, kartu identitas mahasiswa, maupun dokumen pribadi di dalam pengaduan atau tanggapan lanjutan.
    </p>

    <h2>5. Penggunaan Kode Pelacakan Rahasia</h2>
    <p>
      Setiap tiket menghasilkan kode pelacakan acak 128-bit (32 karakter heksadesimal) yang hanya ditampilkan satu kali saat pengiriman berhasil.
      Server hanya menyimpan hash SHA-256 kode tersebut. Apabila kode hilang, sistem maupun petugas tidak dapat memulihkannya karena tidak ada data identitas pemilik tiket.
    </p>

    <h2>6. Penyandian Teks dengan Vigenère Cipher &amp; Pemisahan Kunci</h2>
    <p>
      Seluruh konten teks sensitif—judul, isi pengaduan, tanggapan mahasiswa, tanggapan petugas, solusi resmi, alasan penolakan,
      dan alasan masalah belum terselesaikan—disandikan di server menggunakan algoritma klasik <strong>Vigenère Cipher</strong> sebelum disimpan ke database.
      Setiap konten menggunakan kunci acak independen sepanjang 64 huruf yang disimpan terpisah di luar document root (<code>storage/keys/</code>).
    </p>
    <p>
      <strong>Keterbatasan Vigenère:</strong> Sebagai cipher klasik, Vigenère tidak setara dengan enkripsi modern (seperti AES-GCM) dan tidak menyediakan
      autentikasi ciphertext. Selain itu, Vigenère hanya menggeser huruf alfabet Latin (<code>A–Z</code> dan <code>a–z</code>); karakter seperti angka,
      spasi, tanda baca, baris baru, dan karakter non-ASCII tetap terbaca apa adanya pada ciphertext.
    </p>

    <h2>7. Perlindungan Lampiran Gambar</h2>
    <p>
      Lampiran gambar (JPG/JPEG/PNG, maksimal 3 file &times; 5 MB) divalidasi tipe MIME serta signature file-nya, lalu di-decode dan di-encode ulang
      di server untuk menghapus metadata EXIF/GPS. File disimpan di luar folder <code>public/</code> dan hanya dapat diakses melalui endpoint terotorisasi
      oleh petugas yang sedang login atau sesi pelacakan tiket terkait. <strong>Lampiran gambar tidak dienkripsi dengan Vigenère saat disimpan</strong>;
      perlindungannya bertumpu pada kontrol akses server.
    </p>

    <h2>8. Penutupan Otomatis Setelah 72 Jam</h2>
    <p>
      Ketika petugas memberikan solusi resmi, status tiket berubah menjadi <em>Menunggu Konfirmasi</em> dengan tenggat 72 jam.
      Apabila pelapor tidak mengonfirmasi penyelesaian maupun menyatakan masalah belum selesai dalam 72 jam, sistem akan menutup tiket
      secara otomatis sebagai <em>Selesai (ditutup otomatis)</em> dan mencatatnya secara terpisah pada riwayat aktivitas.
    </p>
  </div>
</section>
<?php
require dirname(__DIR__) . '/app/views/layouts/footer.php';
