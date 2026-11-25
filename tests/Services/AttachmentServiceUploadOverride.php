<?php

declare(strict_types=1);

namespace Dental\Services;

function is_uploaded_file(string $filename): bool
{
    return is_file($filename);
}

function move_uploaded_file(string $from, string $to): bool
{
    return rename($from, $to);
}