<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Audit;
use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\PaymentRepository;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Repositories\ProcedureRepository;
use Dental\Repositories\SettingRepository;
use Dental\Repositories\TreatmentPlanRepository;

/**
 * Presupuestos (treatment_plans): partidas con procedimiento, pieza y
 * precio editable; estatus borrador → aceptado/rechazado/completado/cancelado.
 */
final class TreatmentPlanController extends Controller
{
    public function __construct(
        Auth $auth,
        private TreatmentPlanRepository $plans,
        private PatientRepository $patients,
        private PaymentRepository $payments,
        private ProcedureRepository $procedures,
        private ProviderRepository $providers,
        private SettingRepository $settings,
    ) {
        parent::__construct($auth);
    }

    /** Lista de presupuestos de un paciente. */
    public function index(Request $request, array $params): Response
    {
        if ($deny = $this->guard('view.presupuestos', 'manage.presupuestos')) {
            return $deny;
        }

        $patientId = (int) ($params['id'] ?? 0);
        $patient = $this->patients->find($patientId);

        if ($patient === null) {
            return Response::html('Paciente no encontrado.', 404);
        }

        $plans = $this->plans->forPatient($patientId);

        // Adjunta items, saldo y anticipo a cada presupuesto.
        foreach ($plans as &$plan) {
            $pid = (int) $plan['id'];
            $plan['items'] = $this->plans->items($pid);
            $plan['paid'] = $this->payments->sumForPlan($pid);
            $plan['balance'] = (float) $plan['total'] - $plan['paid'];
            $plan['deposit'] = $this->plans->depositInfo($pid);
        }
        unset($plan);

        return $this->render('plans/index', [
            'title' => 'Presupuestos de ' . $patient['first_name'] . ' ' . $patient['last_name'],
            'patient' => $patient,
            'plans' => $plans,
            'canManage' => $this->auth->can('manage.presupuestos'),
            'depositPolicy' => (string) ($this->settings->get('deposit_policy') ?? ''),
        ]);
    }

    /** Formulario para crear un presupuesto (borrador). */
    public function create(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.presupuestos')) {
            return $deny;
        }

        $patientId = (int) ($params['id'] ?? 0);
        $patient = $this->patients->find($patientId);

        if ($patient === null) {
            return Response::html('Paciente no encontrado.', 404);
        }

        return $this->render('plans/form', [
            'title' => 'Nuevo presupuesto',
            'patient' => $patient,
            'plan' => null,
            'items' => [],
            'procedures' => $this->activeProcedures(),
            'providers' => $this->activeProviders(),
            'errors' => [],
        ]);
    }

    /** Crea el presupuesto con sus partidas. */
    public function store(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.presupuestos')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $patientId = (int) ($params['id'] ?? 0);
        $patient = $this->patients->find($patientId);

        if ($patient === null) {
            return Response::html('Paciente no encontrado.', 404);
        }

        $data = $this->formData($request);
        $errors = $this->validateItems($data);
        $ficha = '/pacientes/' . $patientId . '/presupuestos';

        if ($errors !== []) {
            return $this->render('plans/form', [
                'title' => 'Nuevo presupuesto',
                'patient' => $patient,
                'plan' => null,
                'items' => $data['items'],
                'procedures' => $this->activeProcedures(),
                'providers' => $this->activeProviders(),
                'errors' => $errors,
                'old' => $data,
            ]);
        }

        $planId = $this->plans->create([
            'patient_id' => $patientId,
            'provider_id' => $data['provider_id'],
            'description' => $data['description'],
            'notes' => $data['notes'],
        ]);

        foreach ($data['items'] as $item) {
            $this->plans->addItem(
                $planId,
                $item['procedure_id'],
                $item['tooth'],
                $item['description'],
                $item['quantity'],
                $item['price'],
            );
        }

        $total = $this->plans->recalcTotal($planId);

        Audit::log('treatment_plan_create', 'treatment_plan', $planId, [
            'patient_id' => $patientId,
            'total' => $total,
        ]);

        return $this->flashTo($ficha, 'Presupuesto creado (borrador). Total: $' . number_format($total, 2) . '.');
    }

    /** Editor de un borrador (solo borradores se pueden editar). */
    public function edit(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.presupuestos')) {
            return $deny;
        }

        $plan = $this->plans->find((int) ($params['plan'] ?? 0));

        if ($plan === null) {
            return Response::html('Presupuesto no encontrado.', 404);
        }

        if ($plan['status'] !== 'draft') {
            return $this->flashTo('/pacientes/' . (int) $plan['patient_id'] . '/presupuestos', 'Solo los borradores se pueden editar.', 'error');
        }

        $patient = $this->patients->find((int) $plan['patient_id']);

        return $this->render('plans/form', [
            'title' => 'Editar presupuesto',
            'patient' => $patient,
            'plan' => $plan,
            'items' => $this->plans->items((int) $plan['id']),
            'procedures' => $this->activeProcedures(),
            'providers' => $this->activeProviders(),
            'errors' => [],
        ]);
    }

    /** Reemplaza partidas y total de un borrador. */
    public function update(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.presupuestos')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $plan = $this->plans->find((int) ($params['plan'] ?? 0));

        if ($plan === null) {
            return Response::html('Presupuesto no encontrado.', 404);
        }

        if ($plan['status'] !== 'draft') {
            return $this->flashTo('/pacientes/' . (int) $plan['patient_id'] . '/presupuestos', 'Solo los borradores se pueden editar.', 'error');
        }

        $patientId = (int) $plan['patient_id'];
        $patient = $this->patients->find($patientId);
        $data = $this->formData($request);
        $errors = $this->validateItems($data);

        if ($errors !== []) {
            return $this->render('plans/form', [
                'title' => 'Editar presupuesto',
                'patient' => $patient,
                'plan' => $plan,
                'items' => $data['items'],
                'procedures' => $this->activeProcedures(),
                'providers' => $this->activeProviders(),
                'errors' => $errors,
                'old' => $data,
            ]);
        }

        $this->plans->clearItems((int) $plan['id']);

        foreach ($data['items'] as $item) {
            $this->plans->addItem(
                (int) $plan['id'],
                $item['procedure_id'],
                $item['tooth'],
                $item['description'],
                $item['quantity'],
                $item['price'],
            );
        }

        $total = $this->plans->recalcTotal((int) $plan['id']);

        // Actualiza cabecera.
        $stmt = $this->plansStmt('UPDATE treatment_plans SET description = ?, notes = ?, provider_id = ?, updated_at = NOW() WHERE id = ?');
        $stmt->execute([$data['description'], $data['notes'], $data['provider_id'], (int) $plan['id']]);

        Audit::log('treatment_plan_update', 'treatment_plan', (int) $plan['id'], ['total' => $total]);

        return $this->flashTo('/pacientes/' . $patientId . '/presupuestos', 'Presupuesto actualizado. Total: $' . number_format($total, 2) . '.');
    }

    /** Cambia el estatus (aceptar/rechazar/completar/cancelar). */
    public function status(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.presupuestos')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $plan = $this->plans->find((int) ($params['plan'] ?? 0));

        if ($plan === null) {
            return Response::html('Presupuesto no encontrado.', 404);
        }

        $new = (string) $request->input('status', '');

        if (! in_array($new, TreatmentPlanRepository::TRANSITIONS, true)) {
            return $this->flashTo('/pacientes/' . (int) $plan['patient_id'] . '/presupuestos', 'Estatus no válido.', 'error');
        }

        $this->plans->updateStatus((int) $plan['id'], $new);

        $label = TreatmentPlanRepository::STATUSES[$new] ?? $new;

        Audit::log('treatment_plan_status', 'treatment_plan', (int) $plan['id'], ['from' => $plan['status'], 'to' => $new]);

        return $this->flashTo('/pacientes/' . (int) $plan['patient_id'] . '/presupuestos', 'Presupuesto marcado como ' . $label . '.');
    }

    /** Elimina un presupuesto (borrado lógico). */
    public function destroy(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.presupuestos')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $plan = $this->plans->find((int) ($params['plan'] ?? 0));

        if ($plan === null) {
            return Response::html('Presupuesto no encontrado.', 404);
        }

        $patientId = (int) $plan['patient_id'];
        $this->plans->softDelete((int) $plan['id']);

        Audit::log('treatment_plan_delete', 'treatment_plan', (int) $plan['id'], ['patient_id' => $patientId]);

        return $this->flashTo('/pacientes/' . $patientId . '/presupuestos', 'Presupuesto eliminado.');
    }

    // --- helpers ---

    private function activeProcedures(): array
    {
        return array_values(array_filter(
            $this->procedures->all(),
            static fn (array $p): bool => ! empty($p['is_active']),
        ));
    }

    private function activeProviders(): array
    {
        return array_values(array_filter(
            $this->providers->all(),
            static fn (array $p): bool => ! empty($p['is_active']),
        ));
    }

    private function plansStmt(string $sql): \PDOStatement
    {
        return \Dental\Core\Database::instance()->prepare($sql);
    }

    /** @return array{provider_id:?int, description:?string, notes:?string, items: list<array{procedure_id:?int, tooth:?string, description:?string, quantity:int, price:float}>} */
    private function formData(Request $request): array
    {
        $rawItems = (array) $request->input('items', []);
        $items = [];

        foreach ($rawItems as $row) {
            if (! is_array($row)) {
                continue;
            }

            $qty = (int) ($row['quantity'] ?? 1);
            $price = (float) ($row['price'] ?? 0);
            $procId = (int) ($row['procedure_id'] ?? 0) ?: null;
            $tooth = trim((string) ($row['tooth'] ?? '')) ?: null;
            $desc = trim((string) ($row['description'] ?? '')) ?: null;

            // Si no hay descripción libre, usa la del procedimiento.
            if ($desc === null && $procId !== null) {
                $proc = $this->procedures->find($procId);
                $desc = $proc['name'] ?? null;
            }

            $items[] = [
                'procedure_id' => $procId,
                'tooth' => $tooth,
                'description' => $desc,
                'quantity' => max(1, min(99, $qty)),
                'price' => max(0, min(PaymentRepository::MAX_AMOUNT, $price)),
            ];
        }

        $providerId = (int) ($request->input('provider_id') ?? 0) ?: null;

        return [
            'provider_id' => $providerId,
            'description' => trim((string) $request->input('description', '')) ?: null,
            'notes' => mb_substr(trim((string) $request->input('notes', '')), 0, 2000) ?: null,
            'items' => $items,
        ];
    }

    /** @param array{items: list<array>} $data @return list<string> */
    private function validateItems(array $data): array
    {
        if ($data['items'] === []) {
            return ['Agrega al menos una partida al presupuesto.'];
        }

        foreach ($data['items'] as $i => $item) {
            if ($item['price'] <= 0) {
                return ['La partida #' . ($i + 1) . ' debe tener un precio mayor a $0.00.'];
            }
        }

        return [];
    }
}
