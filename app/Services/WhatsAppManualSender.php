<?php

namespace App\Services;

use App\Contracts\ReminderSender;
use App\Models\Reminder;

/**
 * Proveedor MANUAL de recordatorios por WhatsApp: solo abre el enlace wa.me
 * con el mensaje precargado. No hay llamadas a ninguna API (sin costo).
 */
class WhatsAppManualSender implements ReminderSender
{
    public function channel(): string
    {
        return 'whatsapp';
    }

    public function link(Reminder $reminder): ?string
    {
        $phone = $reminder->recipient_phone;
        if (! $phone) {
            return null;
        }

        return 'https://wa.me/'.urlencode($phone).'?text='.rawurlencode(app(ReminderService::class)->message($reminder));
    }

    public function send(Reminder $reminder): bool
    {
        return false;
    }
}