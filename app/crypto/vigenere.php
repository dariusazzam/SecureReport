<?php
declare(strict_types=1);

function vigenere_validate_key(string $key): string
{
    $normalized = strtoupper(trim($key));
    if ($normalized === '' || preg_match('/^[A-Z]+$/', $normalized) !== 1) {
        throw new InvalidArgumentException('Kunci Vigenère harus berupa huruf A-Z yang tidak kosong.');
    }

    return $normalized;
}

function vigenere_generate_key(int $length = 64): string
{
    if ($length < 1) {
        throw new InvalidArgumentException('Panjang kunci minimal 1 karakter.');
    }

    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $key = '';
    for ($i = 0; $i < $length; $i++) {
        $key .= $alphabet[random_int(0, 25)];
    }

    return $key;
}

function vigenere_encrypt(string $plaintext, string $key): string
{
    $normalizedKey = vigenere_validate_key($key);
    if ($plaintext === '') {
        return '';
    }

    $keyLen = strlen($normalizedKey);
    $keyIndex = 0;
    $length = strlen($plaintext);
    $result = '';

    
    
    for ($i = 0; $i < $length; $i++) {
        $ch = $plaintext[$i];
        $ord = ord($ch);

        if ($ord >= 65 && $ord <= 90) {
            $p = $ord - 65;
            $k = ord($normalizedKey[$keyIndex % $keyLen]) - 65;
            $c = ($p + $k) % 26;
            $result .= chr($c + 65);
            $keyIndex++;
        } elseif ($ord >= 97 && $ord <= 122) {
            $p = $ord - 97;
            $k = ord($normalizedKey[$keyIndex % $keyLen]) - 65;
            $c = ($p + $k) % 26;
            $result .= chr($c + 97);
            $keyIndex++;
        } else {
            $result .= $ch;
        }
    }

    return $result;
}

function vigenere_decrypt(string $ciphertext, string $key): string
{
    $normalizedKey = vigenere_validate_key($key);
    if ($ciphertext === '') {
        return '';
    }

    $keyLen = strlen($normalizedKey);
    $keyIndex = 0;
    $length = strlen($ciphertext);
    $result = '';

    for ($i = 0; $i < $length; $i++) {
        $ch = $ciphertext[$i];
        $ord = ord($ch);

        if ($ord >= 65 && $ord <= 90) {
            $c = $ord - 65;
            $k = ord($normalizedKey[$keyIndex % $keyLen]) - 65;
            $p = ($c - $k + 26) % 26;
            $result .= chr($p + 65);
            $keyIndex++;
        } elseif ($ord >= 97 && $ord <= 122) {
            $c = $ord - 97;
            $k = ord($normalizedKey[$keyIndex % $keyLen]) - 65;
            $p = ($c - $k + 26) % 26;
            $result .= chr($p + 97);
            $keyIndex++;
        } else {
            $result .= $ch;
        }
    }

    return $result;
}
