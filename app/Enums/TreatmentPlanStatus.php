<?php

namespace App\Enums;

enum TreatmentPlanStatus: string
{
    case Draft = 'draft';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Accepted => 'Aceptado',
            self::Rejected => 'Rechazado',
            self::Completed => 'Completado',
            self::Cancelled => 'Cancelado',
        };
    }
}