<?php

namespace App\Enums;

enum ReminderResponse: string
{
    case Confirmed = 'confirmed';
    case Rescheduled = 'rescheduled';
    case CannotAttend = 'cannot_attend';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => 'Confirmó',
            self::Rescheduled => 'Reprogramó',
            self::CannotAttend => 'No asistirá',
        };
    }
}
