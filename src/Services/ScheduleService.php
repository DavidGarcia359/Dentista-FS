<?php

declare(strict_types=1);

namespace Dental\Services;

use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\SettingRepository;

/**
 * Horario de atención y bloqueos de agenda.
 * Usa la configuración "business_hours" (JSON semanal) y la tabla provider_blocks.
 */
final class ScheduleService
{
    /** @var array<string, array{v: string, c: string}|null> */
    private static array $defaultHours = [
        'lunes' => ['v' => '09:00', 'c' => '19:00'],
        'martes' => ['v' => '09:00', 'c' => '19:00'],
        'miércoles' => ['v' => '09:00', 'c' => '19:00'],
        'jueves' => ['v' => '09:00', 'c' => '19:00'],
        'viernes' => ['v' => '09:00', 'c' => '19:00'],
        'sábado' => ['v' => '09:00', 'c' => '14:00'],
        'domingo' => null,
    ];

    public function __construct(
        private SettingRepository $settings,
        private ProviderBlockRepository $blocks,
    ) {
    }

    /** @return array<string, array{v: string, c: string}|null> */
    public function businessHours(): array
    {
        $raw = $this->settings->get('business_hours');
        $decoded = $raw !== null ? json_decode($raw, true) : null;

        if (! is_array($decoded)) {
            return self::$defaultHours;
        }

        // Asegura que los 7 días estén presentes (faltantes → cerrado).
        $hours = [];
        foreach (array_keys(self::$defaultHours) as $day) {
            $slot = $decoded[$day] ?? null;
            $hours[$day] = (is_array($slot) && isset($slot['v'], $slot['c']))
                ? ['v' => (string) $slot['v'], 'c' => (string) $slot['c']]
                : null;
        }

        return $hours;
    }

    /** @return array{v: string, c: string}|null franja abierta para el día de la fecha, o null si está cerrado */
    public function openIntervalFor(string $date): ?array
    {
        $day = match ((int) date('w', strtotime($date))) {
            0 => 'domingo',
            1 => 'lunes',
            2 => 'martes',
            3 => 'miércoles',
            4 => 'jueves',
            5 => 'viernes',
            6 => 'sábado',
        };

        return $this->businessHours()[$day] ?? null;
    }

    /** ¿La franja [startsAt, endsAt) choca con un bloqueo duro (vacaciones, festivo, ausencia)? */
    public function isBlocked(?int $providerId, string $startsAt, string $endsAt, bool $includeDeadTime = false): bool
    {
        return $this->blocks->overlaps($providerId, $startsAt, $endsAt, $includeDeadTime);
    }
}
