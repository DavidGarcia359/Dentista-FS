<?php

declare(strict_types=1);

namespace Dental\Services;

/**
 * Teléfono a enlace wa.me: normaliza a formato internacional sin '+'
 * (52 + 10 dígitos para México) y arma la URL con el mensaje precargado.
 */
final class WhatsApp
{
    /** @return string|null número en formato wa.me, o null si no es utilizable */
    public static function normalize(string $raw): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', $raw);

        if (strlen($digits) === 10) {
            return '52' . $digits; // local mexicano
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '52')) {
            return $digits; // ya internacional
        }

        if (strlen($digits) === 13 && str_starts_with($digits, '521')) {
            return $digits; // 52 + 1 de móvil
        }

        return null;
    }

    /** URL wa.me con el mensaje codificado; null si no hay número. */
    public static function link(?string $number, string $message): ?string
    {
        if ($number === null || $number === '') {
            return null;
        }

        return 'https://wa.me/' . $number . '?text=' . rawurlencode($message);
    }
}
