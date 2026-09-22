<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AppointmentService
{
    public function __construct(
        protected ScheduleService $schedule,
        protected AvailabilityService $availability,
    ) {}

    public const CHAIR_COUNT = 2;

    /**
     * Valida que una cita se pueda agendar sin empalmes ni sillones ocupados.
     *
     * @return array{error: string, alternatives: Collection}|null null si es válida.
     */
    public function validate(int $providerId, int $chairId, Carbon $start, Carbon $end, ?int $ignoreId = null): ?array
    {
        $message = null;

        $open = $this->schedule->openInterval($start->copy());
        if (! $open) {
            $message = 'El consultorio está cerrado ese día.';
        } elseif ($start->lt($open['start']) || $end->gt($open['end'])) {
            $message = 'La cita cae fuera del horario de atención ('.$open['start']->format('H:i').' - '.$open['end']->format('H:i').').';
        }

        if (! $message && $this->schedule->isBlocked($providerId, $start, $end)) {
            $message = 'El dentista no está disponible en ese horario (vacaciones, festivo o ausencia).';
        }

        if (! $message) {
            $overlaps = $this->overlapping($start, $end, $ignoreId);

            $providerBusy = $overlaps->contains(fn ($a) => (int) $a->provider_id === (int) $providerId);
            $chairBusy = $overlaps->contains(fn ($a) => (int) $a->chair_id === (int) $chairId);

            if ($providerBusy) {
                $message = 'El dentista ya tiene otra cita que se empalma con ese horario.';
            } elseif ($chairBusy) {
                $message = 'El sillón seleccionado estará ocupado a esa hora.';
            } elseif ($overlaps->count() >= self::CHAIR_COUNT) {
                $message = 'Ambos sillones estarán ocupados a esa hora.';
            }
        }

        if (! $message) {
            return null;
        }

        return [
            'error' => $message,
            'alternatives' => $this->availability->nextSlots(
                $providerId,
                (int) $start->diffInMinutes($end),
                $start->copy(),
                $start->copy()->addDays(14),
            )->take(5)->values(),
        ];
    }

    /**
     * Citas activas que se empalman con [start, end).
     */
    public function overlapping(Carbon $start, Carbon $end, ?int $ignoreId = null): Collection
    {
        return Appointment::query()
            ->when($start, fn ($q) => $q->where('starts_at', '<', $end)->where('ends_at', '>', $start))
            ->whereNotIn('status', [
                AppointmentStatus::Cancelled->value,
                AppointmentStatus::NoShow->value,
            ])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->get();
    }

    /**
     * Registra un cambio de estatus con su historial y bitácora.
     */
    public function changeStatus(Appointment $appointment, AppointmentStatus $to, ?string $notes = null, ?int $userId = null): void
    {
        if ($appointment->status === $to) {
            return;
        }

        $from = $appointment->status;
        $userId = $userId ?? auth()->id();
        $appointment->update(['status' => $to]);

        $appointment->statusHistory()->create([
            'from_status' => $from,
            'to_status' => $to,
            'user_id' => $userId,
            'notes' => $notes,
        ]);

        AuditLog::log('appointment.status_changed', $appointment, [
            'from' => $from?->value,
            'to' => $to->value,
            'notes' => $notes,
        ]);
    }
}