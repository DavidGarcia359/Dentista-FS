<?php

declare(strict_types=1);

namespace Dental\Services;

use DateTimeImmutable;

/**
 * Regla de recordatorio (DECISIONES_PENDIENTES): la cita antes del corte
 * (12:00) se recuerda el día anterior a las 17:00; desde el corte, el
 * mismo día a las 08:00. Las tres horas son configurables.
 */
final class ReminderRules
{
    public const DEFAULT_CUTOFF = '12:00';
    public const DEFAULT_BEFORE = '17:00';
    public const DEFAULT_AFTER = '08:00';

    /**
     * Instante en que toca enviar el recordatorio de una cita.
     *
     * @param string $appointmentStartsAt formato 'Y-m-d H:i:s'
     */
    public static function dueAt(
        string $appointmentStartsAt,
        string $cutoff = self::DEFAULT_CUTOFF,
        string $beforeTime = self::DEFAULT_BEFORE,
        string $afterTime = self::DEFAULT_AFTER,
    ): DateTimeImmutable {
        $start = new DateTimeImmutable($appointmentStartsAt);

        if ($start->format('H:i') < $cutoff) {
            return $start->modify('-1 day')->setTime(...self::hm($beforeTime));
        }

        return $start->setTime(...self::hm($afterTime));
    }

    /** ¿Ya tocó enviar el recordatorio y la cita sigue en el futuro? */
    public static function isDue(
        string $appointmentStartsAt,
        DateTimeImmutable $now,
        string $cutoff = self::DEFAULT_CUTOFF,
        string $beforeTime = self::DEFAULT_BEFORE,
        string $afterTime = self::DEFAULT_AFTER,
    ): bool {
        $start = new DateTimeImmutable($appointmentStartsAt);

        return $now >= self::dueAt($appointmentStartsAt, $cutoff, $beforeTime, $afterTime)
            && $now < $start;
    }

    /** @return array{int, int} horas y minutos para DateTimeImmutable::setTime() */
    private static function hm(string $time): array
    {
        [$hour, $minute] = explode(':', $time);

        return [(int) $hour, (int) $minute];
    }
}
