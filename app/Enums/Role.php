<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Dentist = 'dentist';
    case Assistant = 'assistant';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Dentist => 'Dentista',
            self::Assistant => 'Asistente',
        };
    }
}
