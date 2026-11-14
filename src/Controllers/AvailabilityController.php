<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\ProcedureRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Services\AvailabilityService;

/**
 * Buscador de disponibilidad: huecos libres por procedimiento (duración),
 * dentista y rango de fechas. Cada hueco enlaza al formulario de nueva
 * cita prellenado (agendar en 1-2 toques desde el buscador).
 */
final class AvailabilityController extends Controller
{
    public function __construct(
        Auth $auth,
        private AvailabilityService $availability,
        private ProcedureRepository $procedures,
        private ProviderRepository $providers,
    ) {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('view.appointments')) {
            return $deny;
        }

        $desde = (string) $request->query('desde', date('Y-m-d'));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) !== 1 || $desde < date('Y-m-d')) {
            $desde = date('Y-m-d');
        }

        $hasta = (string) $request->query('hasta', date('Y-m-d', strtotime($desde . ' +7 days')));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) !== 1) {
            $hasta = date('Y-m-d', strtotime($desde . ' +7 days'));
        }

        if ($hasta < $desde) {
            $hasta = $desde;
        }

        $procedureId = (int) $request->query('procedimiento', 0);
        $procedure = $procedureId > 0 ? $this->procedures->find($procedureId) : null;

        if ($procedure !== null && ! (bool) $procedure['is_active']) {
            $procedure = null;
            $procedureId = 0;
        }

        $duration = (int) $request->query('duracion', 0);

        if ($procedure !== null) {
            $duration = (int) $procedure['default_duration_minutes'];
        }

        if ($duration < 15 || $duration > 600) {
            $duration = 30;
        }

        $dentista = (int) $request->query('dentista', 0);

        if ($dentista > 0) {
            $provider = $this->providers->find($dentista);

            if ($provider === null || ! (bool) $provider['is_active']) {
                $dentista = 0;
            }
        }

        $slots = $this->availability->search($desde, $hasta, $duration, $dentista);

        return $this->render('agenda/search', [
            'title' => 'Buscador de disponibilidad',
            'slots' => $slots,
            'procedures' => array_values(array_filter(
                $this->procedures->all(),
                static fn (array $p): bool => (bool) $p['is_active'],
            )),
            'providers' => array_values(array_filter(
                $this->providers->all(),
                static fn (array $p): bool => (bool) $p['is_active'],
            )),
            'filters' => [
                'desde' => $desde,
                'hasta' => $hasta,
                'procedimiento' => $procedureId,
                'duracion' => $duration,
                'dentista' => $dentista,
            ],
        ]);
    }
}
