<?php

declare(strict_types=1);

namespace Dental\Core;

/** Tokens CSRF propios (guardados en sesión). */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_token'])) {
            $_SESSION['_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_token'];
    }

    public static function verify(mixed $token): bool
    {
        return is_string($token)
            && isset($_SESSION['_token'])
            && hash_equals($_SESSION['_token'], $token);
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="'
            . htmlspecialchars(self::token(), ENT_QUOTES)
            . '">';
    }
}
