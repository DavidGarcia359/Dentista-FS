<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\ChairRepository;

final class ChairController extends Controller
{
    public function __construct(Auth $auth, private ChairRepository $chairs)
    {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('manage.chairs')) {
            return $deny;
        }

        return $this->render('chairs/index', [
            'title' => 'Sillones',
            'chairs' => $this->chairs->all(),
        ]);
    }

    public function create(Request $request): Response
    {
        if ($deny = $this->guard('manage.chairs')) {
            return $deny;
        }

        return $this->render('chairs/form', [
            'title' => 'Nuevo sillón',
            'chair' => null,
            'errors' => [],
        ]);
    }

    public function store(Request $request): Response
    {
        if ($deny = $this->guard('manage.chairs')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $data = $this->data($request);
        $errors = $this->validate($data);

        if ($errors !== []) {
            return $this->render('chairs/form', [
                'title' => 'Nuevo sillón',
                'chair' => null,
                'errors' => $errors,
                'old' => $data,
            ]);
        }

        $this->chairs->create($data['name'], $data['sort'], $data['is_active']);

        return $this->flashTo('/sillones', 'Sillón registrado.');
    }

    public function edit(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.chairs')) {
            return $deny;
        }

        $chair = $this->chairs->find((int) $params['id']);

        if ($chair === null) {
            return Response::html('Sillón no encontrado.', 404);
        }

        return $this->render('chairs/form', [
            'title' => 'Editar sillón',
            'chair' => $chair,
            'errors' => [],
        ]);
    }

    public function update(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.chairs')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) $params['id'];
        $chair = $this->chairs->find($id);

        if ($chair === null) {
            return Response::html('Sillón no encontrado.', 404);
        }

        $data = $this->data($request);
        $errors = $this->validate($data, $id);

        if ($errors !== []) {
            return $this->render('chairs/form', [
                'title' => 'Editar sillón',
                'chair' => $chair + $data,
                'errors' => $errors,
            ]);
        }

        $this->chairs->update($id, $data['name'], $data['sort'], $data['is_active']);

        return $this->flashTo('/sillones', 'Cambios guardados.');
    }

    public function destroy(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.chairs')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $this->chairs->delete((int) $params['id']);

        return $this->flashTo('/sillones', 'Sillón eliminado.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        return [
            'name' => trim((string) $request->input('name', '')),
            'sort' => max(0, (int) $request->input('sort', 0)),
            'is_active' => (bool) $request->input('is_active', '1'),
        ];
    }

    /** @param array<string, mixed> $data @return array<string, string> */
    private function validate(array $data, int $exceptId = 0): array
    {
        $errors = [];

        if ($data['name'] === '') {
            $errors['name'] = 'El nombre es obligatorio.';
        }

        if ($this->chairs->sortExists((int) $data['sort'], $exceptId)) {
            $errors['sort'] = 'Ya existe un sillón con ese orden en la agenda. Usa otro número de orden.';
        }

        return $errors;
    }
}
