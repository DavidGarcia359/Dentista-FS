<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\ProviderRepository;

final class ProviderController extends Controller
{
    public function __construct(Auth $auth, private ProviderRepository $providers)
    {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('manage.providers')) {
            return $deny;
        }

        return $this->render('providers/index', [
            'title' => 'Dentistas',
            'providers' => $this->providers->all(),
        ]);
    }

    public function create(Request $request): Response
    {
        if ($deny = $this->guard('manage.providers')) {
            return $deny;
        }

        return $this->render('providers/form', [
            'title' => 'Nuevo dentista',
            'provider' => null,
            'errors' => [],
        ]);
    }

    public function store(Request $request): Response
    {
        if ($deny = $this->guard('manage.providers')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $data = $this->data($request);
        $errors = $this->validate($data);

        if ($errors !== []) {
            return $this->render('providers/form', [
                'title' => 'Nuevo dentista',
                'provider' => null,
                'errors' => $errors,
                'old' => $data,
            ]);
        }

        $this->providers->create($data);

        return $this->flashTo('/dentistas', 'Dentista registrado.');
    }

    public function edit(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.providers')) {
            return $deny;
        }

        $provider = $this->providers->find((int) $params['id']);

        if ($provider === null) {
            return Response::html('Dentista no encontrado.', 404);
        }

        return $this->render('providers/form', [
            'title' => 'Editar dentista',
            'provider' => $provider,
            'errors' => [],
        ]);
    }

    public function update(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.providers')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) $params['id'];
        $provider = $this->providers->find($id);

        if ($provider === null) {
            return Response::html('Dentista no encontrado.', 404);
        }

        $data = $this->data($request);
        $errors = $this->validate($data);

        if ($errors !== []) {
            return $this->render('providers/form', [
                'title' => 'Editar dentista',
                'provider' => $provider + $data,
                'errors' => $errors,
            ]);
        }

        $this->providers->update($id, $data);

        return $this->flashTo('/dentistas', 'Cambios guardados.');
    }

    public function toggle(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.providers')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $provider = $this->providers->find((int) $params['id']);

        if ($provider === null) {
            return Response::html('Dentista no encontrado.', 404);
        }

        $this->providers->setActive((int) $provider['id'], !(bool) $provider['is_active']);

        return $this->flashTo('/dentistas', (bool) $provider['is_active'] ? 'Dentista desactivado.' : 'Dentista activado.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $type = (string) $request->input('type', 'internal');

        return [
            'name' => trim((string) $request->input('name', '')),
            'type' => in_array($type, ['internal', 'guest'], true) ? $type : 'internal',
            'specialty' => trim((string) $request->input('specialty', '')),
            'phone' => trim((string) $request->input('phone', '')),
            'email' => trim((string) $request->input('email', '')),
        ];
    }

    /** @param array<string, mixed> $data @return array<string, string> */
    private function validate(array $data): array
    {
        $errors = [];

        if ($data['name'] === '') {
            $errors['name'] = 'El nombre es obligatorio.';
        }

        if ($data['phone'] !== '' && !preg_match('/^\d{10}$/', $data['phone'])) {
            $errors['phone'] = 'El teléfono debe tener 10 dígitos.';
        }

        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'El correo no tiene un formato válido.';
        }

        return $errors;
    }
}
