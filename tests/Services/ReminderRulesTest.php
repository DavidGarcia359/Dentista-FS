<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Services\ReminderRules;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Tarjeta "Reglas de recordatorio": cita antes del corte → día anterior a
 * la hora "tarde"; desde el corte → mismo día a la hora "mañana".
 * Puro, sin BD (horas por defecto 12:00 / 17:00 / 08:00).
 */
final class ReminderRulesTest extends TestCase
{
    public function testCitaMatutinaSeRecuerdaTardeAnterior(): void
    {
        $due = ReminderRules::dueAt('2026-10-23 09:00:00');

        $this->assertSame('2026-10-22 17:00:00', $due->format('Y-m-d H:i:s'));
    }

    public function testUnMinutoAntesDelCorteVaAlDiaAnterior(): void
    {
        $due = ReminderRules::dueAt('2026-10-23 11:59:00');

        $this->assertSame('2026-10-22 17:00:00', $due->format('Y-m-d H:i:s'));
    }

    public function testCitaExactamenteAlCorteVaAlMismoDia(): void
    {
        // Frontera: la cita de las 12:00 ya es "desde el corte".
        $due = ReminderRules::dueAt('2026-10-23 12:00:00');

        $this->assertSame('2026-10-23 08:00:00', $due->format('Y-m-d H:i:s'));
    }

    public function testCitaDeLaTardeSeRecuerdaLaMismaManana(): void
    {
        $due = ReminderRules::dueAt('2026-10-23 15:30:00');

        $this->assertSame('2026-10-23 08:00:00', $due->format('Y-m-d H:i:s'));
    }

    public function testHorasConfigurables(): void
    {
        $morning = ReminderRules::dueAt('2026-10-23 09:00:00', '11:00', '16:00', '09:30');
        $afternoon = ReminderRules::dueAt('2026-10-23 14:00:00', '11:00', '16:00', '09:30');

        $this->assertSame('2026-10-22 16:00:00', $morning->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-23 09:30:00', $afternoon->format('Y-m-d H:i:s'));
    }

    public function testIsDueEsFalsoAntesDeLaHoraDeEnvio(): void
    {
        // Cita 09:00 → envío 17:00 del día anterior.
        $due = ReminderRules::dueAt('2026-10-23 09:00:00');
        $unMinutoAntes = $due->modify('-1 minute');

        $this->assertFalse(ReminderRules::isDue('2026-10-23 09:00:00', $unMinutoAntes));
    }

    public function testIsDueCiertoDesdeLaHoraDeEnvio(): void
    {
        $due = ReminderRules::dueAt('2026-10-23 09:00:00');
        $enElPunto = $due->modify('+5 minutes');

        $this->assertTrue(ReminderRules::isDue('2026-10-23 09:00:00', $enElPunto));
    }

    public function testIsDueEsFalsoDespuesDeEmpezarLaCita(): void
    {
        // Nunca se recuerda una cita que ya empezó.
        $despuesDeLaCita = new DateTimeImmutable('2026-10-23 09:01:00');

        $this->assertFalse(ReminderRules::isDue('2026-10-23 09:00:00', $despuesDeLaCita));
    }

    public function testIsDueRespetaHorasConfigurables(): void
    {
        // Corte 11:00, tarde 16:00: cita 14:00 → due 08:00 mismo día.
        $antes = new DateTimeImmutable('2026-10-23 07:59:00');
        $despues = new DateTimeImmutable('2026-10-23 08:00:00');

        $this->assertFalse(ReminderRules::isDue('2026-10-23 14:00:00', $antes, '11:00', '16:00', '08:00'));
        $this->assertTrue(ReminderRules::isDue('2026-10-23 14:00:00', $despues, '11:00', '16:00', '08:00'));
    }

    public function testFromSettingLeeElJsonLegado(): void
    {
        $times = ReminderRules::fromSetting(
            '{"cutoff_time":"11:00","previous_day_send_at":"16:00","same_day_send_at":"09:00","confirm_hours":4}',
        );

        $this->assertSame(['cutoff' => '11:00', 'before' => '16:00', 'after' => '09:00', 'confirm' => 4], $times);
    }

    public function testFromSettingUsaDefaultsSiFaltaOEsInvalido(): void
    {
        foreach ([null, '', 'no-es-json', '{"otra":"llave"}', '{"confirm_hours":"x"}'] as $json) {
            $times = ReminderRules::fromSetting($json);

            $this->assertSame(ReminderRules::DEFAULT_CUTOFF, $times['cutoff']);
            $this->assertSame(ReminderRules::DEFAULT_BEFORE, $times['before']);
            $this->assertSame(ReminderRules::DEFAULT_AFTER, $times['after']);
            $this->assertSame(ReminderRules::DEFAULT_CONFIRM_HOURS, $times['confirm']);
        }
    }

    public function testConfirmByRestaLasHorasDeAnticipacion(): void
    {
        $deadline = ReminderRules::confirmBy('2026-10-23 14:00:00', 6);

        $this->assertSame('2026-10-23 08:00:00', $deadline->format('Y-m-d H:i:s'));
    }
}
