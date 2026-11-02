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
use Dental\Repositories\SettingRepository;
use Dental\Repositories\TreatmentPlanRepository;

/**
 * Pagos del consultorio: registrar (efectivo/transferencia/tarjeta)
 * y eliminar. Se muestra el historial en la ficha del paciente.
 */
final class PaymentController extends Controller
{
    public function __construct(
        Auth $auth,
        private PaymentRepository $payments,
        private PatientRepository $patients,
        private TreatmentPlanRepository $plans,
        private SettingRepository $settings,
    ) {
        parent::__construct($auth);
    }

    /** Historial global de pagos: destino de la tarjeta "Presupuestos y pagos". */
    public function index(Request $request): Response
    {
        if ($deny = $this->guard('view.payments')) {
            return $deny;
        }

        return $this->render('payments/index', [
            'title' => 'Pagos',
            'payments' => $this->payments->recent(),
            'totals' => $this->payments->totals(),
            'methods' => PaymentRepository::METHODS,
        ]);
    }

    /** Registrar un pago desde la ficha del paciente. */
    public function store(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.payments')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $patientId = (int) ($params['id'] ?? 0);
        $patient = $this->patients->find($patientId);
        $ficha = '/pacientes/' . $patientId;

        if ($patient === null) {
            return Response::html('Paciente no encontrado.', 404);
        }

        $amount = (float) $request->input('amount', 0);
        $method = (string) $request->input('method', '');
        $receivedAt = trim((string) $request->input('received_at', ''));
        $planId = (int) ($request->input('treatment_plan_id') ?? 0) ?: null;
        $notes = trim((string) $request->input('notes', '')) ?: null;

        $errors = [];

        if ($amount <= 0 || $amount > PaymentRepository::MAX_AMOUNT) {
            $errors[] = 'El importe debe ser mayor a $0.00 y no exceder $' . number_format(PaymentRepository::MAX_AMOUNT, 2) . '.';
        }

        if (! isset(PaymentRepository::METHODS[$method])) {
            $errors[] = 'Método de pago no válido.';
        }

        if ($receivedAt === '' || strtotime($receivedAt) === false) {
            $errors[] = 'Indica una fecha de recepción válida.';
        }

        if ($planId !== null && $this->plans->find($planId) === null) {
            $errors[] = 'El presupuesto indicado no existe.';
        }

        if ($planId !== null) {
            $plan = $this->plans->find($planId);
            if ($plan !== null && (int) $plan['patient_id'] !== $patientId) {
                $errors[] = 'El presupuesto no pertenece a este paciente.';
            }
        }

        if ($errors !== []) {
            return $this->flashTo($ficha, implode(' ', $errors), 'error');
        }

        $id = $this->payments->create([
            'patient_id' => $patientId,
            'appointment_id' => null,
            'treatment_plan_id' => $planId,
            'amount' => $amount,
            'method' => $method,
            'received_at' => date('Y-m-d H:i:s', strtotime($receivedAt)),
            'notes' => $notes,
            'user_id' => $this->auth->id(),
        ]);

        // Si el presupuesto quedó saldado, márcalo como completado.
        if ($planId !== null) {
            $this->plans->completeIfPaid($planId);
        }

        Audit::log('payment_create', 'payment', $id, [
            'patient_id' => $patientId,
            'amount' => $amount,
            'method' => $method,
            'treatment_plan_id' => $planId,
        ]);

        return $this->flashTo($ficha, 'Pago de $' . number_format($amount, 2) . ' registrado.');
    }

    /** Eliminar (borrado lógico) un pago. */
    public function destroy(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.payments')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $payment = $this->payments->find((int) ($params['payment'] ?? 0));

        if ($payment === null) {
            return Response::html('Pago no encontrado.', 404);
        }

        Audit::log('payment_delete', 'payment', (int) $payment['id'], [
            'amount' => (float) $payment['amount'],
            'patient_id' => (int) $payment['patient_id'],
        ]);

        $this->payments->softDelete((int) $payment['id']);

        return $this->flashTo('/pacientes/' . (int) $payment['patient_id'], 'Pago eliminado.');
    }

    /** Recibo imprimible de un pago. */
    public function receipt(Request $request, array $params): Response
    {
        if ($deny = $this->guard('view.payments', 'manage.payments')) {
            return $deny;
        }

        $payment = $this->payments->find((int) ($params['payment'] ?? 0));

        if ($payment === null) {
            return Response::html('Pago no encontrado.', 404);
        }

        return $this->render('payments/receipt', [
            'title' => 'Recibo #' . $payment['id'],
            'payment' => $payment,
            'clinicName' => $this->settings->get('clinic_name') ?? 'Dental FS',
            'methodLabels' => PaymentRepository::METHODS,
            'depositPolicy' => (string) ($this->settings->get('deposit_policy') ?? ''),
        ]);
    }
}
