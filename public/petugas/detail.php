<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
app_send_security_headers(true);

$currentOfficer = auth_require_officer();

$rawId = input_string($_GET, 'id');
$reportId = ($rawId !== null)
    ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if ($reportId === false) {
    app_abort(404, 'Tiket Tidak Ditemukan', 'Parameter tiket tidak valid atau tidak ditemukan.');
}

$pdo = db_connection();
$errorMsg = null;
$successMsg = (isset($_GET['updated']) && $_GET['updated'] === '1')
    ? 'Tindakan pada tiket pengaduan berhasil disimpan.'
    : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify(input_string($_POST, '_csrf_token', false))) {
        $errorMsg = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $action = input_string($_POST, 'action') ?? '';
        $content = input_string($_POST, 'content') ?? '';
        $storedAttachments = [];

        try {
            if (in_array($action, ['reply', 'give_solution', 'reject'], true)) {
                $storedAttachments = attachment_validate_and_store_batch($_FILES['attachments'] ?? null);
            }

            report_officer_action(
                $pdo,
                (int) $reportId,
                (int) $currentOfficer['id'],
                $action,
                $content,
                $storedAttachments
            );

            header('Location: /petugas/detail.php?id=' . (int) $reportId . '&updated=1', true, 303);
            exit;
        } catch (InvalidArgumentException $e) {
            attachment_delete_files($storedAttachments);
            $errorMsg = $e->getMessage();
        } catch (Throwable $e) {
            attachment_delete_files($storedAttachments);
            app_log_error('officer_ticket_action', $e);
            $errorMsg = 'Pembaruan tidak dapat disimpan karena gangguan sistem.';
        }
    }
}

try {
    $report = report_get_full_detail($pdo, (int) $reportId);
    if ($report !== null && !empty($report['has_unread_student_reply'])) {
        report_mark_student_reply_read($pdo, (int) $reportId);
    }
} catch (Throwable $e) {
    app_log_error('officer_load_detail', $e);
    app_abort(500, 'Konten Tidak Dapat Didekripsi', 'Kunci enkripsi untuk tiket ini tidak tersedia atau rusak.');
}

if ($report === null) {
    app_abort(404, 'Tiket Tidak Ditemukan', 'Data tiket pengaduan yang diminta tidak tersedia.');
}

$status = (string) $report['status'];
$statusSlug = strtolower(str_replace(' ', '-', $status));
$isFinal = in_array($status, ['Selesai', 'Ditolak'], true);

$pageTitle = 'Detail Tiket ' . $report['report_code'];
$activeNav = 'dashboard';
$isOfficerArea = true;

require dirname(__DIR__, 2) . '/app/views/layouts/header.php';
?>
<section class="container section-detail">
  <div class="breadcrumb-row">
    <a href="/petugas/dashboard.php" class="back-link">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path d="m15 18-6-6 6-6" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>
      </svg>
      <span>Kembali ke Daftar Pengaduan</span>
    </a>
  </div>

  <?php if ($successMsg !== null): ?>
    <div class="alert alert-success" role="status"><?= e($successMsg) ?></div>
  <?php endif; ?>

  <?php if ($errorMsg !== null): ?>
    <div class="alert alert-error" role="alert"><?= e($errorMsg) ?></div>
  <?php endif; ?>

  <div class="detail-grid">
    <article class="panel-paper">
      <header class="report-detail-header">
        <div>
          <p class="eyebrow">Referensi <?= e($report['report_code']) ?></p>
          <h1><?= e($report['title']) ?></h1>
        </div>
        <span class="status-badge status-<?= e($statusSlug) ?>"><?= e($status) ?></span>
      </header>

      <dl class="meta-grid">
        <div>
          <dt>Kategori</dt>
          <dd><?= e($report['category']) ?></dd>
        </div>
        <div>
          <dt>Diajukan Pada</dt>
          <dd><?= e(format_datetime_id($report['created_at'])) ?></dd>
        </div>
        <div>
          <dt>Petugas Penanggung Jawab</dt>
          <dd><?= $report['officer_name'] !== null ? e($report['officer_name']) : 'Belum ditugaskan' ?></dd>
        </div>
      </dl>

      <div class="content-block">
        <h2>Uraian Pengaduan</h2>
        <div class="prose-box"><?= e_nl2br($report['body']) ?></div>
      </div>

      <div class="content-block">
        <h2>Riwayat Aktivitas &amp; Tanggapan</h2>
        <?php
          $activities = $report['activities'];
          require dirname(__DIR__, 2) . '/app/views/partials/timeline.php';
        ?>
      </div>
    </article>

    <aside class="panel-paper officer-actions-panel">
      <h2>Tindakan Petugas</h2>

      <?php if ($status === 'Diajukan'): ?>
        <div class="action-card">
          <h3>Mulai Penanganan</h3>
          <p class="field-hint">Ubah status tiket menjadi <em>Diproses</em> untuk menandakan laporan sedang ditangani.</p>
          <form method="post" action="/petugas/detail.php?id=<?= (int) $report['id'] ?>" data-single-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="start_processing">
            <button type="submit" class="btn btn-primary btn-full" data-submit-btn>Mulai Penanganan</button>
          </form>
        </div>

        <div class="action-card">
          <h3>Kirim Tanggapan / Minta Informasi</h3>
          <form method="post" action="/petugas/detail.php?id=<?= (int) $report['id'] ?>" enctype="multipart/form-data" class="editorial-form" data-single-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reply">
            <div class="form-group">
              <label for="officer_reply">Isi Tanggapan</label>
              <textarea id="officer_reply" name="content" rows="4" minlength="5" maxlength="5000" required placeholder="Tulis tanggapan atau informasi tambahan yang dibutuhkan dari pelapor..."></textarea>
            </div>
            <div class="form-group" data-attachment-widget>
              <label for="officer_reply_files">Lampiran Gambar (Opsional)</label>
              <input type="file" id="officer_reply_files" name="attachments[]" accept=".jpg,.jpeg,.png,image/jpeg,image/png" multiple data-attachment-input>
              <div class="upload-error" data-attachment-error role="alert" hidden></div>
              <div class="upload-preview-grid" data-attachment-preview></div>
            </div>
            <button type="submit" class="btn btn-secondary btn-full" data-submit-btn>Kirim Tanggapan</button>
          </form>
        </div>

        <div class="action-card action-card-danger">
          <h3>Tolak Pengaduan</h3>
          <button type="button" class="btn btn-quiet btn-full" data-toggle-target="reject-form-wrap">Buka Formulir Penolakan</button>
          <div id="reject-form-wrap" class="reject-form-wrap" hidden>
            <form method="post" action="/petugas/detail.php?id=<?= (int) $report['id'] ?>" enctype="multipart/form-data" class="editorial-form" data-confirm-submit="Penolakan bersifat final dan tiket akan langsung ditutup. Lanjutkan menolak pengaduan?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="reject">
              <div class="form-group">
                <label for="reject_reason">Alasan Penolakan <span class="req">*</span></label>
                <textarea id="reject_reason" name="content" rows="4" minlength="10" maxlength="5000" required placeholder="Jelaskan alasan penolakan minimal 10 karakter..."></textarea>
              </div>
              <div class="form-group" data-attachment-widget>
                <label for="reject_files">Lampiran Pendukung (Opsional)</label>
                <input type="file" id="reject_files" name="attachments[]" accept=".jpg,.jpeg,.png,image/jpeg,image/png" multiple data-attachment-input>
                <div class="upload-error" data-attachment-error role="alert" hidden></div>
                <div class="upload-preview-grid" data-attachment-preview></div>
              </div>
              <button type="submit" class="btn btn-danger btn-full">Tolak Pengaduan</button>
            </form>
          </div>
        </div>

      <?php elseif ($status === 'Diproses'): ?>
        <div class="action-card">
          <h3>Kirim Tanggapan / Minta Informasi</h3>
          <form method="post" action="/petugas/detail.php?id=<?= (int) $report['id'] ?>" enctype="multipart/form-data" class="editorial-form" data-single-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reply">
            <div class="form-group">
              <label for="officer_reply">Isi Tanggapan</label>
              <textarea id="officer_reply" name="content" rows="4" minlength="5" maxlength="5000" required placeholder="Tulis perkembangan penanganan atau pertanyaan ke pelapor..."></textarea>
            </div>
            <div class="form-group" data-attachment-widget>
              <label for="officer_reply_files">Lampiran Gambar (Opsional)</label>
              <input type="file" id="officer_reply_files" name="attachments[]" accept=".jpg,.jpeg,.png,image/jpeg,image/png" multiple data-attachment-input>
              <div class="upload-error" data-attachment-error role="alert" hidden></div>
              <div class="upload-preview-grid" data-attachment-preview></div>
            </div>
            <button type="submit" class="btn btn-secondary btn-full" data-submit-btn>Kirim Tanggapan</button>
          </form>
        </div>

        <div class="action-card">
          <h3>Berikan Solusi Resmi</h3>
          <p class="field-hint">Status akan berubah menjadi <em>Menunggu Konfirmasi</em> dengan tenggat 72 jam bagi pelapor.</p>
          <form method="post" action="/petugas/detail.php?id=<?= (int) $report['id'] ?>" enctype="multipart/form-data" class="editorial-form" data-single-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="give_solution">
            <div class="form-group">
              <label for="solution_text">Uraian Solusi Resmi <span class="req">*</span></label>
              <textarea id="solution_text" name="content" rows="5" minlength="10" maxlength="5000" required placeholder="Jelaskan solusi atau tindakan penyelesaian yang telah dilakukan (minimal 10 karakter)..."></textarea>
            </div>
            <div class="form-group" data-attachment-widget>
              <label for="solution_files">Lampiran Bukti Penyelesaian (Opsional)</label>
              <input type="file" id="solution_files" name="attachments[]" accept=".jpg,.jpeg,.png,image/jpeg,image/png" multiple data-attachment-input>
              <div class="upload-error" data-attachment-error role="alert" hidden></div>
              <div class="upload-preview-grid" data-attachment-preview></div>
            </div>
            <button type="submit" class="btn btn-primary btn-full" data-submit-btn>Kirim Solusi Resmi</button>
          </form>
        </div>

        <div class="action-card action-card-danger">
          <h3>Tolak Pengaduan</h3>
          <button type="button" class="btn btn-quiet btn-full" data-toggle-target="reject-form-wrap">Buka Formulir Penolakan</button>
          <div id="reject-form-wrap" class="reject-form-wrap" hidden>
            <form method="post" action="/petugas/detail.php?id=<?= (int) $report['id'] ?>" enctype="multipart/form-data" class="editorial-form" data-confirm-submit="Penolakan bersifat final dan tiket akan langsung ditutup. Lanjutkan menolak pengaduan?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="reject">
              <div class="form-group">
                <label for="reject_reason">Alasan Penolakan <span class="req">*</span></label>
                <textarea id="reject_reason" name="content" rows="4" minlength="10" maxlength="5000" required placeholder="Jelaskan alasan penolakan minimal 10 karakter..."></textarea>
              </div>
              <div class="form-group" data-attachment-widget>
                <label for="reject_files">Lampiran Pendukung (Opsional)</label>
                <input type="file" id="reject_files" name="attachments[]" accept=".jpg,.jpeg,.png,image/jpeg,image/png" multiple data-attachment-input>
                <div class="upload-error" data-attachment-error role="alert" hidden></div>
                <div class="upload-preview-grid" data-attachment-preview></div>
              </div>
              <button type="submit" class="btn btn-danger btn-full">Tolak Pengaduan</button>
            </form>
          </div>
        </div>

      <?php elseif ($status === 'Menunggu Konfirmasi'): ?>
        <div class="alert alert-info">
          <strong>Menunggu Konfirmasi Pelapor</strong>
          <p>Solusi resmi telah diberikan pada <?= e(format_datetime_id($report['solution_given_at'])) ?>.</p>
          <p>Tenggat konfirmasi 72 jam: <strong><?= e(format_datetime_id($report['confirmation_deadline_at'])) ?></strong>.</p>
          <p>Apabila pelapor menyatakan masalah belum terselesaikan, tiket akan otomatis kembali ke status <em>Diproses</em>. Jika tidak ada konfirmasi hingga tenggat, tiket akan ditutup otomatis sebagai <em>Selesai</em>.</p>
        </div>

      <?php else: ?>
        <div class="alert <?= $status === 'Ditolak' ? 'alert-error' : 'alert-success' ?>">
          <strong>Tiket Berstatus Final (<?= e($status) ?>)</strong>
          <p>Ditutup pada: <?= e(format_datetime_id($report['closed_at'])) ?></p>
          <?php if ($report['closure_type'] === 'confirmed_by_student'): ?>
            <p>Keterangan: Dikonfirmasi selesai oleh pelapor.</p>
          <?php elseif ($report['closure_type'] === 'auto_closed_72h'): ?>
            <p>Keterangan: Ditutup otomatis oleh sistem setelah melewati tenggat konfirmasi 72 jam (<?= e(format_datetime_id($report['confirmation_deadline_at'])) ?>).</p>
          <?php elseif ($report['closure_type'] === 'rejected_by_officer'): ?>
            <p>Keterangan: Ditolak oleh petugas.</p>
            <?php if (!empty($report['closure_reason'])): ?>
              <p>Alasan penolakan tercantum pada riwayat aktivitas.</p>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </aside>
  </div>
</section>
<?php
require dirname(__DIR__, 2) . '/app/views/layouts/footer.php';
