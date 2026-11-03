<?php

declare(strict_types=1);

namespace Dental\Core;

/**
 * Sesiones nativas de PHP. En CLI (tests) opera sobre $_SESSION sin iniciar
 * sesión real, por lo que es siempre utilizable.
 */
final class Session
{
    /** Minutos de inactividad antes de matar la sesión (Fase 3). */
    public const IDLE_MINUTES = 60;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            self::harden();
            session_start();
        }

        self::ageFlash();
    }

    /**
     * Endurece la cookie de sesión:
     * - HttpOnly: el JavaScript no puede leer la cookie (anti robo de sesión).
     * - SameSite=Lax: no se envía en peticiones de otros sitios (anti CSRF
     *   adicional al token).
     * - Secure: se activa solo con HTTPS (en local por http no, para poder
     *   entrar; en producción detrás de HTTPS queda activo).
     * - use_strict_mode: rechaza IDs de sesión inventados (anti fijación).
     */
    private static function harden(): void
    {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
    }

    /**
     * Expira la sesión si el usuario lleva más de IDLE_MINUTES sin actividad.
     * Devuelve true si la sesión sigue viva (o no había usuario).
     * Al expirar deja un flash en una sesión nueva para el login.
     */
    public static function enforceIdle(): bool
    {
        $userId = $_SESSION['user_id'] ?? null;

        if ($userId === null) {
            return true;
        }

        $last = $_SESSION['last_activity'] ?? null;
        $now = time();

        if ($last !== null && is_int($last) && ($now - $last) > self::IDLE_MINUTES * 60) {
            self::destroy();

            // Sesión nueva mínima solo para el mensaje flash.
            if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                session_start();
            }
            self::flash('error', 'Tu sesión expiró por inactividad. Inicia sesión de nuevo.');

            return false;
        }

        $_SESSION['last_activity'] = $now;

        return true;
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
