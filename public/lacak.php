<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
app_send_security_headers(true);

$pdo = db_connection();
$errorMsg = null;
$successMsg = null;
$submittedCode = '';

if (isset($_GET['updated']) && $_GET['updated'] === '1') {
    $successMsg = 'Pembaruan pada tiket Anda berhasil disimpan.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify(input_string($_POST, '_csrf_token', false))) {
        $errorMsg = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $action = input_string($_POST, 'action') ?? 'lookup';

        if ($action === 'end_session') {
            tracking_session_clear();
            header('Location: /lacak.php', true, 303);
            exit;
        }

        if ($action === 'lookup') {
            $rawCode = input_string($_POST, 'tracking_code');
            $submittedCode = $rawCode ?? '';
            $validCode = validate_tracking_code($rawCode);

            try {
                $limit = rate_limit_check($pdo, 'track', 15, 300);
                if (!$limit['allowed']) {
                    $errorMsg = 'Terlalu banyak percobaan pelacakan. Silakan tunggu '
                        . $limit['retry_after'] . ' detik sebelum mencoba kembali.';
                } elseif ($validCode === null) {
                    rate_limit_hit($pdo, 'track', 15, 300, 300);
                    $errorMsg = 'Format kode pelacakan tidak valid. Pastikan Anda memasukkan 32 karakter heksadesimal.';
                } else {
                    $verified = report_verify_tracking_code($pdo, $validCode);
                    if ($verified === null) {
                        rate_limit_hit($pdo, 'track', 15, 300, 300);
                        $errorMsg = 'Kode pelacakan tidak ditemukan. Periksa kembali kode yang Anda simpan.';
                    } else {
                        tracking_session_set($verified['id'], $verified['report_code']);
                        header('Location: /lacak.php', true, 303);
                        exit;
                    }
                }
            } catch (Throwable $e) {
                app_log_error('tracking_lookup', $e);
                $errorMsg = 'Tiket tidak dapat dimuat saat ini karena gangguan sistem.';
            }
        } elseif (in_array($action, ['reply', 'accept_solution', 'reject_solution'], true)) {
            $trackingAuth = tracking_session_get();
            if ($trackingAuth === null) {
                $errorMsg = 'Sesi pelacakan telah berakhir. Silakan masukkan kembali kode pelacakan Anda.';
            } else {
                $storedAttachments = [];
                try {
                    $limit = rate_limit_check($pdo, 'student_reply', 10, 600);
                    if (!$limit['allowed']) {
                        $errorMsg = 'Terlalu banyak kiriman dalam waktu singkat. Silakan tunggu beberapa menit.';
                    } else {
                        $content = input_string($_POST, 'content') ?? '';
                        if (in_array($action, ['reply', 'reject_solution'], true)) {
                            $storedAttachments = attachment_validate_and_store_batch($_FILES['attachments'] ?? null);
                        }
                        rate_limit_hit($pdo, 'student_reply', 10, 600, 300);
                        report_student_action(
                            $pdo,
                            (int) $trackingAuth['report_id'],
                            $action,
                            $content,
                            $storedAttachments
                        );
                        header('Location: /lacak.php?updated=1', true, 303);
                        exit;
                    }
                } catch (InvalidArgumentException $e) {
                    attachment_delete_files($storedAttachments);
                    $errorMsg = $e->getMessage();
                } catch (Throwable $e) {
                    attachment_delete_files($storedAttachments);
                    app_log_error('student_ticket_action', $e);
                    $errorMsg = 'Tindakan belum dapat diproses karena gangguan sistem.';
                }
            }
        }
    }
}

$trackingAuth = tracking_session_get();
$report = null;

if ($trackingAuth !== null) {
    try {
        $report = report_get_full_detail($pdo, (int) $trackingAuth['report_id']);
        if ($report === null) {
            tracking_session_clear();
            $trackingAuth = null;
        }
    } catch (Throwable $e) {
        app_log_error('tracking_load_detail', $e);
        $errorMsg = 'Konten tiket saat ini tidak dapat didekripsi. Hubungi administrator sistem.';
    }
}

$pageTitle = 'Lacak Tiket Pengaduan';
$activeNav = 'lacak';
$isOfficerArea = false;

require dirname(__DIR__) . '/app/views/layouts/header.php';
?>
<section class="container section-narrow">
  <div class="page-intro">
    <p class="eyebrow">Pelacakan Mandiri</p>
    <h1>Lacak &amp; Tanggapi Tiket Pengaduan</h1>
    <p class="lead-muted">
      Masukkan kode pelacakan rahasia 32 karakter untuk membaca perkembangan tiket, mengirim informasi tambahan, atau mengonfirmasi penyelesaian.
    </p>
  </div>

  <?php if ($successMsg !== null): ?>
    <div class="alert alert-success" role="status"><?= e($successMsg) ?></div>
  <?php endif; ?>

  <?php if ($errorMsg !== null): ?>
    <div class="alert alert-error" role="alert"><?= e($errorMsg) ?></div>
  <?php endif; ?>

  <?php if ($report === null): ?>
    <form method="post" action="/lacak.php" class="panel-paper editorial-form track-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="lookup">
      <div class="form-group">
        <label for="tracking_code">Kode Pelacakan Rahasia</label>
        <div class="inline-input-row">
          <input
            type="text"
            id="tracking_code"
            name="tracking_code"
            value="<?= e($submittedCode) ?>"
            maxlength="32"
            autocomplete="off"
            spellcheck="false"
            required
            placeholder="Masukkan 32 karakter heksadesimal"
            class="mono-input"
          >
          <button type="submit" class="btn btn-primary">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.75"/>
              <path d="m20 20-3.5-3.5" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
            </svg>
            <span>Buka Tiket</span>
          </button>
        </div>
      </div>
    </form>

    <div class="panel-sage track-guidance">
      <h2>Panduan Menjaga Kerahasiaan Kode</h2>
      <ul class="guidance-list">
        <li>Kode pelacakan bersifat rahasia dan tidak sama dengan nomor referensi tiket (<code>SR-YYYY-XXXXXX</code>).</li>
        <li>Sistem hanya membuka sesi sementara untuk satu tiket yang cocok. Tutup sesi setelah selesai memeriksa jika Anda menggunakan perangkat bersama.</li>
        <li>Kode yang hilang tidak dapat dipulihkan karena sistem tidak menyimpan identitas pelapor.</li>
      </ul>
    </div>
  <?php else: ?>
    <?php
      $status = (string) $report['status'];
      $statusSlug = strtolower(str_replace(' ', '-', $status));
      $isFinal = in_array($status, ['Selesai', 'Ditolak'], true);
      $canReply = in_array($status, ['Diajukan', 'Diproses'], true);
      $awaitingConfirm = ($status === 'Menunggu Konfirmasi');
    ?>

    <div class="tracking-session-bar">
      <span>Sesi pelacakan aktif untuk tiket <code><?= e($report['report_code']) ?></code></span>
      <form method="post" action="/lacak.php" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="end_session">
        <button type="submit" class="btn btn-quiet btn-sm">Tutup Sesi Pelacakan</button>
      </form>
    </div>

    <article class="panel-paper report-detail-card">
      <header class="report-detail-header">
        <div>
          <p class="eyebrow">Referensi <?= e($report['report_code']) ?></p>
          <h2><?= e($report['title']) ?></h2>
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
          <dt>Pembaruan Terakhir</dt>
          <dd><?= e(format_datetime_id($report['updated_at'])) ?></dd>
        </div>
      </dl>

      <?php if ($isFinal): ?>
        <div class="alert <?= $status === 'Ditolak' ? 'alert-error' : 'alert-info' ?>">
          <?php if ($report['closure_type'] === 'confirmed_by_student'): ?>
            <strong>Tiket Ditutup (Dikonfirmasi Pelapor)</strong> pada <?= e(format_datetime_id($report['closed_at'])) ?>.
            Pelapor telah menyatakan solusi menyelesaikan permasalahan.
          <?php elseif ($report['closure_type'] === 'auto_closed_72h'): ?>
            <strong>Tiket Ditutup Otomatis oleh Sistem</strong> pada <?= e(format_datetime_id($report['closed_at'])) ?>
            karena tidak ada konfirmasi dalam batas waktu 72 jam sejak solusi diberikan
            (tenggat: <?= e(format_datetime_id($report['confirmation_deadline_at'])) ?>).
          <?php elseif ($report['closure_type'] === 'rejected_by_officer'): ?>
            <strong>Tiket Ditolak oleh Petugas</strong> pada <?= e(format_datetime_id($report['closed_at'])) ?>.
          <?php else: ?>
            <strong>Tiket Berstatus Final (<?= e($status) ?>).</strong>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="content-block">
        <h3>Uraian Pengaduan Awal</h3>
        <div class="prose-box"><?= e_nl2br($report['body']) ?></div>
      </div>

      <?php if ($awaitingConfirm && !empty($report['latest_solution'])): ?>
        <div class="solution-highlight-box">
          <div class="solution-highlight-head">
            <h3>Solusi Resmi Petugas</h3>
            <span class="deadline-pill">
              Tenggat konfirmasi: <?= e(format_datetime_id($report['confirmation_deadline_at'])) ?>
            </span>
          </div>
          <div class="prose-box"><?= e_nl2br($report['latest_solution']['content']) ?></div>
          <p class="field-hint">
            Jika Anda tidak memberikan konfirmasi hingga batas waktu 72 jam tersebut, tiket akan ditutup otomatis sebagai selesai.
          </p>

          <div class="confirm-actions-grid">
            <form method="post" action="/lacak.php" data-single-submit>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="accept_solution">
              <button type="submit" class="btn btn-primary btn-full" data-submit-btn>
                Ya, sudah terselesaikan
              </button>
            </form>

            <button type="button" class="btn btn-secondary btn-full" data-toggle-target="unresolved-form-wrap">
              Belum terselesaikan
            </button>
          </div>

          <div id="unresolved-form-wrap" class="unresolved-form-wrap" hidden>
            <form method="post" action="/lacak.php" enctype="multipart/form-data" class="editorial-form" data-single-submit>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="reject_solution">
              <div class="form-group">
                <label for="unresolved_reason">Alasan Masalah Belum Terselesaikan <span class="req">*</span></label>
                <textarea
                  id="unresolved_reason"
                  name="content"
                  rows="4"
                  minlength="10"
                  maxlength="5000"
                  required
                  placeholder="Jelaskan bagian mana yang belum terselesaikan atau kendala yang masih terjadi..."
                ></textarea>
              </div>
              <div class="form-group" data-attachment-widget>
                <label for="unresolved_attachments">Lampiran Pendukung (Opsional)</label>
                <input
                  type="file"
                  id="unresolved_attachments"
                  name="attachments[]"
                  accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                  multiple
                  data-attachment-input
                >
                <div class="upload-error" data-attachment-error role="alert" hidden></div>
                <div class="upload-preview-grid" data-attachment-preview></div>
              </div>
              <div class="form-actions">
                <button type="submit" class="btn btn-primary" data-submit-btn>Kembalikan ke Status Diproses</button>
              </div>
            </form>
          </div>
        </div>
      <?php endif; ?>

      <div class="content-block">
        <h3>Riwayat Aktivitas &amp; Tanggapan</h3>
        <?php
          $activities = $report['activities'];
          require dirname(__DIR__) . '/app/views/partials/timeline.php';
        ?>
      </div>

      <?php if ($canReply): ?>
        <div class="content-block reply-section">
          <h3>Kirim Informasi Tambahan</h3>
          <form method="post" action="/lacak.php" enctype="multipart/form-data" class="editorial-form" data-single-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reply">

            <div class="form-group">
              <div class="label-row">
                <label for="student_reply">Tanggapan Lanjutan <span class="req">*</span></label>
                <span class="char-counter" data-counter-for="student_reply" data-max="5000">0 / 5000</span>
              </div>
              <textarea
                id="student_reply"
                name="content"
                rows="4"
                minlength="5"
                maxlength="5000"
                required
                placeholder="Tambahkan keterangan atau jawab pertanyaan petugas..."
              ></textarea>
            </div>

            <div class="form-group" data-attachment-widget>
              <label for="reply_attachments">Lampiran Gambar (Opsional, maks. 3 gambar JPG/PNG)</label>
              <input
                type="file"
                id="reply_attachments"
                name="attachments[]"
                accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                multiple
                data-attachment-input
              >
              <div class="upload-error" data-attachment-error role="alert" hidden></div>
              <div class="upload-preview-grid" data-attachment-preview></div>
            </div>

            <div class="form-actions">
              <button type="submit" class="btn btn-primary" data-submit-btn>Kirim Tanggapan</button>
            </div>
          </form>
        </div>
      <?php endif; ?>
    </article>
  <?php endif; ?>
</section>
<?php
require dirname(__DIR__) . '/app/views/layouts/footer.php';
