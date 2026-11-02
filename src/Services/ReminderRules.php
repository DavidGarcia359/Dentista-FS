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

    /** Horas de anticipación con las que el paciente debe confirmar su cita. */
    public const DEFAULT_CONFIRM_HOURS = 6;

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

    /**
     * Lee la regla configurada (setting `reminder_rule`, JSON legado con
     * cutoff_time / previous_day_send_at / same_day_send_at / confirm_hours)
     * y devuelve las horas; usa los defaults si la llave no existe o es inválida.
     *
     * @return array{cutoff: string, before: string, after: string, confirm: int}
     */
    public static function fromSetting(?string $json): array
    {
        $data = json_decode((string) $json, true);

        if (! is_array($data)) {
            $data = [];
        }

        $confirm = $data['confirm_hours'] ?? null;

        if (! is_numeric($confirm) || (int) $confirm < 1 || (int) $confirm > 48) {
            $confirm = self::DEFAULT_CONFIRM_HOURS;
        }

        return [
            'cutoff' => (string) ($data['cutoff_time'] ?? self::DEFAULT_CUTOFF),
            'before' => (string) ($data['previous_day_send_at'] ?? self::DEFAULT_BEFORE),
            'after' => (string) ($data['same_day_send_at'] ?? self::DEFAULT_AFTER),
            'confirm' => (int) $confirm,
        ];
    }

    /**
     * Instante límite para que el paciente confirme su asistencia:
     * N horas antes del inicio de la cita.
     */
    public static function confirmBy(string $appointmentStartsAt, int $confirmHours): DateTimeImmutable
    {
        return (new DateTimeImmutable($appointmentStartsAt))
            ->modify('-' . max(1, $confirmHours) . ' hours');
    }

    /** @return array{int, int} horas y minutos para DateTimeImmutable::setTime() */
    private static function hm(string $time): array
    {
        [$hour, $minute] = explode(':', $time);

        return [(int) $hour, (int) $minute];
    }
}
