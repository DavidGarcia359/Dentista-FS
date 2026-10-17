<?php

declare(strict_types=1);

namespace Dental\Contracts;

/**
 * Proveedor de recordatorios. El MVP es manual (WhatsAppManualSender:
 * solo genera el enlace wa.me que el usuario abre); un futuro Cloud API
 * implementaría send() con envío automático y channel() distinto.
 */
interface ReminderSender
{
    /** Nombre del canal para la columna reminders.channel. */
    public function channel(): string;

    /** Enlace accionable por el humano (ej. https://wa.me/52xxxx?text=…). */
    public function link(string $phone, string $message): ?string;

    /** Envío automático; el MVP manual siempre devuelve false. */
    public function send(string $phone, string $message): bool;
}
