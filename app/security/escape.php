<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function e_nl2br(?string $value): string
{
    return nl2br(e($value), false);
}
