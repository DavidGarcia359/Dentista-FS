<?php

namespace App\Enums;

enum ProviderBlockType: string
{
    case Vacation = 'vacation';
    case Holiday = 'holiday';
    case Absence = 'absence';

    public function label(): string
    {
        return match ($this) {
            self::Vacation => 'Vacaciones',
            self::Holiday => 'Festivo',
            self::Absence => 'Ausencia',
        };
    }
}