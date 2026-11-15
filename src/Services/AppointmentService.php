<?php

declare(strict_types=1);

namespace Dental\Services;

use Dental\Repositories\AppointmentRepository;

/**
 * Reglas para agendar una cita: horario de atención, bloqueos del dentista
 * y empalmes (mismo dentista o sillón ocupado).
 *
 * La validación completa con TDD (alternativas de horario, ambos sillones
 * llenos, reprogramación) es la tarjeta "Validación de empalmes".
 */
final class AppointmentService
{
    public function __construct(
        private AppointmentRepository $appointments,
        private ScheduleService $schedule,
    ) {
    }

    /**
     * Mensaje de error o null si la cita se puede agendar.
     * $exceptId: id de la propia cita al reprogramarla (no se empalma consigo).
     * $allowPast: false para rechazar citas en fechas anteriores a hoy.
     */
    public function validate(
        int $providerId,
        int $chairId,
        string $startsAt,
        string $endsAt,
        ?int $exceptId = null,
        bool $allowPast = true,
    ): ?string {
        if ($endsAt <= $startsAt) {
            return 'La hora de fin debe ser posterior a la hora de inicio.';
        }

        if (! $allowPast && substr($startsAt, 0, 10) < date('Y-m-d')) {
            return 'No se pueden agendar citas en fechas pasadas.';
        }

        $date = substr($startsAt, 0, 10);
        $open = $this->schedule->openIntervalFor($date);

        if ($open === null) {
            return 'El consultorio está cerrado ese día.';
        }

        if ($startsAt < $date . ' ' . $open['v'] . ':00' || $endsAt > $date . ' ' . $open['c'] . ':00') {
            return 'La cita cae fuera del horario de atención (' . $open['v'] . ' - ' . $open['c'] . ').';
        }

        if ($this->schedule->isBlocked($providerId, $startsAt, $endsAt)) {
            return 'El dentista no está disponible en ese horario (vacaciones, festivo o ausencia).';
        }

        foreach ($this->appointments->overlapping($startsAt, $endsAt, $exceptId) as $row) {
            if ((int) $row['provider_id'] === $providerId) {
                return 'El dentista ya tiene otra cita que se empalma con ese horario.';
            }

            if ((int) $row['chair_id'] === $chairId) {
                return 'El sillón seleccionado estará ocupado a esa hora.';
            }
        }

        return null;
    }
}
