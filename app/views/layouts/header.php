<?php
declare(strict_types=1);

$pageTitle = $pageTitle ?? 'SecureReport';
$activeNav = $activeNav ?? '';
$isOfficerArea = $isOfficerArea ?? false;
$currentOfficer = $currentOfficer ?? null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — SecureReport</title>
  <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
  <a class="skip-link" href="#main-content">Lewati ke konten utama</a>

  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="<?= $isOfficerArea ? '/petugas/dashboard.php' : '/index.php' ?>">
        <svg class="brand-mark" width="28" height="28" viewBox="0 0 28 28" fill="none" aria-hidden="true">
          <rect x="2.5" y="2.5" width="23" height="23" rx="3" stroke="currentColor" stroke-width="1.6"/>
          <path d="M8 9.5H20M8 14H16.5M8 18.5H13.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
          <circle cx="20" cy="18.5" r="2.2" fill="#B48A50"/>
        </svg>
        <span class="brand-text">
          <span class="brand-name">SecureReport</span>
          <span class="brand-tag"><?= $isOfficerArea ? 'Ruang Kerja Petugas' : 'Kanal Pengaduan Mahasiswa' ?></span>
        </span>
      </a>

      <nav class="site-nav" aria-label="Navigasi utama">
        <?php if ($isOfficerArea && $currentOfficer !== null): ?>
          <a href="/petugas/dashboard.php" class="<?= $activeNav === 'dashboard' ? 'is-active' : '' ?>">Daftar Pengaduan</a>
          <a href="/index.php">Situs Publik</a>
          <span class="nav-officer-name"><?= e($currentOfficer['full_name']) ?></span>
          <form method="post" action="/petugas/logout.php" class="nav-logout-form">
            <?= csrf_field() ?>
            <button type="submit" class="btn-link-quiet">Keluar</button>
          </form>
        <?php else: ?>
          <a href="/index.php" class="<?= $activeNav === 'home' ? 'is-active' : '' ?>">Beranda</a>
          <a href="/lapor.php" class="<?= $activeNav === 'lapor' ? 'is-active' : '' ?>">Kirim Pengaduan</a>
          <a href="/lacak.php" class="<?= $activeNav === 'lacak' ? 'is-active' : '' ?>">Lacak Laporan</a>
          <a href="/privasi.php" class="<?= $activeNav === 'privasi' ? 'is-active' : '' ?>">Privasi</a>
          <a href="/petugas/login.php" class="nav-portal <?= $activeNav === 'login' ? 'is-active' : '' ?>">Portal Petugas</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>

  <main id="main-content" class="site-main">
