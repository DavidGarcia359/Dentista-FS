<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Provider;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Buscador de huecos libres en la agenda.
 */
class AvailabilityService
{
    public const SLOT_STEP_MINUTES = 30;

    public function __construct(
        protected ScheduleService $schedule,
    ) {}

    /**
     * Siguientes N huecos libres para un dentista a partir de una fecha y con duración dada.
     *
     * @return Collection<array{start: Carbon, end: Carbon, provider_id: int, provider_name: string}>
     */
    public function nextSlots(int $providerId, int $durationMinutes, Carbon $from, Carbon $to, int $limit = 10): Collection
    {
        $results = collect();

        if ($providerId > 0) {
            $provider = Provider::find($providerId);
            if (! $provider) {
                return $results;
            }
            $results = $this->slotsForProvider($provider, $durationMinutes, $from, $to)->take($limit);
        } else {
            foreach ($this->schedule->providers() as $provider) {
                $results = $results->merge($this->slotsForProvider($provider, $durationMinutes, $from, $to));
                if ($results->count() >= $limit) {
                    break;
                }
            }
            $results = $results->take($limit);
        }

        return $results->values();
    }

    /**
     * Todos los huecos de un dentista dentro del rango.
     *
     * @return Collection<array{start: Carbon, end: Carbon, provider_id: int, provider_name: string}>
     */
    public function slotsForProvider(Provider $provider, int $durationMinutes, Carbon $from, Carbon $to): Collection
    {
        $results = collect();
        $cursor = $from->copy()->startOfDay();
        $endCursor = $to->copy()->endOfDay();
        $duration = max(15, $durationMinutes);

        while ($cursor->lte($endCursor) && $results->count() < 400) {
            $open = $this->schedule->openInterval($cursor->copy());
            if ($open) {
                $dayBusy = $this->busyForDay($cursor->copy());

                $candidateStart = max($open['start'], $cursor);
                $candidateStart = $candidateStart->copy()->startOfMinute();

                while ($candidateStart->minute % self::SLOT_STEP_MINUTES !== 0) {
                    $candidateStart->addMinute();
                }

                $candidateEnd = $candidateStart->copy()->addMinutes($duration);

                while ($candidateStart->lt($open['end']) && $candidateEnd->lte($open['end'])) {
                    if ($this->slotIsFree($provider, $dayBusy, $candidateStart, $candidateEnd)) {
                        $results->push([
                            'start' => $candidateStart->copy(),
                            'end' => $candidateEnd->copy(),
                            'provider_id' => $provider->id,
                            'provider_name' => $provider->name,
                        ]);
                    }
                    $candidateStart->addMinutes(self::SLOT_STEP_MINUTES);
                    $candidateEnd->addMinutes(self::SLOT_STEP_MINUTES);
                }
            }

            $cursor->addDay();
        }

        return $results;
    }

    protected function slotIsFree(Provider $provider, Collection $dayBusy, Carbon $start, Carbon $end): bool
    {
        if ($this->schedule->isBlocked($provider->id, $start, $end)) {
            return false;
        }

        $overlapping = $dayBusy->filter(fn (Appointment $a) =>
            $a->starts_at->lt($end) && $a->ends_at->gt($start)
        );

        if ($overlapping->count() >= AppointmentService::CHAIR_COUNT) {
            return false;
        }

        return $overlapping->doesntContain(fn (Appointment $a) => (int) $a->provider_id === (int) $provider->id);
    }

    /**
     * Citas activas de un día (todas las que ocupan sillón).
     */
    protected function busyForDay(Carbon $day): Collection
    {
        return Appointment::query()
            ->whereDate('starts_at', $day->toDateString())
            ->whereNotIn('status', [
                AppointmentStatus::Cancelled->value,
                AppointmentStatus::NoShow->value,
            ])
            ->orderBy('starts_at')
            ->get();
    }
}