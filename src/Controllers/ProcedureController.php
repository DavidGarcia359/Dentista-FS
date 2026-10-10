<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\ProcedureRepository;

final class ProcedureController extends Controller
{
    public function __construct(Auth $auth, private ProcedureRepository $procedures)
    {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('manage.procedures')) {
            return $deny;
        }

        return $this->render('procedures/index', [
            'title' => 'Procedimientos',
            'procedures' => $this->procedures->all(),
        ]);
    }

    public function create(Request $request): Response
    {
        if ($deny = $this->guard('manage.procedures')) {
            return $deny;
        }

        return $this->render('procedures/form', [
            'title' => 'Nuevo procedimiento',
            'procedure' => null,
            'errors' => [],
        ]);
    }

    public function store(Request $request): Response
    {
        if ($deny = $this->guard('manage.procedures')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $data = $this->data($request);
        $errors = $this->validate($data);

        if ($errors !== []) {
            return $this->render('procedures/form', [
                'title' => 'Nuevo procedimiento',
                'procedure' => null,
                'errors' => $errors,
                'old' => $data,
            ]);
        }

        $this->procedures->create($data);

        return $this->flashTo('/procedimientos', 'Procedimiento registrado.');
    }

    public function edit(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.procedures')) {
            return $deny;
        }

        $procedure = $this->procedures->find((int) $params['id']);

        if ($procedure === null) {
            return Response::html('Procedimiento no encontrado.', 404);
        }

        return $this->render('procedures/form', [
            'title' => 'Editar procedimiento',
            'procedure' => $procedure,
            'errors' => [],
        ]);
    }

    public function update(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.procedures')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) $params['id'];
        $procedure = $this->procedures->find($id);

        if ($procedure === null) {
            return Response::html('Procedimiento no encontrado.', 404);
        }

        $data = $this->data($request);
        $errors = $this->validate($data);

        if ($errors !== []) {
            return $this->render('procedures/form', [
                'title' => 'Editar procedimiento',
                'procedure' => $procedure + $data,
                'errors' => $errors,
            ]);
        }

        $this->procedures->update($id, $data);

        return $this->flashTo('/procedimientos', 'Cambios guardados.');
    }

    public function toggle(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.procedures')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $procedure = $this->procedures->find((int) $params['id']);

        if ($procedure === null) {
            return Response::html('Procedimiento no encontrado.', 404);
        }

        $this->procedures->setActive((int) $procedure['id'], !(bool) $procedure['is_active']);

        return $this->flashTo(
            '/procedimientos',
            (bool) $procedure['is_active'] ? 'Procedimiento desactivado.' : 'Procedimiento activado.'
        );
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        return [
            'name' => trim((string) $request->input('name', '')),
            'category' => trim((string) $request->input('category', '')),
            'default_duration_minutes' => max(5, (int) $request->input('default_duration_minutes', 30)),
            'base_price' => number_format(max(0, (float) $request->input('base_price', 0)), 2, '.', ''),
            'requires_deposit' => (bool) $request->input('requires_deposit', ''),
            'deposit_percent' => min(100, max(0, (int) $request->input('deposit_percent', 50))),
        ];
    }

    /** @param array<string, mixed> $data @return array<string, string> */
    private function validate(array $data): array
    {
        $errors = [];

        if ($data['name'] === '') {
            $errors['name'] = 'El nombre es obligatorio.';
        }

        if ($data['category'] === '') {
            $errors['category'] = 'La categoría es obligatoria.';
        }

        if ($data['default_duration_minutes'] < 5) {
            $errors['default_duration_minutes'] = 'La duración mínima es 5 minutos.';
        }

        if ($data['requires_deposit'] && $data['deposit_percent'] < 1) {
            $errors['deposit_percent'] = 'Si requiere anticipo, el porcentaje debe ser al menos 1.';
        }

        return $errors;
    }
}
