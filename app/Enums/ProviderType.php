<?php

namespace App\Enums;

enum ProviderType: string
{
    case Internal = 'internal';
    case Guest = 'guest';

    public function label(): string
    {
        return match ($this) {
            self::Internal => 'Interno',
            self::Guest => 'Invitado',
        };
    }
}
