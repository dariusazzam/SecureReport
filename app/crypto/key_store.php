<?php
declare(strict_types=1);

function key_store_validate_id(string $keyId): string
{
    $normalized = strtolower(trim($keyId));
    if (preg_match('/^[a-f0-9]{32}$/', $normalized) !== 1) {
        throw new InvalidArgumentException('Format identifier kunci tidak valid.');
    }

    return $normalized;
}

function key_store_path(string $keyId): string
{
    $validId = key_store_validate_id($keyId);
    $keysDir = (string) app_config('paths.keys_dir', dirname(__DIR__, 2) . '/storage/keys');

    if (!is_dir($keysDir)) {
        if (!mkdir($keysDir, 0750, true) && !is_dir($keysDir)) {
            throw new RuntimeException('Direktori penyimpanan kunci tidak dapat dibuat.');
        }
    }

    return rtrim($keysDir, '/\\') . DIRECTORY_SEPARATOR . $validId . '.key';
}

function key_store_create_immutable(?int $keyLength = null): array
{
    $len = $keyLength ?? (int) app_config('security.vigenere_key_length', 64);
    $key = vigenere_generate_key($len);
    $keyId = bin2hex(random_bytes(16));
    $targetPath = key_store_path($keyId);

    if (file_exists($targetPath)) {
        throw new RuntimeException('Konflik identifier kunci acak.');
    }

    $payload = json_encode([
        'v' => 1,
        'key' => $key,
    ], JSON_THROW_ON_ERROR);

    $tmpPath = $targetPath . '.tmp.' . bin2hex(random_bytes(4));
    $written = @file_put_contents($tmpPath, $payload, LOCK_EX);
    if ($written === false || $written !== strlen($payload)) {
        @unlink($tmpPath);
        throw new RuntimeException('Gagal menulis file kunci sementara.');
    }

    @chmod($tmpPath, 0600);
    if (!@rename($tmpPath, $targetPath)) {
        @unlink($tmpPath);
        throw new RuntimeException('Gagal memindahkan file kunci ke lokasi permanen.');
    }

    return [
        'key_id' => $keyId,
        'key' => $key,
    ];
}

function key_store_load_key(string $keyId): string
{
    $path = key_store_path($keyId);
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('Kunci enkripsi konten tidak ditemukan.');
    }

    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        throw new RuntimeException('Kunci enkripsi konten tidak dapat dibaca.');
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !isset($decoded['key']) || !is_string($decoded['key'])) {
        throw new RuntimeException('Format kunci enkripsi konten rusak.');
    }

    return vigenere_validate_key($decoded['key']);
}

function key_store_delete(string $keyId): void
{
    try {
        $path = key_store_path($keyId);
        if (is_file($path)) {
            @unlink($path);
        }
    } catch (Throwable) {
        
    }
}

function key_store_delete_many(array $keyIds): void
{
    foreach ($keyIds as $keyId) {
        if (is_string($keyId) && $keyId !== '') {
            key_store_delete($keyId);
        }
    }
}
