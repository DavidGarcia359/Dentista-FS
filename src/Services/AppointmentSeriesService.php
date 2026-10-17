<?php

declare(strict_types=1);

namespace Dental\Services;

use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\AppointmentSeriesRepository;
use RuntimeException;
use Throwable;

/**
 * Series de citas mensuales (ortodoncia, N visitas editables).
 *
 * Genera N visitas mensuales a la misma hora, con el mismo dentista,
 * sillón y procedimiento. Cada visita es una cita normal: se reprograma
 * o cancela por su ficha sin tocar el resto. Las visitas se validan
 * TODAS antes de crear CUALQUIERA (todo-o-nada): horario de atención,
 * bloqueos y empalmes de cada fecha. Si el día del mes no existe
 * (31 → febrero), se ajusta al último día del mes.
 */
final class AppointmentSeriesService
{
    public const MIN_VISITS = 1;
    public const MAX_VISITS = 36;

    public function __construct(
        private AppointmentSeriesRepository $series,
        private AppointmentRepository $appointments,
        private AppointmentService $validator,
    ) {
    }

    /**
     * Valida y crea la serie con sus N visitas.
     *
     * @param array{patient_id: int, provider_id: int, chair_id: int, procedure_id: int,
     *   duration: int, fecha: string, hora: string, visits: int, notes: ?string,
     *   user_id: int} $data
     * @return array{error: ?string, series_id: ?int, visits: list<array{id: int, starts_at: string}>}
     */
    public function create(array $data): array
    {
        $error = $this->validateInput($data);

        if ($error !== null) {
            return ['error' => $error, 'series_id' => null, 'visits' => []];
        }

        $starts = [];

        for ($i = 0; $i < $data['visits']; $i++) {
            $date = self::monthAdd($data['fecha'], $i);
            $startsAt = $date . ' ' . $data['hora'] . ':00';
            $endsAt = date('Y-m-d H:i:s', strtotime($startsAt) + $data['duration'] * 60);
            $conflict = $this->validator->validate($data['provider_id'], $data['chair_id'], $startsAt, $endsAt);

            if ($conflict !== null) {
                return [
                    'error' => 'Visita ' . ($i + 1) . ' (' . date('d/m/Y', strtotime($startsAt)) . '): ' . $conflict,
                    'series_id' => null,
                    'visits' => [],
                ];
            }

            $starts[] = $startsAt;
        }

        $seriesId = $this->series->create(
            $data['patient_id'],
            $data['provider_id'],
            $data['chair_id'],
            $data['procedure_id'],
            $data['duration'],
            $data['fecha'],
            $data['hora'],
            $data['visits'],
            $data['notes'],
        );

        $created = [];

        try {
            foreach ($starts as $startsAt) {
                $endsAt = date('Y-m-d H:i:s', strtotime($startsAt) + $data['duration'] * 60);
                $id = $this->appointments->create(
                    $data['patient_id'],
                    $data['provider_id'],
                    $data['chair_id'],
                    $startsAt,
                    $endsAt,
                    $data['duration'],
                    $data['notes'],
                    [$data['procedure_id']],
                    $data['user_id'],
                    $seriesId,
                );
                $created[] = ['id' => $id, 'starts_at' => $startsAt];
            }
        } catch (Throwable $e) {
            // Todo-o-nada: si una visita falla al escribirse, se deshace
            // lo creado (las citas borran en cascada su pivot e historial).
            foreach ($created as $visit) {
                $this->appointments->delete((int) $visit['id']);
            }

            $this->series->delete($seriesId);
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        }

        return ['error' => null, 'series_id' => $seriesId, 'visits' => $created];
    }

    /**
     * Fecha de la visita $monthsAhead (0 = la primera) meses después de
     * $startDate; si el día no existe en el mes destino, usa el último.
     */
    public static function monthAdd(string $startDate, int $monthsAhead): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $startDate));
        $m += $monthsAhead;
        $y += intdiv($m - 1, 12);
        $m = (($m - 1) % 12) + 1;
        $lastDay = (int) date('t', mktime(0, 0, 0, $m, 1, $y));

        return sprintf('%04d-%02d-%02d', $y, $m, min($d, $lastDay));
    }

    /** @param array<string, mixed> $data */
    private function validateInput(array $data): ?string
    {
        if ($data['patient_id'] <= 0 || $data['provider_id'] <= 0 || $data['chair_id'] <= 0 || $data['procedure_id'] <= 0) {
            return 'Selecciona paciente, dentista, sillón y procedimiento.';
        }

        if ($data['user_id'] <= 0) {
            return 'No se pudo identificar al usuario que agenda la serie.';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['fecha']) !== 1) {
            return 'Indica una fecha de inicio válida.';
        }

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $data['hora']) !== 1) {
            return 'Indica una hora válida (HH:MM).';
        }

        if ($data['visits'] < self::MIN_VISITS || $data['visits'] > self::MAX_VISITS) {
            return 'El número de visitas debe estar entre ' . self::MIN_VISITS . ' y ' . self::MAX_VISITS . '.';
        }

        if ($data['duration'] < 15 || $data['duration'] > 600) {
            return 'La duración debe estar entre 15 y 600 minutos.';
        }

        return null;
    }
}
