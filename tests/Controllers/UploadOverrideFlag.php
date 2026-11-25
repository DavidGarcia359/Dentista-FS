<?php

declare(strict_types=1);

namespace Dental\Services;

/**
 * Variante con interruptor del override de subida para CLI.
 * Solo se activa durante la prueba que necesita guardar un archivo real,
 * así el resto de la suite sigue viendo el comportamiento nativo.
 */
function is_uploaded_file(string $filename): bool
{
    return ($GLOBALS['dental_fs_test_upload_enabled'] ?? false) && is_file($filename);
}

function move_uploaded_file(string $from, string $to): bool
{
    if (! ($GLOBALS['dental_fs_test_upload_enabled'] ?? false)) {
        return false;
    }

    return rename($from, $to);
}
