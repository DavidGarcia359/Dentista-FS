<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Audit;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\AttachmentRepository;
use Dental\Repositories\MedicalHistoryRepository;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\PaymentRepository;
use Dental\Repositories\SettingRepository;
use Dental\Repositories\TreatmentPlanRepository;
use Dental\Controllers\SettingsController;

final class PatientController extends Controller
{
    public function __construct(
        \Dental\Core\Auth $auth,
        private PatientRepository $patients,
        private MedicalHistoryRepository $medicalHistories,
        private AttachmentRepository $attachments,
        private SettingRepository $settings,
        private PaymentRepository $payments,
        private TreatmentPlanRepository $plans,
    ) {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('view.patients', 'view.patients.contact')) {
            return $deny;
        }

        $search = trim((string) $request->query('q', ''));

        return $this->render('patients/index', [
            'title' => 'Pacientes',
            'patients' => $this->patients->all($search !== '' ? $search : null),
            'search' => $search,
            'canManage' => $this->auth->can('manage.patients'),
        ]);
    }

    /** Ficha del paciente: datos de contacto + historia clínica (si el rol la ve). */
    public function show(Request $request, array $params): Response
    {
        if ($deny = $this->guard('view.patients', 'view.patients.contact')) {
            return $deny;
        }

        $patient = $this->patients->find((int) ($params['id'] ?? 0));

        if ($patient === null) {
            return Response::html('Paciente no encontrado.', 404);
        }

        $canFull = $this->auth->can('view.patients');
        $canHistory = $this->auth->can('view.medical_history');
        $canConsent = $this->auth->can('manage.patients') || $this->auth->can('manage.medical_history');
        // La historia clínica completa solo con medical_history; los sellos de
        // consentimiento se cargan también para quien puede marcarlos.
        $history = $canHistory ? $this->medicalHistories->forPatient((int) $patient['id']) : null;
        $consentRow = ($canConsent && $history === null)
            ? $this->medicalHistories->forPatient((int) $patient['id'])
            : $history;
        $privacyNotice = $canFull
            ? ($this->settings->get('privacy_notice') ?? SettingsController::DEFAULT_PRIVACY)
            : null;

        $canPayments = $this->auth->can('view.payments') || $this->auth->can('manage.payments');
        $canPlans = $this->auth->can('view.presupuestos') || $this->auth->can('manage.presupuestos');
        $paymentRows = $canPayments ? $this->payments->forPatient((int) $patient['id']) : [];
        $planRows = $canPlans ? $this->plans->forPatient((int) $patient['id']) : [];
        // Adjunta saldo a cada presupuesto visible.
        foreach ($planRows as &$pr) {
            $pr['paid'] = $this->payments->sumForPlan((int) $pr['id']);
            $pr['balance'] = (float) $pr['total'] - $pr['paid'];
        }
        unset($pr);

        return $this->render('patients/show', [
            'title' => 'Ficha de ' . $patient['first_name'] . ' ' . $patient['last_name'],
            'patient' => $patient,
            'canFull' => $canFull,
            'canManagePatients' => $this->auth->can('manage.patients'),
            'canHistory' => $canHistory,
            'canEditHistory' => $this->auth->can('manage.medical_history'),
            'history' => $history,
            'attachments' => $this->attachments->forPatient((int) $patient['id']),
            'canUploadFiles' => $this->auth->can('manage.patients') || $this->auth->can('manage.medical_history'),
            'privacyNotice' => $privacyNotice,
            'privacyAgreedAt' => $consentRow['privacy_agreed_at'] ?? null,
            'consentAgreedAt' => $consentRow['consent_agreed_at'] ?? null,
            'canConsent' => $canConsent,
            'payments' => $paymentRows,
            'canPayments' => $canPayments,
            'canManagePayments' => $this->auth->can('manage.payments'),
            'plans' => $planRows,
            'canPlans' => $canPlans,
            'canManagePlans' => $this->auth->can('manage.presupuestos'),
        ]);
    }

    /** Guarda la historia clínica (upsert; permiso manage.medical_history). */
    public function updateHistory(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.medical_history')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) ($params['id'] ?? 0);
        $patient = $this->patients->find($id);

        if ($patient === null) {
            return Response::html('Paciente no encontrado.', 404);
        }

        $data = $this->historyData($request);
        $errors = $this->validateHistory($data);
        $ficha = '/pacientes/' . $id;

        if ($errors !== []) {
            return $this->flashTo($ficha, implode(' ', $errors), 'error');
        }

        $this->medicalHistories->save($id, $data);
        Audit::log('medical_history_update', 'patient', $id);

        return $this->flashTo($ficha, 'Historia clínica guardada.');
    }

    /** Registra la aceptación del aviso de privacidad y/o consentimiento clínico. */
    public function consent(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.patients', 'manage.medical_history')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) ($params['id'] ?? 0);
        $patient = $this->patients->find($id);

        if ($patient === null) {
            return Response::html('Paciente no encontrado.', 404);
        }

        $privacy = (string) $request->input('privacy_agreed', '') === '1';
        $consent = (string) $request->input('consent_agreed', '') === '1';
        $ficha = '/pacientes/' . $id;

        if (! $privacy && ! $consent) {
            return $this->flashTo($ficha, 'Marca al menos una casilla de aceptación.', 'error');
        }

        $this->medicalHistories->stampConsent($id, $privacy, $consent);
        Audit::log('consent_stamp', 'patient', $id, ['privacy' => $privacy, 'consent' => $consent]);

        $parts = [];
        if ($privacy) {
            $parts[] = 'aviso de privacidad';
        }
        if ($consent) {
            $parts[] = 'consentimiento clínico';
        }

        return $this->flashTo($ficha, 'Registrado: ' . implode(' y ', $parts) . '.');
    }

    /** @return array<string, mixed> */
    private function historyData(Request $request): array
    {
        return [
            'pathological_history' => trim((string) $request->input('pathological_history', '')),
            'allergies' => trim((string) $request->input('allergies', '')),
            'medications' => trim((string) $request->input('medications', '')),
            'pregnancy' => MedicalHistoryRepository::boolish($request->input('pregnancy')),
            'smoking' => MedicalHistoryRepository::boolish($request->input('smoking')),
            'dental_observations' => trim((string) $request->input('dental_observations', '')),
        ];
    }

    /** @param array<string, mixed> $data @return list<string> */
    private function validateHistory(array $data): array
    {
        $errors = [];
        $max = MedicalHistoryRepository::MAX_TEXT;

        foreach (['pathological_history', 'allergies', 'medications', 'dental_observations'] as $field) {
            if (mb_strlen((string) $data[$field]) > $max) {
                $errors[] = 'Cada campo de texto no puede superar ' . $max . ' caracteres.';
                break;
            }
        }

        return $errors;
    }

    public function create(Request $request): Response
    {
        if ($deny = $this->guard('manage.patients')) {
            return $deny;
        }

        return $this->render('patients/form', [
            'title' => 'Nuevo paciente',
            'patient' => null,
            'errors' => [],
        ]);
    }

    public function store(Request $request): Response
    {
        if ($deny = $this->guard('manage.patients')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $data = $this->data($request);
        $errors = $this->validate($data);

        if ($errors !== []) {
            return $this->render('patients/form', [
                'title' => 'Nuevo paciente',
                'patient' => null,
                'errors' => $errors,
                'old' => $data,
            ]);
        }

        $id = $this->patients->create($data);
        Audit::log('patient_create', 'patient', $id, ['name' => $data['first_name'] . ' ' . $data['last_name']]);

        return $this->flashTo('/pacientes', 'Paciente registrado.');
    }

    public function edit(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.patients')) {
            return $deny;
        }

        $patient = $this->patients->find((int) $params['id']);

        if ($patient === null) {
            return Response::html('Paciente no encontrado.', 404);
        }

        return $this->render('patients/form', [
            'title' => 'Editar paciente',
            'patient' => $patient,
            'errors' => [],
        ]);
    }

    public function update(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.patients')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) $params['id'];
        $patient = $this->patients->find($id);

        if ($patient === null) {
            return Response::html('Paciente no encontrado.', 404);
        }

        $data = $this->data($request);
        $errors = $this->validate($data);

        if ($errors !== []) {
            return $this->render('patients/form', [
                'title' => 'Editar paciente',
                'patient' => $patient + $data,
                'errors' => $errors,
            ]);
        }

        // "Referido por" ya no se captura en el formulario; se conserva el
        // valor histórico del paciente (la columna queda por informes anteriores).
        $data['referred_by'] = $patient['referred_by'] ?? null;

        $this->patients->update($id, $data);
        Audit::log('patient_update', 'patient', $id);

        return $this->flashTo('/pacientes', 'Cambios guardados.');
    }

    public function destroy(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.patients')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $this->patients->softDelete((int) $params['id']);
        Audit::log('patient_delete', 'patient', (int) $params['id']);

        return $this->flashTo('/pacientes', 'Paciente eliminado (borrado lógico).');
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        return [
            'first_name' => trim((string) $request->input('first_name', '')),
            'last_name' => trim((string) $request->input('last_name', '')),
            'phone' => trim((string) $request->input('phone', '')),
            'email' => trim((string) $request->input('email', '')),
            'birth_date' => trim((string) $request->input('birth_date', '')),
            'notes' => trim((string) $request->input('notes', '')),
        ];
    }

    /** @param array<string, mixed> $data @return array<string, string> */
    private function validate(array $data): array
    {
        $errors = [];

        if ($data['first_name'] === '') {
            $errors['first_name'] = 'El nombre es obligatorio.';
        }

        if ($data['last_name'] === '') {
            $errors['last_name'] = 'El apellido es obligatorio.';
        }

        if (!preg_match('/^\d{10}$/', $data['phone'])) {
            $errors['phone'] = 'El teléfono debe tener 10 dígitos.';
        }

        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'El correo no tiene un formato válido.';
        }

        if ($data['birth_date'] === '') {
            $errors['birth_date'] = 'La fecha de nacimiento es obligatoria.';
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data['birth_date'], $m) !== 1
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || (int) $m[1] < 1900
            || $data['birth_date'] > date('Y-m-d')) {
            $errors['birth_date'] = 'La fecha de nacimiento no es válida (entre 1900 y hoy).';
        }

        return $errors;
    }
}
