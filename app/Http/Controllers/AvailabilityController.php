<?php

namespace App\Http\Controllers;

use App\Models\Procedure;
use App\Services\AvailabilityService;
use App\Services\ScheduleService;
use App\Support\Dates;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Buscador de disponibilidad: dada una especialidad/procedimiento, dentista y
 * rango de fechas, devuelve los huecos libres para agendar en 1-2 toques.
 */
class AvailabilityController extends Controller
{
    public function __construct(
        protected AvailabilityService $availability,
        protected ScheduleService $schedule,
    ) {}

    public function search(Request $request): View
    {
        $this->authorize('view.appointments');

        $procedures = Procedure::orderBy('name')->get();
        $providers = $this->schedule->providers();

        $slots = collect();
        $filters = [
            'dentista' => (int) $request->input('dentista'),
            'procedimiento' => (int) $request->input('procedimiento'),
            'desde' => $request->input('desde', Dates::show(today())),
            'hasta' => $request->input('hasta', Dates::show(today()->addDays(14))),
        ];

        if ($request->hasAny(['dentista', 'procedimiento']) && $filters['desde'] && $filters['hasta']) {
            $duration = $this->durationFor($filters['procedimiento']);
            $from = Dates::date($filters['desde']);
            $to = Dates::date($filters['hasta']);

            $slots = $this->availability->nextSlots(
                $filters['dentista'],
                $duration,
                $from,
                $to,
                25,
            );
        }

        return view('agenda.availability', compact('procedures', 'providers', 'slots', 'filters'));
    }

    protected function durationFor(int $procedureId): int
    {
        if (! $procedureId) {
            return 30;
        }

        return (int) Procedure::find($procedureId)?->default_duration_minutes ?: 30;
    }
}