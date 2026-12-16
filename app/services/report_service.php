<?php
declare(strict_types=1);

function report_now(?DateTimeImmutable $now = null): DateTimeImmutable
{
    return $now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
}

function report_process_auto_close(PDO $pdo, ?int $reportId = null, ?DateTimeImmutable $now = null): int
{
    $currentTime = report_now($now);
    $nowStr = $currentTime->format('Y-m-d H:i:s');

    $sql = "SELECT id FROM reports
            WHERE status = 'Menunggu Konfirmasi'
              AND confirmation_deadline_at IS NOT NULL
              AND confirmation_deadline_at <= :now_ts";
    $params = [':now_ts' => $nowStr];

    if ($reportId !== null) {
        $sql .= ' AND id = :report_id';
        $params[':report_id'] = $reportId;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $candidateIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $closedCount = 0;
    foreach ($candidateIds as $cid) {
        $closedCount += report_auto_close_single($pdo, (int) $cid, $currentTime);
    }

    return $closedCount;
}

function report_auto_close_single(PDO $pdo, int $reportId, DateTimeImmutable $now): int
{
    $nowStr = $now->format('Y-m-d H:i:s');
    $manageTx = !$pdo->inTransaction();

    try {
        if ($manageTx) {
            $pdo->beginTransaction();
        }

        $lockStmt = $pdo->prepare(
            'SELECT id, status, confirmation_deadline_at
             FROM reports
             WHERE id = :id
             FOR UPDATE'
        );
        $lockStmt->execute([':id' => $reportId]);
        $row = $lockStmt->fetch();

        if (
            !$row ||
            $row['status'] !== 'Menunggu Konfirmasi' ||
            empty($row['confirmation_deadline_at']) ||
            (string) $row['confirmation_deadline_at'] > $nowStr
        ) {
            if ($manageTx && $pdo->inTransaction()) {
                $pdo->commit();
            }
            return 0;
        }

        $updateStmt = $pdo->prepare(
            "UPDATE reports
             SET status = 'Selesai',
                 closed_at = :closed_at,
                 closure_type = 'auto_closed_72h',
                 has_unread_student_reply = 0
             WHERE id = :id"
        );
        $updateStmt->execute([
            ':closed_at' => $nowStr,
            ':id' => $reportId,
        ]);

        $actStmt = $pdo->prepare(
            "INSERT INTO report_activities
             (report_id, activity_type, actor_role, officer_id, content_ciphertext, content_key_id, created_at)
             VALUES
             (:report_id, 'auto_closed', 'system', NULL, NULL, NULL, :created_at)"
        );
        $actStmt->execute([
            ':report_id' => $reportId,
            ':created_at' => $nowStr,
        ]);

        if ($manageTx) {
            $pdo->commit();
        }
        return 1;
    } catch (Throwable $e) {
        if ($manageTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function report_create(
    PDO $pdo,
    string $category,
    string $title,
    string $body,
    array $attachments = [],
    ?DateTimeImmutable $now = null
): array {
    $currentTime = report_now($now);
    $nowStr = $currentTime->format('Y-m-d H:i:s');

    $trackingCode = bin2hex(random_bytes(16));
    $trackingHash = hash('sha256', $trackingCode);
    $reportCode = 'SR-' . $currentTime->format('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));

    $createdKeys = [];

    try {
        $titleKeyBundle = key_store_create_immutable();
        $createdKeys[] = $titleKeyBundle['key_id'];

        $bodyKeyBundle = key_store_create_immutable();
        $createdKeys[] = $bodyKeyBundle['key_id'];

        $titleCipher = vigenere_encrypt($title, $titleKeyBundle['key']);
        $bodyCipher = vigenere_encrypt($body, $bodyKeyBundle['key']);

        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "INSERT INTO reports
             (report_code, tracking_hash, category, status, title_ciphertext, title_key_id,
              body_ciphertext, body_key_id, created_at, updated_at)
             VALUES
             (:report_code, :tracking_hash, :category, 'Diajukan', :title_ciphertext, :title_key_id,
              :body_ciphertext, :body_key_id, :created_at, :updated_at)"
        );
        $stmt->execute([
            ':report_code' => $reportCode,
            ':tracking_hash' => $trackingHash,
            ':category' => $category,
            ':title_ciphertext' => $titleCipher,
            ':title_key_id' => $titleKeyBundle['key_id'],
            ':body_ciphertext' => $bodyCipher,
            ':body_key_id' => $bodyKeyBundle['key_id'],
            ':created_at' => $nowStr,
            ':updated_at' => $nowStr,
        ]);

        $reportId = (int) $pdo->lastInsertId();

        $actStmt = $pdo->prepare(
            "INSERT INTO report_activities
             (report_id, activity_type, actor_role, officer_id, content_ciphertext, content_key_id, created_at)
             VALUES
             (:report_id, 'submitted', 'student', NULL, NULL, NULL, :created_at)"
        );
        $actStmt->execute([
            ':report_id' => $reportId,
            ':created_at' => $nowStr,
        ]);
        $activityId = (int) $pdo->lastInsertId();

        attachment_insert_records($pdo, $reportId, $activityId, $attachments);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        key_store_delete_many($createdKeys);
        throw $e;
    }

    return [
        'id' => $reportId,
        'tracking_code' => $trackingCode,
        'report_code' => $reportCode,
        'category' => $category,
        'created_at' => $nowStr,
    ];
}

function report_verify_tracking_code(PDO $pdo, string $trackingCode): ?array
{
    $trackingHash = hash('sha256', $trackingCode);
    $stmt = $pdo->prepare('SELECT id, report_code FROM reports WHERE tracking_hash = :hash LIMIT 1');
    $stmt->execute([':hash' => $trackingHash]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'report_code' => (string) $row['report_code'],
    ];
}

function report_load_activities(PDO $pdo, int $reportId): array
{
    $actStmt = $pdo->prepare(
        'SELECT a.id, a.activity_type, a.actor_role, a.content_ciphertext, a.content_key_id, a.created_at,
                o.full_name AS officer_name
         FROM report_activities a
         LEFT JOIN officers o ON o.id = a.officer_id
         WHERE a.report_id = :report_id
         ORDER BY a.created_at ASC, a.id ASC'
    );
    $actStmt->execute([':report_id' => $reportId]);
    $rows = $actStmt->fetchAll();

    $attStmt = $pdo->prepare(
        'SELECT id, activity_id, mime_type, file_size, width, height
         FROM report_attachments
         WHERE report_id = :report_id
         ORDER BY id ASC'
    );
    $attStmt->execute([':report_id' => $reportId]);
    $attByActivity = [];
    foreach ($attStmt->fetchAll() as $att) {
        $aid = (int) ($att['activity_id'] ?? 0);
        $attByActivity[$aid][] = [
            'id' => (int) $att['id'],
            'mime_type' => (string) $att['mime_type'],
            'file_size' => (int) $att['file_size'],
            'width' => (int) $att['width'],
            'height' => (int) $att['height'],
        ];
    }

    $activities = [];
    foreach ($rows as $row) {
        $contentPlain = null;
        if ($row['content_ciphertext'] !== null && $row['content_ciphertext'] !== '') {
            $keyId = (string) ($row['content_key_id'] ?? '');
            if ($keyId === '') {
                throw new RuntimeException('Referensi kunci aktivitas tidak ditemukan.');
            }
            $key = key_store_load_key($keyId);
            $contentPlain = vigenere_decrypt((string) $row['content_ciphertext'], $key);
        }

        $aid = (int) $row['id'];
        $activities[] = [
            'id' => $aid,
            'activity_type' => (string) $row['activity_type'],
            'actor_role' => (string) $row['actor_role'],
            'officer_name' => $row['officer_name'] !== null ? (string) $row['officer_name'] : null,
            'content' => $contentPlain,
            'created_at' => (string) $row['created_at'],
            'attachments' => $attByActivity[$aid] ?? [],
        ];
    }

    return $activities;
}

function report_get_full_detail(PDO $pdo, int $reportId, ?DateTimeImmutable $now = null): ?array
{
    report_process_auto_close($pdo, $reportId, $now);

    $stmt = $pdo->prepare(
        'SELECT r.id, r.report_code, r.category, r.status,
                r.title_ciphertext, r.title_key_id,
                r.body_ciphertext, r.body_key_id,
                r.has_unread_student_reply,
                r.solution_given_at, r.confirmation_deadline_at,
                r.closed_at, r.closure_type,
                r.created_at, r.updated_at,
                o.full_name AS officer_name
         FROM reports r
         LEFT JOIN officers o ON o.id = r.handled_by
         WHERE r.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $reportId]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $titleKey = key_store_load_key((string) $row['title_key_id']);
    $bodyKey = key_store_load_key((string) $row['body_key_id']);

    $activities = report_load_activities($pdo, $reportId);

    $latestSolution = null;
    $closureReason = null;
    $initialAttachments = [];

    foreach ($activities as $act) {
        if ($act['activity_type'] === 'submitted') {
            $initialAttachments = $act['attachments'];
        }
        if ($act['activity_type'] === 'solution_given') {
            $latestSolution = $act;
        }
        if ($act['activity_type'] === 'rejected') {
            $closureReason = $act['content'];
        }
    }

    return [
        'id' => (int) $row['id'],
        'report_code' => (string) $row['report_code'],
        'category' => (string) $row['category'],
        'status' => (string) $row['status'],
        'title' => vigenere_decrypt((string) $row['title_ciphertext'], $titleKey),
        'body' => vigenere_decrypt((string) $row['body_ciphertext'], $bodyKey),
        'officer_name' => $row['officer_name'] !== null ? (string) $row['officer_name'] : null,
        'has_unread_student_reply' => (int) $row['has_unread_student_reply'] === 1,
        'solution_given_at' => $row['solution_given_at'] !== null ? (string) $row['solution_given_at'] : null,
        'confirmation_deadline_at' => $row['confirmation_deadline_at'] !== null ? (string) $row['confirmation_deadline_at'] : null,
        'closed_at' => $row['closed_at'] !== null ? (string) $row['closed_at'] : null,
        'closure_type' => $row['closure_type'] !== null ? (string) $row['closure_type'] : null,
        'closure_reason' => $closureReason,
        'latest_solution' => $latestSolution,
        'initial_attachments' => $initialAttachments,
        'activities' => $activities,
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function report_mark_student_reply_read(PDO $pdo, int $reportId): void
{
    $stmt = $pdo->prepare('UPDATE reports SET has_unread_student_reply = 0 WHERE id = :id AND has_unread_student_reply = 1');
    $stmt->execute([':id' => $reportId]);
}

function report_list_for_officer(PDO $pdo, array $filters, ?DateTimeImmutable $now = null): array
{
    report_process_auto_close($pdo, null, $now);

    $where = [];
    $params = [];

    if (!empty($filters['status']) && in_array($filters['status'], report_allowed_statuses(), true)) {
        $where[] = 'r.status = :status';
        $params[':status'] = $filters['status'];
    }

    if (!empty($filters['category']) && in_array($filters['category'], report_allowed_categories(), true)) {
        $where[] = 'r.category = :category';
        $params[':category'] = $filters['category'];
    }

    if (!empty($filters['q'])) {
        $escapedQ = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $filters['q']);
        $where[] = 'r.report_code LIKE :q';
        $params[':q'] = '%' . $escapedQ . '%';
    }

    if (!empty($filters['date_from'])) {
        $where[] = 'r.created_at >= :date_from';
        $params[':date_from'] = $filters['date_from'] . ' 00:00:00';
    }

    if (!empty($filters['date_to'])) {
        $where[] = 'r.created_at <= :date_to';
        $params[':date_to'] = $filters['date_to'] . ' 23:59:59';
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM reports r {$whereSql}");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 15)));
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($totalPages, (int) ($filters['page'] ?? 1)));
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT r.id, r.report_code, r.category, r.status,
                   r.title_ciphertext, r.title_key_id,
                   r.has_unread_student_reply, r.confirmation_deadline_at,
                   r.created_at, r.updated_at
            FROM reports r
            {$whereSql}
            ORDER BY r.has_unread_student_reply DESC, r.updated_at DESC, r.id DESC
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();
    $items = [];

    foreach ($rows as $row) {
        $titlePlain = '[Judul tidak dapat didekripsi: kunci tidak tersedia]';
        try {
            $tKey = key_store_load_key((string) $row['title_key_id']);
            $titlePlain = vigenere_decrypt((string) $row['title_ciphertext'], $tKey);
        } catch (Throwable $e) {
            app_log_error('dashboard_decrypt_title', $e);
        }

        $items[] = [
            'id' => (int) $row['id'],
            'report_code' => (string) $row['report_code'],
            'category' => (string) $row['category'],
            'status' => (string) $row['status'],
            'title' => $titlePlain,
            'has_unread_student_reply' => (int) $row['has_unread_student_reply'] === 1,
            'confirmation_deadline_at' => $row['confirmation_deadline_at'] !== null ? (string) $row['confirmation_deadline_at'] : null,
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }

    $counts = [
        'Diajukan' => 0,
        'Diproses' => 0,
        'Menunggu Konfirmasi' => 0,
        'Selesai' => 0,
        'Ditolak' => 0,
    ];
    $summaryStmt = $pdo->query('SELECT status, COUNT(*) AS total FROM reports GROUP BY status');
    foreach ($summaryStmt->fetchAll() as $summaryRow) {
        $st = (string) $summaryRow['status'];
        if (array_key_exists($st, $counts)) {
            $counts[$st] = (int) $summaryRow['total'];
        }
    }

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => $totalPages,
        'counts' => $counts,
    ];
}

function report_student_action(
    PDO $pdo,
    int $reportId,
    string $action,
    string $content = '',
    array $attachments = [],
    ?DateTimeImmutable $now = null
): void {
    $currentTime = report_now($now);
    $nowStr = $currentTime->format('Y-m-d H:i:s');
    $createdKeys = [];

    try {
        $pdo->beginTransaction();

        
        report_auto_close_single($pdo, $reportId, $currentTime);

        $lockStmt = $pdo->prepare('SELECT id, status FROM reports WHERE id = :id FOR UPDATE');
        $lockStmt->execute([':id' => $reportId]);
        $report = $lockStmt->fetch();

        if (!$report) {
            throw new InvalidArgumentException('Tiket pengaduan tidak ditemukan.');
        }

        $status = (string) $report['status'];

        if (in_array($status, ['Selesai', 'Ditolak'], true)) {
            throw new InvalidArgumentException('Tiket sudah ditutup dan tidak dapat diubah atau ditanggapi lagi.');
        }

        if ($action === 'reply') {
            if (!in_array($status, ['Diajukan', 'Diproses'], true)) {
                throw new InvalidArgumentException('Tanggapan tambahan hanya dapat dikirim saat tiket berstatus Diajukan atau Diproses.');
            }
            if (mb_strlen(trim($content), 'UTF-8') < 5 || mb_strlen($content, 'UTF-8') > 5000) {
                throw new InvalidArgumentException('Tanggapan harus berisi 5 hingga 5.000 karakter.');
            }

            $keyBundle = key_store_create_immutable();
            $createdKeys[] = $keyBundle['key_id'];
            $cipher = vigenere_encrypt($content, $keyBundle['key']);

            $actStmt = $pdo->prepare(
                "INSERT INTO report_activities
                 (report_id, activity_type, actor_role, officer_id, content_ciphertext, content_key_id, created_at)
                 VALUES (:rid, 'student_reply', 'student', NULL, :cipher, :kid, :created_at)"
            );
            $actStmt->execute([
                ':rid' => $reportId,
                ':cipher' => $cipher,
                ':kid' => $keyBundle['key_id'],
                ':created_at' => $nowStr,
            ]);
            $activityId = (int) $pdo->lastInsertId();
            attachment_insert_records($pdo, $reportId, $activityId, $attachments);

            $upStmt = $pdo->prepare('UPDATE reports SET has_unread_student_reply = 1, updated_at = :now WHERE id = :id');
            $upStmt->execute([':now' => $nowStr, ':id' => $reportId]);
        } elseif ($action === 'accept_solution') {
            if ($status !== 'Menunggu Konfirmasi') {
                throw new InvalidArgumentException('Konfirmasi penyelesaian hanya tersedia saat tiket Menunggu Konfirmasi.');
            }

            $upStmt = $pdo->prepare(
                "UPDATE reports
                 SET status = 'Selesai',
                     closed_at = :now,
                     closure_type = 'confirmed_by_student',
                     has_unread_student_reply = 0,
                     updated_at = :now2
                 WHERE id = :id"
            );
            $upStmt->execute([':now' => $nowStr, ':now2' => $nowStr, ':id' => $reportId]);

            $actStmt = $pdo->prepare(
                "INSERT INTO report_activities
                 (report_id, activity_type, actor_role, officer_id, content_ciphertext, content_key_id, created_at)
                 VALUES (:rid, 'solution_accepted', 'student', NULL, NULL, NULL, :created_at)"
            );
            $actStmt->execute([':rid' => $reportId, ':created_at' => $nowStr]);
        } elseif ($action === 'reject_solution') {
            if ($status !== 'Menunggu Konfirmasi') {
                throw new InvalidArgumentException('Pernyataan masalah belum selesai hanya tersedia saat tiket Menunggu Konfirmasi.');
            }
            if (mb_strlen(trim($content), 'UTF-8') < 10 || mb_strlen($content, 'UTF-8') > 5000) {
                throw new InvalidArgumentException('Alasan mengapa masalah belum terselesaikan wajib diisi minimal 10 karakter.');
            }

            $keyBundle = key_store_create_immutable();
            $createdKeys[] = $keyBundle['key_id'];
            $cipher = vigenere_encrypt($content, $keyBundle['key']);

            $upStmt = $pdo->prepare(
                "UPDATE reports
                 SET status = 'Diproses',
                     solution_given_at = NULL,
                     confirmation_deadline_at = NULL,
                     has_unread_student_reply = 1,
                     updated_at = :now
                 WHERE id = :id"
            );
            $upStmt->execute([':now' => $nowStr, ':id' => $reportId]);

            $actStmt = $pdo->prepare(
                "INSERT INTO report_activities
                 (report_id, activity_type, actor_role, officer_id, content_ciphertext, content_key_id, created_at)
                 VALUES (:rid, 'issue_unresolved', 'student', NULL, :cipher, :kid, :created_at)"
            );
            $actStmt->execute([
                ':rid' => $reportId,
                ':cipher' => $cipher,
                ':kid' => $keyBundle['key_id'],
                ':created_at' => $nowStr,
            ]);
            $activityId = (int) $pdo->lastInsertId();
            attachment_insert_records($pdo, $reportId, $activityId, $attachments);
        } else {
            throw new InvalidArgumentException('Tindakan tidak dikenal.');
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        key_store_delete_many($createdKeys);
        throw $e;
    }
}

function report_officer_action(
    PDO $pdo,
    int $reportId,
    int $officerId,
    string $action,
    string $content = '',
    array $attachments = [],
    ?DateTimeImmutable $now = null
): void {
    $currentTime = report_now($now);
    $nowStr = $currentTime->format('Y-m-d H:i:s');
    $createdKeys = [];

    try {
        $pdo->beginTransaction();

        report_auto_close_single($pdo, $reportId, $currentTime);

        $lockStmt = $pdo->prepare('SELECT id, status FROM reports WHERE id = :id FOR UPDATE');
        $lockStmt->execute([':id' => $reportId]);
        $report = $lockStmt->fetch();

        if (!$report) {
            throw new InvalidArgumentException('Tiket pengaduan tidak ditemukan.');
        }

        $status = (string) $report['status'];

        if (in_array($status, ['Selesai', 'Ditolak'], true)) {
            throw new InvalidArgumentException('Tiket berstatus final tidak dapat diubah atau ditanggapi kembali.');
        }

        if ($action === 'start_processing') {
            if ($status !== 'Diajukan') {
                throw new InvalidArgumentException('Penanganan hanya dapat dimulai dari status Diajukan.');
            }

            $upStmt = $pdo->prepare(
                "UPDATE reports
                 SET status = 'Diproses', handled_by = :oid, has_unread_student_reply = 0, updated_at = :now
                 WHERE id = :id"
            );
            $upStmt->execute([':oid' => $officerId, ':now' => $nowStr, ':id' => $reportId]);

            $actStmt = $pdo->prepare(
                "INSERT INTO report_activities
                 (report_id, activity_type, actor_role, officer_id, content_ciphertext, content_key_id, created_at)
                 VALUES (:rid, 'processing_started', 'officer', :oid, NULL, NULL, :created_at)"
            );
            $actStmt->execute([':rid' => $reportId, ':oid' => $officerId, ':created_at' => $nowStr]);
        } elseif ($action === 'reply') {
            if (!in_array($status, ['Diajukan', 'Diproses'], true)) {
                throw new InvalidArgumentException('Tanggapan petugas hanya dapat dikirim saat tiket berstatus Diajukan atau Diproses.');
            }
            if (mb_strlen(trim($content), 'UTF-8') < 5 || mb_strlen($content, 'UTF-8') > 5000) {
                throw new InvalidArgumentException('Tanggapan harus berisi 5 hingga 5.000 karakter.');
            }

            $keyBundle = key_store_create_immutable();
            $createdKeys[] = $keyBundle['key_id'];
            $cipher = vigenere_encrypt($content, $keyBundle['key']);

            $upStmt = $pdo->prepare(
                'UPDATE reports SET handled_by = :oid, has_unread_student_reply = 0, updated_at = :now WHERE id = :id'
            );
            $upStmt->execute([':oid' => $officerId, ':now' => $nowStr, ':id' => $reportId]);

            $actStmt = $pdo->prepare(
                "INSERT INTO report_activities
                 (report_id, activity_type, actor_role, officer_id, content_ciphertext, content_key_id, created_at)
                 VALUES (:rid, 'officer_reply', 'officer', :oid, :cipher, :kid, :created_at)"
            );
            $actStmt->execute([
                ':rid' => $reportId,
                ':oid' => $officerId,
                ':cipher' => $cipher,
                ':kid' => $keyBundle['key_id'],
                ':created_at' => $nowStr,
            ]);
            $activityId = (int) $pdo->lastInsertId();
            attachment_insert_records($pdo, $reportId, $activityId, $attachments);
        } elseif ($action === 'give_solution') {
            if ($status !== 'Diproses') {
                throw new InvalidArgumentException('Solusi resmi hanya dapat diberikan ketika tiket berstatus Diproses.');
            }
            if (mb_strlen(trim($content), 'UTF-8') < 10 || mb_strlen($content, 'UTF-8') > 5000) {
                throw new InvalidArgumentException('Solusi resmi wajib diisi minimal 10 karakter.');
            }

            $deadlineStr = $currentTime->modify('+72 hours')->format('Y-m-d H:i:s');
            $keyBundle = key_store_create_immutable();
            $createdKeys[] = $keyBundle['key_id'];
            $cipher = vigenere_encrypt($content, $keyBundle['key']);

            $upStmt = $pdo->prepare(
                "UPDATE reports
                 SET status = 'Menunggu Konfirmasi',
                     handled_by = :oid,
                     has_unread_student_reply = 0,
                     solution_given_at = :sol_at,
                     confirmation_deadline_at = :deadline_at,
                     updated_at = :now
                 WHERE id = :id"
            );
            $upStmt->execute([
                ':oid' => $officerId,
                ':sol_at' => $nowStr,
                ':deadline_at' => $deadlineStr,
                ':now' => $nowStr,
                ':id' => $reportId,
            ]);

            $actStmt = $pdo->prepare(
                "INSERT INTO report_activities
                 (report_id, activity_type, actor_role, officer_id, content_ciphertext, content_key_id, created_at)
                 VALUES (:rid, 'solution_given', 'officer', :oid, :cipher, :kid, :created_at)"
            );
            $actStmt->execute([
                ':rid' => $reportId,
                ':oid' => $officerId,
                ':cipher' => $cipher,
                ':kid' => $keyBundle['key_id'],
                ':created_at' => $nowStr,
            ]);
            $activityId = (int) $pdo->lastInsertId();
            attachment_insert_records($pdo, $reportId, $activityId, $attachments);
        } elseif ($action === 'reject') {
            if (!in_array($status, ['Diajukan', 'Diproses'], true)) {
                throw new InvalidArgumentException('Penolakan hanya dapat dilakukan dari status Diajukan atau Diproses.');
            }
            if (mb_strlen(trim($content), 'UTF-8') < 10 || mb_strlen($content, 'UTF-8') > 5000) {
                throw new InvalidArgumentException('Alasan penolakan wajib diisi minimal 10 karakter.');
            }

            $keyBundle = key_store_create_immutable();
            $createdKeys[] = $keyBundle['key_id'];
            $cipher = vigenere_encrypt($content, $keyBundle['key']);

            $upStmt = $pdo->prepare(
                "UPDATE reports
                 SET status = 'Ditolak',
                     handled_by = :oid,
                     has_unread_student_reply = 0,
                     closed_at = :closed_at,
                     closure_type = 'rejected_by_officer',
                     updated_at = :now
                 WHERE id = :id"
            );
            $upStmt->execute([
                ':oid' => $officerId,
                ':closed_at' => $nowStr,
                ':now' => $nowStr,
                ':id' => $reportId,
            ]);

            $actStmt = $pdo->prepare(
                "INSERT INTO report_activities
                 (report_id, activity_type, actor_role, officer_id, content_ciphertext, content_key_id, created_at)
                 VALUES (:rid, 'rejected', 'officer', :oid, :cipher, :kid, :created_at)"
            );
            $actStmt->execute([
                ':rid' => $reportId,
                ':oid' => $officerId,
                ':cipher' => $cipher,
                ':kid' => $keyBundle['key_id'],
                ':created_at' => $nowStr,
            ]);
            $activityId = (int) $pdo->lastInsertId();
            attachment_insert_records($pdo, $reportId, $activityId, $attachments);
        } else {
            throw new InvalidArgumentException('Tindakan petugas tidak valid.');
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        key_store_delete_many($createdKeys);
        throw $e;
    }
}
