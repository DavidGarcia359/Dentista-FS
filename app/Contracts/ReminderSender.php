<?php

namespace App\Contracts;

use App\Models\Reminder;

interface ReminderSender
{
    /**
     * Nombre del canal (para registrar en reminders.channel).
     */
    public function channel(): string;

    /**
     * Enlace accionable por el humano (ej. wa.me/52xxxx?text=...).
     */
    public function link(Reminder $reminder): ?string;

    /**
     * Intenta el envío automático. En el MVP manual siempre devuelve false
     * (el recordatorio se envía abriendo el enlace).
     */
    public function send(Reminder $reminder): bool;
}