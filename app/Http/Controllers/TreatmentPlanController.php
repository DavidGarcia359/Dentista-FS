<?php

namespace App\Http\Controllers;

use App\Enums\TreatmentPlanStatus;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\TreatmentPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TreatmentPlanController extends Controller
{
    public function index(Patient $patient): View
    {
        $this->authorizeAny(['view.presupuestos', 'manage.presupuestos'], 403);

        $plans = $patient->treatmentPlans()->with('items.procedure')->orderBy('id', 'desc')->get();

        return view('pacientes.presupuestos', compact('patient', 'plans'));
    }

    public function store(Request $request, Patient $patient): RedirectResponse
    {
        $this->authorize('manage.presupuestos');

        $request->validate([
            'description' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.procedure_id' => ['nullable', 'integer', 'exists:procedures,id'],
            'items.*.tooth' => ['nullable', 'string', 'max:10'],
            'items.*.description' => ['nullable', 'string', 'max:190'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.price' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $plan = $patient->treatmentPlans()->create([
            'provider_id' => $this->authProviderId(),
            'status' => TreatmentPlanStatus::Draft,
            'description' => $request->input('description'),
            'notes' => $request->input('notes'),
        ]);

        $total = 0;

        foreach ($request->input('items') as $item) {
            $price = (float) $item['price'];
            $qty = (int) $item['quantity'];
            $total += $price * $qty;

            $plan->items()->create([
                'procedure_id' => ($item['procedure_id'] ?? null) ?: null,
                'tooth' => $item['tooth'] ?? null,
                'description' => $this->itemDescription($item),
                'quantity' => $qty,
                'price' => $price,
            ]);
        }

        $plan->update(['total' => $total]);

        AuditLog::log('treatment_plan.created', $plan, ['total' => $total]);

        return redirect()->route('patients.show', $patient)->with('success', 'Presupuesto creado (borrador).');
    }

    /**
     * Reemplaza las partidas y el total (edición del borrador).
     */
    public function update(Request $request, TreatmentPlan $plan): RedirectResponse
    {
        $this->authorize('manage.presupuestos');

        abort_if($plan->status !== TreatmentPlanStatus::Draft, 403, 'Solo los borradores se pueden editar.');

        $request->validate([
            'description' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.tooth' => ['nullable', 'string', 'max:10'],
            'items.*.description' => ['nullable', 'string', 'max:190'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.price' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $plan->items()->delete();

        $total = 0;

        foreach ($request->input('items') as $item) {
            $price = (float) $item['price'];
            $qty = (int) $item['quantity'];
            $total += $price * $qty;

            $plan->items()->create([
                'procedure_id' => ($item['procedure_id'] ?? null) ?: null,
                'tooth' => $item['tooth'] ?? null,
                'description' => $item['description'] ?? null,
                'quantity' => $qty,
                'price' => $price,
            ]);
        }

        $plan->update(['total' => $total, 'description' => $request->input('description'), 'notes' => $request->input('notes')]);

        AuditLog::log('treatment_plan.updated', $plan, ['total' => $total]);

        return redirect()->route('patients.show', $plan->patient)->with('success', 'Presupuesto actualizado.');
    }

    /**
     * Transición de estatus (aceptar/rechazar/completar/cancelar).
     */
    public function status(Request $request, TreatmentPlan $plan): RedirectResponse
    {
        $this->authorize('manage.presupuestos');

        $request->validate(['status' => ['required', 'in:accepted,rejected,completed,cancelled']]);

        $new = TreatmentPlanStatus::from($request->input('status'));

        $plan->update([
            'status' => $new,
            'accepted_at' => $new === TreatmentPlanStatus::Accepted ? now() : $plan->accepted_at,
        ]);

        AuditLog::log('treatment_plan.status_changed', $plan, ['to' => $new->value]);

        return back()->with('success', 'Presupuesto marcado como '.$new->label().'.');
    }

    public function destroy(Request $request, TreatmentPlan $plan): RedirectResponse
    {
        $this->authorize('manage.presupuestos');

        $patient = $plan->patient_id;
        $plan->items()->delete();
        AuditLog::log('treatment_plan.deleted', $plan);
        $plan->delete();

        return redirect()->route('patients.show', $patient)->with('success', 'Presupuesto eliminado.');
    }

    // ---------------------------------------------------------------- helpers

    protected function itemDescription(array $item): ?string
    {
        if (! empty($item['procedure_id'])) {
            return Procedure::find((int) $item['procedure_id'])?->name;
        }

        return $item['description'] ?? null;
    }

    protected function authProviderId(): ?int
    {
        return \App\Models\Provider::where('user_id', auth()->id())->value('id');
    }

    protected function authorizeAny(array $abilities, int $status = 403): void
    {
        abort_unless(
            collect($abilities)->contains(fn (string $a) => auth()->user()->hasPermission($a)),
            $status
        );
    }
}