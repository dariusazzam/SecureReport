<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
app_send_security_headers(true);

$categories = report_allowed_categories();
$errors = [];
$formData = [
    'category' => '',
    'title' => '',
    'body' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = csrf_verify(input_string($_POST, '_csrf_token', false));
    $nonceOk = submit_nonce_consume(input_string($_POST, '_submit_nonce', false));

    if (!$csrfOk) {
        $errors[] = 'Sesi formulir tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman dan coba lagi.';
    } elseif (!$nonceOk) {
        $errors[] = 'Formulir sudah pernah dikirim atau kedaluwarsa. Jika Anda baru saja mengirim laporan, gunakan kode pelacakan yang telah diberikan.';
    }

    $category = input_string($_POST, 'category');
    $title = input_string($_POST, 'title');
    $body = input_string($_POST, 'body');

    $formData['category'] = $category ?? '';
    $formData['title'] = $title ?? '';
    $formData['body'] = $body ?? '';

    if ($category === null || !in_array($category, $categories, true)) {
        $errors[] = 'Pilih kategori pengaduan yang tersedia.';
    }

    if ($title === null || mb_strlen($title, 'UTF-8') < 8 || mb_strlen($title, 'UTF-8') > 150) {
        $errors[] = 'Judul pengaduan harus berisi antara 8 hingga 150 karakter.';
    }

    if ($body === null || mb_strlen($body, 'UTF-8') < 20 || mb_strlen($body, 'UTF-8') > 5000) {
        $errors[] = 'Isi pengaduan harus berisi antara 20 hingga 5.000 karakter.';
    }

    if (empty($errors)) {
        $storedAttachments = [];
        try {
            $pdo = db_connection();
            $limit = rate_limit_check($pdo, 'submit', 5, 600);
            if (!$limit['allowed']) {
                $errors[] = 'Terlalu banyak pengiriman dalam waktu singkat. Silakan tunggu sekitar '
                    . ceil($limit['retry_after'] / 60) . ' menit sebelum mengirim lagi.';
            } else {
                $storedAttachments = attachment_validate_and_store_batch($_FILES['attachments'] ?? null);
                rate_limit_hit($pdo, 'submit', 5, 600, 600);
                $created = report_create($pdo, (string) $category, (string) $title, (string) $body, $storedAttachments);

                $_SESSION['flash_tracking_result'] = [
                    'tracking_code' => $created['tracking_code'],
                    'report_code' => $created['report_code'],
                    'category' => $created['category'],
                    'created_at' => $created['created_at'],
                ];

                header('Location: /konfirmasi.php', true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            attachment_delete_files($storedAttachments);
            $errors[] = $e->getMessage();
        } catch (Throwable $e) {
            attachment_delete_files($storedAttachments);
            app_log_error('report_submit', $e);
            $errors[] = 'Pengaduan belum dapat disimpan karena gangguan sistem. Silakan coba beberapa saat lagi.';
        }
    }
}

$submitNonce = submit_nonce_create();
$pageTitle = 'Kirim Pengaduan';
$activeNav = 'lapor';
$isOfficerArea = false;

require dirname(__DIR__) . '/app/views/layouts/header.php';
?>
<section class="container section-narrow">
  <div class="page-intro">
    <p class="eyebrow">Formulir Pengaduan</p>
    <h1>Sampaikan Pengaduan Anda</h1>
    <p class="lead-muted">
      Jangan menuliskan nama, NPM, nomor telepon, atau alamat email Anda di dalam isi laporan apabila ingin menjaga kerahasiaan identitas.
    </p>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
      <strong>Pengaduan belum dapat dikirim:</strong>
      <ul>
        <?php foreach ($errors as $err): ?>
          <li><?= e($err) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form method="post" action="/lapor.php" enctype="multipart/form-data" class="panel-paper editorial-form" data-single-submit>
    <?= csrf_field() ?>
    <input type="hidden" name="_submit_nonce" value="<?= e($submitNonce) ?>">

    <div class="form-group">
      <label for="category">Kategori Pengaduan <span class="req" aria-hidden="true">*</span></label>
      <select id="category" name="category" required>
        <option value="">-- Pilih Kategori --</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= e($cat) ?>" <?= $formData['category'] === $cat ? 'selected' : '' ?>>
            <?= e($cat) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <p class="field-hint">Pilih kategori yang paling sesuai agar laporan dapat ditindaklanjuti dengan tepat.</p>
    </div>

    <div class="form-group">
      <div class="label-row">
        <label for="title">Judul Pengaduan <span class="req" aria-hidden="true">*</span></label>
        <span class="char-counter" data-counter-for="title" data-max="150">0 / 150</span>
      </div>
      <input
        type="text"
        id="title"
        name="title"
        value="<?= e($formData['title']) ?>"
        minlength="8"
        maxlength="150"
        required
        placeholder="Ringkasan singkat masalah yang dilaporkan"
      >
      <p class="field-hint">Minimal 8 karakter, maksimal 150 karakter.</p>
    </div>

    <div class="form-group">
      <div class="label-row">
        <label for="body">Isi Pengaduan <span class="req" aria-hidden="true">*</span></label>
        <span class="char-counter" data-counter-for="body" data-max="5000">0 / 5000</span>
      </div>
      <textarea
        id="body"
        name="body"
        rows="8"
        minlength="20"
        maxlength="5000"
        required
        placeholder="Jelaskan kronologi, lokasi, atau rincian kejadian secara objektif dan jelas..."
      ><?= e($formData['body']) ?></textarea>
      <p class="field-hint">Minimal 20 karakter, maksimal 5.000 karakter.</p>
    </div>

    <div class="form-group" data-attachment-widget>
      <label for="attachments">Lampiran Gambar Pendukung (Opsional)</label>
      <input
        type="file"
        id="attachments"
        name="attachments[]"
        accept=".jpg,.jpeg,.png,image/jpeg,image/png"
        multiple
        data-attachment-input
      >
      <p class="field-hint">
        Format JPG, JPEG, atau PNG (maksimal 3 gambar, masing-masing maksimal 5 MB).
        Metadata EXIF/GPS akan dihapus otomatis oleh server, namun gambar tidak dienkripsi.
        <strong>Hindari mengunggah foto wajah, kartu mahasiswa, atau dokumen berisi identitas pribadi.</strong>
      </p>
      <div class="upload-error" data-attachment-error role="alert" hidden></div>
      <div class="upload-preview-grid" data-attachment-preview></div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary" data-submit-btn>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M22 2 11 13M22 2l-7 20-4-9-9-4 20-7Z" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span>Kirim Pengaduan</span>
      </button>
      <a href="/index.php" class="btn btn-quiet">Batal</a>
    </div>
  </form>
</section>
<?php
require dirname(__DIR__) . '/app/views/layouts/footer.php';
