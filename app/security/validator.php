<?php
declare(strict_types=1);

function report_allowed_categories(): array
{
    return [
        'Akademik',
        'Fasilitas & Sarana Prasarana',
        'Administrasi & Layanan',
        'Etika & Perilaku',
        'Keamanan & Ketertiban',
        'Lainnya',
    ];
}

function report_allowed_statuses(): array
{
    return [
        'Diajukan',
        'Diproses',
        'Menunggu Konfirmasi',
        'Selesai',
        'Ditolak',
    ];
}

function report_status_transitions(): array
{
    return [
        'Diajukan' => ['Diproses', 'Ditolak'],
        'Diproses' => ['Menunggu Konfirmasi', 'Ditolak'],
        'Menunggu Konfirmasi' => ['Selesai', 'Diproses'],
        'Selesai' => [],
        'Ditolak' => [],
    ];
}

function is_valid_status_transition(string $current, string $next): bool
{
    $transitions = report_status_transitions();
    if (!isset($transitions[$current])) {
        return false;
    }

    return in_array($next, $transitions[$current], true);
}

function input_string(array $source, string $key, bool $trim = true): ?string
{
    if (!array_key_exists($key, $source)) {
        return null;
    }

    $value = $source[$key];
    if (!is_string($value)) {
        return null;
    }

    return $trim ? trim($value) : $value;
}

function validate_tracking_code(?string $raw): ?string
{
    if ($raw === null) {
        return null;
    }

    $normalized = strtolower(trim($raw));
    if (strlen($normalized) !== 32 || !ctype_xdigit($normalized)) {
        return null;
    }

    return $normalized;
}

function validate_date_ymd(?string $raw): ?string
{
    if ($raw === null || $raw === '') {
        return null;
    }

    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $raw);
    if ($dt === false || $dt->format('Y-m-d') !== $raw) {
        return null;
    }

    return $raw;
}

function format_datetime_id(?string $datetime): string
{
    if ($datetime === null || trim($datetime) === '') {
        return '-';
    }

    try {
        $tz = new DateTimeZone('Asia/Jakarta');
        $dt = new DateTimeImmutable($datetime, $tz);
        $months = [
            1 => 'Jan',
            2 => 'Feb',
            3 => 'Mar',
            4 => 'Apr',
            5 => 'Mei',
            6 => 'Jun',
            7 => 'Jul',
            8 => 'Agu',
            9 => 'Sep',
            10 => 'Okt',
            11 => 'Nov',
            12 => 'Des',
        ];
        $monthNum = (int) $dt->format('n');
        $monthLabel = $months[$monthNum] ?? $dt->format('M');

        return sprintf(
            '%d %s %s, %s WIB',
            (int) $dt->format('j'),
            $monthLabel,
            $dt->format('Y'),
            $dt->format('H.i')
        );
    } catch (Throwable) {
        return $datetime;
    }
}
