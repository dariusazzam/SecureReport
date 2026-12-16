<?php
declare(strict_types=1);

const ATTACHMENT_MAX_FILES = 3;
const ATTACHMENT_MAX_BYTES = 5242880; 
const ATTACHMENT_MAX_DIMENSION = 6000;
const ATTACHMENT_MAX_PIXELS = 25000000; 

function attachment_storage_dir(): string
{
    $dir = (string) app_config('paths.attachments_dir', dirname(__DIR__, 2) . '/storage/attachments');
    if (!is_dir($dir)) {
        if (!mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Direktori penyimpanan lampiran tidak dapat dibuat.');
        }
    }

    return rtrim($dir, '/\\');
}

function attachment_file_path(string $storedFilename): string
{
    $normalized = strtolower(trim($storedFilename));
    if (preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', $normalized) !== 1) {
        throw new InvalidArgumentException('Nama file lampiran tidak valid.');
    }

    return attachment_storage_dir() . DIRECTORY_SEPARATOR . $normalized;
}

function attachment_normalize_files_input(?array $filesInput): array
{
    if ($filesInput === null || !isset($filesInput['error'])) {
        return [];
    }

    $normalized = [];
    if (is_array($filesInput['error'])) {
        $count = count($filesInput['error']);
        for ($i = 0; $i < $count; $i++) {
            $err = (int) ($filesInput['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $normalized[] = [
                'name' => (string) ($filesInput['name'][$i] ?? ''),
                'tmp_name' => (string) ($filesInput['tmp_name'][$i] ?? ''),
                'error' => $err,
                'size' => (int) ($filesInput['size'][$i] ?? 0),
            ];
        }
    } else {
        $err = (int) $filesInput['error'];
        if ($err !== UPLOAD_ERR_NO_FILE) {
            $normalized[] = [
                'name' => (string) ($filesInput['name'] ?? ''),
                'tmp_name' => (string) ($filesInput['tmp_name'] ?? ''),
                'error' => $err,
                'size' => (int) ($filesInput['size'] ?? 0),
            ];
        }
    }

    return $normalized;
}

function attachment_validate_and_store_batch(?array $filesInput, bool $requireUploadedFile = true): array
{
    $items = attachment_normalize_files_input($filesInput);
    if (empty($items)) {
        return [];
    }

    if (count($items) > ATTACHMENT_MAX_FILES) {
        throw new InvalidArgumentException('Maksimal 3 gambar dapat dilampirkan dalam satu pengiriman.');
    }

    if (!extension_loaded('gd') || !extension_loaded('fileinfo')) {
        throw new RuntimeException('Ekstensi PHP GD atau Fileinfo belum aktif untuk memproses lampiran.');
    }

    $stored = [];

    try {
        foreach ($items as $item) {
            if ($item['error'] !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Salah satu file gagal diunggah atau melebihi batas ukuran server.');
            }

            $tmpPath = $item['tmp_name'];
            if ($tmpPath === '' || !is_file($tmpPath) || ($requireUploadedFile && !is_uploaded_file($tmpPath))) {
                throw new InvalidArgumentException('Sumber file unggahan tidak valid.');
            }

            $rawSize = filesize($tmpPath);
            if ($rawSize === false || $rawSize <= 0 || $rawSize > ATTACHMENT_MAX_BYTES) {
                throw new InvalidArgumentException('Ukuran setiap gambar harus antara 1 byte hingga 5 MB.');
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->file($tmpPath);
            if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
                throw new InvalidArgumentException('Format gambar hanya mendukung JPG, JPEG, dan PNG.');
            }

            
            $fh = @fopen($tmpPath, 'rb');
            $header = $fh ? fread($fh, 8) : '';
            if ($fh) {
                fclose($fh);
            }
            if ($mime === 'image/jpeg' && substr((string) $header, 0, 3) !== "\xFF\xD8\xFF") {
                throw new InvalidArgumentException('Signature file JPEG tidak valid.');
            }
            if ($mime === 'image/png' && $header !== "\x89PNG\r\n\x1A\n") {
                throw new InvalidArgumentException('Signature file PNG tidak valid.');
            }

            $info = @getimagesize($tmpPath);
            if ($info === false || !isset($info[0], $info[1])) {
                throw new InvalidArgumentException('Dimensi gambar tidak dapat dibaca.');
            }

            $width = (int) $info[0];
            $height = (int) $info[1];
            if (
                $width < 1 || $height < 1 ||
                $width > ATTACHMENT_MAX_DIMENSION || $height > ATTACHMENT_MAX_DIMENSION ||
                ($width * $height) > ATTACHMENT_MAX_PIXELS
            ) {
                throw new InvalidArgumentException('Dimensi gambar melebihi batas aman (maksimal 6000x6000 px / 25 MP).');
            }

            $img = ($mime === 'image/png') ? @imagecreatefrompng($tmpPath) : @imagecreatefromjpeg($tmpPath);
            if ($img === false) {
                throw new InvalidArgumentException('File gambar rusak atau tidak dapat didekodekan.');
            }

            $ext = ($mime === 'image/png') ? 'png' : 'jpg';
            $filename = bin2hex(random_bytes(16)) . '.' . $ext;
            $targetPath = attachment_file_path($filename);
            $tmpOut = $targetPath . '.tmp.' . bin2hex(random_bytes(4));

            $savedOk = false;
            if ($mime === 'image/png') {
                imagealphablending($img, false);
                imagesavealpha($img, true);
                $savedOk = @imagepng($img, $tmpOut, 6);
            } else {
                $savedOk = @imagejpeg($img, $tmpOut, 88);
            }
            imagedestroy($img);

            if (!$savedOk || !is_file($tmpOut)) {
                @unlink($tmpOut);
                throw new RuntimeException('Gagal memproses ulang gambar lampiran.');
            }

            if (!@rename($tmpOut, $targetPath)) {
                @unlink($tmpOut);
                throw new RuntimeException('Gagal menyimpan gambar lampiran.');
            }

            @chmod($targetPath, 0640);
            $finalSize = (int) (filesize($targetPath) ?: 0);

            $stored[] = [
                'stored_filename' => $filename,
                'mime_type' => $mime,
                'file_size' => $finalSize,
                'width' => $width,
                'height' => $height,
            ];
        }
    } catch (Throwable $e) {
        attachment_delete_files($stored);
        throw $e;
    }

    return $stored;
}

function attachment_insert_records(PDO $pdo, int $reportId, ?int $activityId, array $storedItems): void
{
    if (empty($storedItems)) {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO report_attachments
         (report_id, activity_id, stored_filename, mime_type, file_size, width, height)
         VALUES
         (:report_id, :activity_id, :stored_filename, :mime_type, :file_size, :width, :height)'
    );

    foreach ($storedItems as $item) {
        $stmt->execute([
            ':report_id' => $reportId,
            ':activity_id' => $activityId,
            ':stored_filename' => $item['stored_filename'],
            ':mime_type' => $item['mime_type'],
            ':file_size' => $item['file_size'],
            ':width' => $item['width'],
            ':height' => $item['height'],
        ]);
    }
}

function attachment_find_authorized(PDO $pdo, int $attachmentId, ?array $officer, ?array $trackingAuth): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, report_id, stored_filename, mime_type, file_size
         FROM report_attachments
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $attachmentId]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $reportId = (int) $row['report_id'];
    $isOfficer = ($officer !== null);
    $isAuthorizedStudent = ($trackingAuth !== null && (int) $trackingAuth['report_id'] === $reportId);

    if (!$isOfficer && !$isAuthorizedStudent) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'report_id' => $reportId,
        'stored_filename' => (string) $row['stored_filename'],
        'mime_type' => (string) $row['mime_type'],
        'file_size' => (int) $row['file_size'],
    ];
}

function attachment_delete_files(array $storedItems): void
{
    foreach ($storedItems as $item) {
        if (!empty($item['stored_filename'])) {
            try {
                $path = attachment_file_path((string) $item['stored_filename']);
                if (is_file($path)) {
                    @unlink($path);
                }
            } catch (Throwable) {
                
            }
        }
    }
}
