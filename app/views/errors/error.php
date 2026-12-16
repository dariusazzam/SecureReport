<?php
declare(strict_types=1);

$errorCode = $errorCode ?? 500;
$errorTitle = $errorTitle ?? 'Terjadi Kesalahan';
$errorMessage = $errorMessage ?? 'Permintaan tidak dapat diproses saat ini.';
$pageTitle = $errorTitle;
$activeNav = '';
$isOfficerArea = false;

require dirname(__DIR__) . '/layouts/header.php';
?>
<section class="container section-narrow">
  <div class="panel-paper">
    <p class="eyebrow">Kode Status <?= (int) $errorCode ?></p>
    <h1><?= e($errorTitle) ?></h1>
    <p class="lead-muted"><?= e($errorMessage) ?></p>
    <div class="action-row">
      <a class="btn btn-primary" href="/index.php">Kembali ke Beranda</a>
      <a class="btn btn-secondary" href="/lacak.php">Lacak Pengaduan</a>
    </div>
  </div>
</section>
<?php
require dirname(__DIR__) . '/layouts/footer.php';
