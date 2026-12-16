<?php
declare(strict_types=1);

$activityLabels = [
    'submitted' => 'Pengaduan Diajukan',
    'processing_started' => 'Penanganan Dimulai',
    'officer_reply' => 'Tanggapan Petugas',
    'student_reply' => 'Tanggapan Mahasiswa Anonim',
    'solution_given' => 'Solusi Resmi Diberikan',
    'solution_accepted' => 'Solusi Diterima oleh Pelapor',
    'issue_unresolved' => 'Masalah Dinyatakan Belum Terselesaikan',
    'rejected' => 'Pengaduan Ditolak',
    'auto_closed' => 'Ditutup Otomatis (Tenggat 72 Jam Terlewati)',
];

$roleLabels = [
    'student' => 'Mahasiswa Anonim',
    'officer' => 'Petugas',
    'system' => 'Sistem',
];
?>
<ol class="activity-timeline" aria-label="Riwayat aktivitas tiket">
  <?php foreach ($activities as $act): ?>
    <?php
      $type = (string) $act['activity_type'];
      $role = (string) $act['actor_role'];
      $label = $activityLabels[$type] ?? $type;
      $actor = $roleLabels[$role] ?? $role;
      if ($role === 'officer' && !empty($act['officer_name'])) {
          $actor .= ' (' . $act['officer_name'] . ')';
      }
      $isHighlight = in_array($type, ['solution_given', 'solution_accepted', 'rejected', 'auto_closed'], true);
    ?>
    <li class="timeline-entry <?= $isHighlight ? 'is-highlight' : '' ?> timeline-role-<?= e($role) ?>">
      <div class="timeline-header">
        <div class="timeline-title-group">
          <span class="timeline-event"><?= e($label) ?></span>
          <span class="timeline-actor"><?= e($actor) ?></span>
        </div>
        <time class="timeline-time" datetime="<?= e($act['created_at']) ?>">
          <?= e(format_datetime_id($act['created_at'])) ?>
        </time>
      </div>

      <?php if ($act['content'] !== null && trim((string) $act['content']) !== ''): ?>
        <div class="timeline-body prose-box"><?= e_nl2br($act['content']) ?></div>
      <?php endif; ?>

      <?php if (!empty($act['attachments'])): ?>
        <div class="attachment-strip" aria-label="Lampiran gambar">
          <?php foreach ($act['attachments'] as $att): ?>
            <a
              href="/lampiran.php?id=<?= (int) $att['id'] ?>"
              target="_blank"
              rel="noopener noreferrer"
              class="attachment-thumb-link"
              title="Buka lampiran gambar (<?= (int) $att['width'] ?>x<?= (int) $att['height'] ?>)"
            >
              <img
                src="/lampiran.php?id=<?= (int) $att['id'] ?>"
                alt="Lampiran gambar tiket"
                class="attachment-thumb"
                loading="lazy"
              >
              <span class="attachment-meta"><?= (int) $att['width'] ?>&times;<?= (int) $att['height'] ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </li>
  <?php endforeach; ?>
</ol>
