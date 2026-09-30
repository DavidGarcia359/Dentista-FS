<?php

declare(strict_types=1);

namespace Dental\Core;

/**
 * Sesiones nativas de PHP. En CLI (tests) opera sobre $_SESSION sin iniciar
 * sesión real, por lo que es siempre utilizable.
 */
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }

        self::ageFlash();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** Guarda un mensaje para el siguiente request. */
    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash_new'][$key] = $value;
    }

    /** Lee y limpia un mensaje flash (duración: un request). */
    public static function pull(string $key, mixed $default = null): mixed
    {
        $value = $_SESSION['_flash'][$key] ?? $default;
        unset($_SESSION['_flash'][$key]);

        return $value;
    }

    /** Envejece los flashes: lo nuevo pasa a vigente y lo vigente caduca. */
    public static function ageFlash(): void
    {
        unset($_SESSION['_flash']);
        $_SESSION['_flash'] = $_SESSION['_flash_new'] ?? [];
        unset($_SESSION['_flash_new']);
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
