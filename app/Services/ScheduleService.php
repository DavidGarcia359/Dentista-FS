<?php

namespace App\Services;

use App\Models\Provider;
use App\Models\ProviderBlock;
use App\Support\Dates;
use Carbon\Carbon;

/**
 * Horario de atención y bloqueos.
 */
class ScheduleService
{
    /**
     * Intervalo abierto de atención para una fecha, según la configuración
     * "business_hours" (JSON semanal: { lunes: {v:"HH:MM",c:"HH:MM"}, ... }).
     * Devuelve null si el día está cerrado.
     *
     * @return array{start: Carbon, end: Carbon}|null
     */
    public function openInterval(Carbon $date): ?array
    {
        $weekday = Dates::weekdayName($date);
        $hours = $this->businessHours();

        $slot = $hours[$weekday] ?? null;
        $open = $slot['v'] ?? ($slot['open'] ?? null);
        $close = $slot['c'] ?? ($slot['close'] ?? null);

        if (! $open || ! $close) {
            return null;
        }

        [$oh, $om] = array_map('intval', explode(':', $open));
        [$ch, $cm] = array_map('intval', explode(':', $close));

        return [
            'start' => $date->copy()->setTimezone(config('app.timezone'))->setTime($oh, $om),
            'end' => $date->copy()->setTimezone(config('app.timezone'))->setTime($ch, $cm),
        ];
    }

    /**
     * ¿La franja [start, end) cae dentro de un bloqueo del dentista (o global)?
     */
    public function isBlocked(?int $providerId, Carbon $start, Carbon $end): bool
    {
        return ProviderBlock::query()
            ->where(function ($q) use ($providerId) {
                if ($providerId) {
                    $q->where('provider_id', $providerId)->orWhereNull('provider_id');
                } else {
                    $q->whereNull('provider_id');
                }
            })
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->exists();
    }

    public function businessHours(): array
    {
        $raw = setting('business_hours');
        $decoded = $raw !== null ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : $this->defaultBusinessHours();
    }

    public function defaultBusinessHours(): array
    {
        return [
            'lunes' => ['v' => '09:00', 'c' => '18:00'],
            'martes' => ['v' => '09:00', 'c' => '18:00'],
            'miércoles' => ['v' => '09:00', 'c' => '18:00'],
            'jueves' => ['v' => '09:00', 'c' => '18:00'],
            'viernes' => ['v' => '09:00', 'c' => '18:00'],
            'sábado' => ['v' => '09:00', 'c' => '14:00'],
            'domingo' => null,
        ];
    }

    /**
     * Dentistas con actividad en la agenda (internos + invitados activos).
     *
     * @return \Illuminate\Database\Eloquent\Collection<Provider>
     */
    public function providers()
    {
        return Provider::query()
            ->where('is_active', true)
            ->orderBy('type')
            ->orderBy('name')
            ->get();
    }
}