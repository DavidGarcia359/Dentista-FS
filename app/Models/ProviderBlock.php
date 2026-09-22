<?php

namespace App\Models;

use App\Enums\ProviderBlockType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bloqueo de agenda: vacaciones, festivos o ausencia de un dentista.
 * Si provider_id es null, aplica a todos los dentistas (ej. festivos).
 */
class ProviderBlock extends Model
{
    protected $fillable = [
        'provider_id',
        'starts_at',
        'ends_at',
        'reason',
        'type',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'type' => ProviderBlockType::class,
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}