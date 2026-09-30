<?php

declare(strict_types=1);

namespace Dental\Core;

/**
 * Cargador mínimo de variables de entorno (.env). Sin dependencias externas:
 * el plan de proyecto limita Composer a autoload y librerías puntuales.
 */
final class Env
{
    /** @var array<string, string> */
    private static array $vars = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            return;
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            if (
                strlen($value) >= 2
                && ($value[0] === '"' || $value[0] === "'")
                && str_ends_with($value, $value[0])
            ) {
                $value = substr($value, 1, -1);
            }

            self::$vars[$key] = $value;
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (isset(self::$vars[$key])) {
            return self::$vars[$key];
        }

        $value = getenv($key);

        return $value === false ? $default : $value;
    }

    public static function set(string $key, string $value): void
    {
        self::$vars[$key] = $value;
    }
}
