<?php

declare(strict_types=1);

namespace Dental\Services;

use Dental\Contracts\ReminderSender;

/**
 * Proveedor MANUAL de recordatorios por WhatsApp: no envía nada por sí
 * solo; genera el enlace https://wa.me/… que el usuario abre desde la
 * pantalla de pendientes (MVP sin API de pago; ver DECISIONES_PENDIENTES).
 */
final class WhatsAppManualSender implements ReminderSender
{
    public function channel(): string
    {
        return 'whatsapp';
    }

    public function link(string $phone, string $message): ?string
    {
        $number = WhatsApp::normalize($phone);

        if ($number === null) {
            return null;
        }

        return WhatsApp::link($number, $message);
    }

    public function send(string $phone, string $message): bool
    {
        return false;
    }
}
