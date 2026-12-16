<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
app_send_security_headers(true);

$currentOfficer = auth_require_officer();

$categories = report_allowed_categories();
$statuses = report_allowed_statuses();

$filterStatus = input_string($_GET, 'status') ?? '';
if (!in_array($filterStatus, $statuses, true)) {
    $filterStatus = '';
}

$filterCategory = input_string($_GET, 'category') ?? '';
if (!in_array($filterCategory, $categories, true)) {
    $filterCategory = '';
}

$filterQ = input_string($_GET, 'q') ?? '';
if (mb_strlen($filterQ, 'UTF-8') > 30) {
    $filterQ = mb_substr($filterQ, 0, 30, 'UTF-8');
}

$filterDateFrom = validate_date_ymd(input_string($_GET, 'date_from')) ?? '';
$filterDateTo = validate_date_ymd(input_string($_GET, 'date_to')) ?? '';

$pageRaw = input_string($_GET, 'page');
$page = ($pageRaw !== null && ctype_digit($pageRaw)) ? max(1, (int) $pageRaw) : 1;

$data = [
    'items' => [],
    'total' => 0,
    'page' => 1,
    'per_page' => 15,
    'total_pages' => 1,
    'counts' => [
        'Diajukan' => 0,
        'Diproses' => 0,
        'Menunggu Konfirmasi' => 0,
        'Selesai' => 0,
        'Ditolak' => 0,
    ],
];
$loadError = null;

try {
    $pdo = db_connection();
    $data = report_list_for_officer($pdo, [
        'status' => $filterStatus,
        'category' => $filterCategory,
        'q' => $filterQ,
        'date_from' => $filterDateFrom,
        'date_to' => $filterDateTo,
        'page' => $page,
        'per_page' => 15,
    ]);
} catch (Throwable $e) {
    app_log_error('officer_dashboard', $e);
    $loadError = 'Daftar pengaduan tidak dapat dimuat saat ini.';
}

$pageTitle = 'Dashboard Petugas';
$activeNav = 'dashboard';
$isOfficerArea = true;

require dirname(__DIR__, 2) . '/app/views/layouts/header.php';
?>
<section class="container dashboard-section">
  <div class="dashboard-head">
    <div>
      <p class="eyebrow">Manajemen Tiket Pengaduan</p>
      <h1>Daftar Pengaduan Masuk</h1>
    </div>
    <div class="status-summary" aria-label="Ringkasan jumlah pengaduan per status">
      <?php foreach ($data['counts'] as $stLabel => $stCount): ?>
        <a
          href="/petugas/dashboard.php?status=<?= urlencode($stLabel) ?>"
          class="summary-item <?= $filterStatus === $stLabel ? 'is-selected' : '' ?>"
        >
          <span class="summary-count"><?= (int) $stCount ?></span>
          <span class="summary-label"><?= e($stLabel) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <form method="get" action="/petugas/dashboard.php" class="panel-paper filter-bar">
    <div class="filter-grid">
      <div class="form-group">
        <label for="q">Kode Referensi</label>
        <input type="text" id="q" name="q" value="<?= e($filterQ) ?>" placeholder="Contoh: SR-2026">
      </div>
      <div class="form-group">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="">Semua Status</option>
          <?php foreach ($statuses as $st): ?>
            <option value="<?= e($st) ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= e($st) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="category">Kategori</label>
        <select id="category" name="category">
          <option value="">Semua Kategori</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= e($cat) ?>" <?= $filterCategory === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="date_from">Dari Tanggal</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($filterDateFrom) ?>">
      </div>
      <div class="form-group">
        <label for="date_to">Sampai Tanggal</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($filterDateTo) ?>">
      </div>
    </div>
    <div class="filter-actions">
      <button type="submit" class="btn btn-primary">Terapkan Filter</button>
      <a href="/petugas/dashboard.php" class="btn btn-quiet">Reset</a>
      <span class="filter-count">Menampilkan <?= count($data['items']) ?> dari <?= (int) $data['total'] ?> tiket</span>
    </div>
  </form>

  <?php if ($loadError !== null): ?>
    <div class="alert alert-error" role="alert"><?= e($loadError) ?></div>
  <?php elseif (empty($data['items'])): ?>
    <div class="panel-paper empty-state">
      <h2>Belum Ada Tiket Pengaduan</h2>
      <p class="lead-muted">
        <?php if ($filterStatus !== '' || $filterCategory !== '' || $filterQ !== '' || $filterDateFrom !== '' || $filterDateTo !== ''): ?>
          Tidak ada tiket yang sesuai dengan kombinasi filter saat ini.
        <?php else: ?>
          Belum ada pengaduan yang masuk ke sistem saat ini.
        <?php endif; ?>
      </p>
    </div>
  <?php else: ?>
    <div class="panel-paper table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Referensi</th>
            <th>Judul Pengaduan</th>
            <th>Kategori</th>
            <th>Status</th>
            <th>Pembaruan</th>
            <th class="col-action">Tindakan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($data['items'] as $item): ?>
            <?php
              $titleText = (string) $item['title'];
              if (mb_strlen($titleText, 'UTF-8') > 70) {
                  $titleText = mb_substr($titleText, 0, 70, 'UTF-8') . '...';
              }
              $statusSlug = strtolower(str_replace(' ', '-', (string) $item['status']));
            ?>
            <tr>
              <td><code class="ref-code"><?= e($item['report_code']) ?></code></td>
              <td class="cell-title">
                <div class="table-title-text"><?= e($titleText) ?></div>
                <?php if (!empty($item['has_unread_student_reply'])): ?>
                  <span class="indicator-note indicator-reply">Tanggapan mahasiswa baru</span>
                <?php elseif ($item['status'] === 'Menunggu Konfirmasi' && !empty($item['confirmation_deadline_at'])): ?>
                  <span class="indicator-note indicator-wait">
                    Tenggat: <?= e(format_datetime_id($item['confirmation_deadline_at'])) ?>
                  </span>
                <?php endif; ?>
              </td>
              <td><?= e($item['category']) ?></td>
              <td>
                <span class="status-badge status-<?= e($statusSlug) ?>">
                  <?= e($item['status']) ?>
                </span>
              </td>
              <td class="cell-date"><?= e(format_datetime_id($item['updated_at'])) ?></td>
              <td class="col-action">
                <a class="btn btn-secondary btn-sm" href="/petugas/detail.php?id=<?= (int) $item['id'] ?>">Buka Detail</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($data['total_pages'] > 1): ?>
      <nav class="pagination" aria-label="Navigasi halaman">
        <?php for ($p = 1; $p <= $data['total_pages']; $p++): ?>
          <?php
            $qs = http_build_query([
                'status' => $filterStatus,
                'category' => $filterCategory,
                'q' => $filterQ,
                'date_from' => $filterDateFrom,
                'date_to' => $filterDateTo,
                'page' => $p,
            ]);
          ?>
          <a href="/petugas/dashboard.php?<?= e($qs) ?>" class="page-link <?= $p === $data['page'] ? 'is-current' : '' ?>">
            <?= $p ?>
          </a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
<?php
require dirname(__DIR__, 2) . '/app/views/layouts/footer.php';
