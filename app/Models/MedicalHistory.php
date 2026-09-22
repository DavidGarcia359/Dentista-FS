<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalHistory extends Model
{
    protected $fillable = [
        'patient_id',
        'pathological_history',
        'allergies',
        'medications',
        'pregnancy',
        'smoking',
        'dental_observations',
        'consent_agreed_at',
        'privacy_agreed_at',
    ];

    protected function casts(): array
    {
        return [
            'pregnancy' => 'boolean',
            'smoking' => 'boolean',
            'consent_agreed_at' => 'datetime',
            'privacy_agreed_at' => 'datetime',
        ];
    }

    /**
     * Vale (o arregla) un booleano "sí/no/desconocido" enviado por el formulario.
     */
    public function setPregnancyAttribute($value): void
    {
        $this->attributes['pregnancy'] = $this->boolish($value);
    }

    public function setSmokingAttribute($value): void
    {
        $this->attributes['smoking'] = $this->boolish($value);
    }

    private function boolish(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}