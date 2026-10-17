<?php

declare(strict_types=1);

namespace Dental\Services;

use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\ChairRepository;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\ProviderRepository;
use DateTimeImmutable;

/**
 * Buscador de disponibilidad: huecos libres [inicio, fin) en un rango de
 * fechas, con paso de 30 minutos, horario de atención, bloqueos y los
 * mismos límites de empalme que la validación de citas (un dentista no
 * se empalma; máximo 2 sillones ocupados ⇒ siempre se propone un sillón
 * libre concreto). Dentista 0 = cualquier activo.
 */
final class AvailabilityService
{
    public const SLOT_STEP_MINUTES = 30;
    public const MAX_DAYS = 31;
    public const MAX_SLOTS = 100;

    public function __construct(
        private ScheduleService $schedule,
        private AppointmentRepository $appointments,
        private ProviderRepository $providers,
        private ChairRepository $chairs,
        private ProviderBlockRepository $blocks,
    ) {
    }

    /**
     * @return list<array{fecha: string, hora: string, start: string, end: string, provider_id: int, provider_name: string, chair_id: int, chair_name: string, duration: int}>
     */
    public function search(string $desde, string $hasta, int $durationMinutes, int $providerId = 0): array
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) !== 1
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) !== 1) {
            return [];
        }

        $from = new DateTimeImmutable($desde);
        $to = new DateTimeImmutable($hasta);

        if ($to < $from) {
            return [];
        }

        $last = $from->modify('+' . (self::MAX_DAYS - 1) . ' days');

        if ($to > $last) {
            $to = $last;
        }

        $duration = max(15, min(600, $durationMinutes));
        $providers = $this->candidateProviders($providerId);
        $chairs = $this->activeChairs();

        if ($providers === [] || $chairs === []) {
            return [];
        }

        $busy = $this->appointments->busyInRange($desde, $hasta);
        $blocks = $this->blocks->inRange($desde . ' 00:00:00', $hasta . ' 23:59:59');
        $slots = [];
        $day = $from;

        while ($day <= $to && count($slots) < self::MAX_SLOTS) {
            $date = $day->format('Y-m-d');
            $open = $this->schedule->openIntervalFor($date);

            if ($open !== null) {
                $openStart = (int) strtotime($date . ' ' . $open['v'] . ':00');
                $openEnd = (int) strtotime($date . ' ' . $open['c'] . ':00');

                // Alinea el primer candidato al paso (09:15 → 09:30).
                while ($openStart < $openEnd && (int) date('i', $openStart) % self::SLOT_STEP_MINUTES !== 0) {
                    $openStart += 60;
                }

                $start = $openStart;

                while ($start + $duration * 60 <= $openEnd && count($slots) < self::MAX_SLOTS) {
                    $slotStart = date('Y-m-d H:i:s', $start);
                    $slotEnd = date('Y-m-d H:i:s', $start + $duration * 60);
                    $overlapping = [];

                    foreach ($busy as $appt) {
                        if ((string) $appt['starts_at'] < $slotEnd && (string) $appt['ends_at'] > $slotStart) {
                            $overlapping[] = $appt;
                        }
                    }

                    foreach ($providers as $provider) {
                        if (count($slots) >= self::MAX_SLOTS) {
                            break;
                        }

                        if ($this->isBlockedFor($blocks, (int) $provider['id'], $slotStart, $slotEnd)) {
                            continue;
                        }

                        $providerBusy = false;

                        foreach ($overlapping as $appt) {
                            if ((int) $appt['provider_id'] === (int) $provider['id']) {
                                $providerBusy = true;
                                break;
                            }
                        }

                        if ($providerBusy) {
                            continue;
                        }

                        $busyChairs = array_map(static fn (array $a): int => (int) $a['chair_id'], $overlapping);
                        $freeChair = null;

                        foreach ($chairs as $chair) {
                            if (! in_array((int) $chair['id'], $busyChairs, true)) {
                                $freeChair = $chair;
                                break;
                            }
                        }

                        if ($freeChair === null) {
                            continue;
                        }

                        $slots[] = [
                            'fecha' => $date,
                            'hora' => date('H:i', $start),
                            'start' => $slotStart,
                            'end' => $slotEnd,
                            'provider_id' => (int) $provider['id'],
                            'provider_name' => (string) $provider['name'],
                            'chair_id' => (int) $freeChair['id'],
                            'chair_name' => (string) $freeChair['name'],
                            'duration' => $duration,
                        ];
                    }

                    $start += self::SLOT_STEP_MINUTES * 60;
                }
            }

            $day = $day->modify('+1 day');
        }

        return $slots;
    }

    /** @param list<array{provider_id: int|null, starts_at: string, ends_at: string}> $blocks */
    private function isBlockedFor(array $blocks, int $providerId, string $slotStart, string $slotEnd): bool
    {
        foreach ($blocks as $block) {
            $blockProvider = $block['provider_id'] !== null ? (int) $block['provider_id'] : null;

            if ($blockProvider !== null && $blockProvider !== $providerId) {
                continue;
            }

            if ((string) $block['starts_at'] < $slotEnd && (string) $block['ends_at'] > $slotStart) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array<string, mixed>> dentista específico o todos los activos */
    private function candidateProviders(int $onlyId): array
    {
        $active = array_values(array_filter(
            $this->providers->all(),
            static fn (array $p): bool => (int) $p['is_active'] === 1,
        ));

        if ($onlyId <= 0) {
            return $active;
        }

        return array_values(array_filter(
            $active,
            static fn (array $p): bool => (int) $p['id'] === $onlyId,
        ));
    }

    /** @return list<array<string, mixed>> */
    private function activeChairs(): array
    {
        return array_values(array_filter(
            $this->chairs->all(),
            static fn (array $c): bool => (int) $c['is_active'] === 1,
        ));
    }
}
