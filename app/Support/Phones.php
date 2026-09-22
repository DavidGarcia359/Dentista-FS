<?php

namespace App\Support;

/**
 * Normalización de teléfonos mexicanos: guarda 10 dígitos "con lada 52" (52 + 10 dígitos).
 */
class Phones
{
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (strlen($digits) === 0) {
            return null;
        }

        // 10 dígitos local -> 52 + 10
        if (strlen($digits) === 10) {
            return '52'.$digits;
        }

        // 12 dígitos que ya empiezan con 52
        if (strlen($digits) === 12 && str_starts_with($digits, '52')) {
            return $digits;
        }

        // 13 dígitos con prefijo 521 (movistar/whatsapp antiguo) -> quitar el 1
        if (strlen($digits) === 13 && str_starts_with($digits, '521')) {
            return '52'.substr($digits, 3);
        }

        // 11 dígitos empezando con 1 -> quitar el 1
        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return '52'.substr($digits, 1);
        }

        // Sin formato reconocible: se toman los últimos 10 dígitos si existen
        if (strlen($digits) > 10) {
            return '52'.substr($digits, -10);
        }

        return null;
    }
}