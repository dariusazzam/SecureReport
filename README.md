# SecureReport v1.0

**Implementasi Algoritma Vigenère Cipher pada Sistem Tiket Pengaduan Anonim Mahasiswa Berbasis Web**

Proyek Akhir Kelompok — Mata Kuliah Pengantar Keamanan Siber  
Informatika — Universitas PGRI Semarang

---

## 1. Kebutuhan Lingkungan
- **PHP** >= 8.1 (diuji pada PHP 8.3.30) dengan ekstensi aktif:
  - `pdo_mysql`
  - `mbstring`
  - `gd` (untuk decoding & re-encoding lampiran gambar / hapus EXIF)
  - `fileinfo` (validasi MIME aktual)
  - `openssl` & `json`
- **MySQL** >= 8.0 atau **MariaDB** >= 10.6 (diuji pada MySQL 8.4.3 via Laragon)
- Browser modern (Chrome, Edge, atau Firefox)

---

## 2. Panduan Instalasi Langkah demi Langkah (Laragon / Windows)

1. **Ekstrak** arsip `SecureReport-v1.0-Source.zip` ke folder lokal Anda (aman meskipun path folder mengandung spasi).
2. Buka **Laragon** dan klik **Start All** (atau minimal jalankan layanan **MySQL**).
3. Jalankan **`setup.bat`** (klik ganda atau jalankan lewat terminal):
   - Skrip otomatis memeriksa versi PHP & ekstensi, membuat folder `storage/keys`, `storage/attachments`, `storage/logs`, membuat database & tabel dari `database/schema.sql`, membuat `config/app.php` dengan secret acak lokal, serta membantu membuat akun petugas pertama.
4. Jalankan **`start.bat`** untuk menyalakan server lokal PHP (`http://127.0.0.1:8000`) dengan `public/` sebagai document root dan membukanya di browser.

### Instalasi Manual (Opsional / Non-Batch)
1. Impor `database/schema.sql` ke MySQL.
2. Salin `config/app.example.php` menjadi `config/app.php` dan sesuaikan kredensial DB serta `rate_limit_pepper` acak.
3. Buat akun petugas via CLI:
   ```powershell
   php scripts/create_officer.php --username=petugas1 --name="Petugas Kemahasiswaan" --password="PasswordKuat123!"
   ```
4. Jalankan server lokal:
   ```powershell
   php -S 127.0.0.1:8000 -t public
   ```

---

## 3. Panduan Penggunaan

### Mahasiswa (Tanpa Akun)
1. Buka **Kirim Pengaduan** (`/lapor.php`), pilih kategori, isi judul & uraian (serta lampiran gambar JPG/PNG opsional maksimal 3 file &times; 5 MB).
2. Catat **Kode Pelacakan Rahasia (32 karakter heksadesimal)** pada halaman konfirmasi (hanya tampil satu kali).
3. Buka **Lacak Tiket** (`/lacak.php`) dan masukkan kode 32 karakter tersebut untuk melihat riwayat aktivitas, mengirim tanggapan lanjutan saat tiket aktif, serta mengonfirmasi solusi (atau menyatakan masalah belum terselesaikan dengan alasan wajib dalam 72 jam).

### Petugas
1. Buka **Portal Petugas** (`/petugas/login.php`) dan masuk dengan akun petugas yang dibuat lewat CLI.
2. Gunakan filter status, kategori, kode referensi, dan tanggal di dashboard.
3. Buka detail tiket untuk memulai penanganan (`Diajukan` &rarr; `Diproses`), mengirim tanggapan, memberikan solusi resmi (`Menunggu Konfirmasi` dengan tenggat 72 jam), atau menolak pengaduan dengan alasan wajib.

---

## 4. Arsitektur & Lokasi Implementasi Penting
- `public/`: Document root (halaman publik, portal petugas, endpoint `lampiran.php`, CSS, JS).
- `app/crypto/vigenere.php`: Implementasi Vigenère Cipher standar modulo 26 (`A–Z`/`a–z`, mempertahankan kapitalisasi & karakter non-alfabet tanpa menggeser posisi kunci).
- `app/crypto/key_store.php`: Manajemen file kunci **immutable** di `storage/keys/<key_id>.key` (di luar document root), 1 kunci acak 64 huruf per konten terenkripsi.
- `app/services/report_service.php`: Logika tiket dua arah, validasi transisi 5 status, serta penutupan otomatis 72 jam (*lazy expiration* idempotent dengan row locking).
- `app/services/attachment_service.php`: Validasi MIME + magic bytes + dimensi + re-encoding GD (menghapus EXIF/GPS).
- `database/schema.sql`: Skema final (`officers`, `reports`, `report_activities`, `report_attachments`, `rate_limits`).

---

## 5. Keterbatasan Keamanan (Transparansi Akademik)
- Vigenère Cipher adalah algoritma klasik untuk demonstrasi akademik dan **tidak setara** dengan enkripsi modern (AES-GCM/ChaCha20).
- Karakter non-alfabet (angka, spasi, tanda baca, baris baru, Unicode) tidak tergeser pada ciphertext Vigenère.
- Lampiran gambar dilindungi melalui kontrol akses endpoint terotorisasi dan penghapusan metadata EXIF, tetapi **tidak dienkripsi** saat disimpan di disk.
- Sistem tidak meminta identitas mahasiswa, tetapi metadata jaringan/log server infrastruktur tetap dapat tersedia.

---

## 6. Troubleshooting Dasar
- **Gagal terhubung ke MySQL**: Pastikan service MySQL di Laragon aktif pada port `3306` dan kredensial di `config/app.php` sesuai.
- **Port 8000 sudah dipakai**: `start.bat` akan mendeteksi otomatis dan meminta nomor port alternatif (misal `8080`).
- **Upload gambar ditolak**: Pastikan ekstensi `gd` dan `fileinfo` aktif di `php.ini`, serta file berformat JPG/JPEG/PNG asli berukuran &le; 5 MB.
