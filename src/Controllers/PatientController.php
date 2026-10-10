<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\PatientRepository;

final class PatientController extends Controller
{
    public function __construct(
        \Dental\Core\Auth $auth,
        private PatientRepository $patients,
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
        ]);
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

        $this->patients->update($id, $data);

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
            'referred_by' => trim((string) $request->input('referred_by', '')),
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

        return $errors;
    }
}
