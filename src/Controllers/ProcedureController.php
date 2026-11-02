<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\ProcedureCategoryRepository;
use Dental\Repositories\ProcedureRepository;

final class ProcedureController extends Controller
{
    public function __construct(
        Auth $auth,
        private ProcedureRepository $procedures,
        private ProcedureCategoryRepository $categories,
    ) {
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
            'categories' => $this->categories->names(),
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
                'categories' => $this->categories->names(),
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
            'categories' => $this->categories->names(),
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
                'categories' => $this->categories->names(),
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
        // Vacío = sin precio (null). El cero NO es un precio válido: se
        // valida en validate() para rechazarlo con un mensaje claro.
        $rawMin = trim((string) $request->input('base_price', ''));
        $rawMax = trim((string) $request->input('base_price_max', ''));

        $basePrice = $rawMin === '' ? null : (float) $rawMin;
        $basePriceMax = $rawMax === '' ? null : (float) $rawMax;

        // Máximo igual al mínimo = precio fijo: se guarda solo el mínimo.
        if ($basePrice !== null && $basePriceMax !== null && $basePriceMax === $basePrice) {
            $basePriceMax = null;
        }

        $rawDeposit = trim((string) $request->input('deposit_amount', ''));

        return [
            'name' => trim((string) $request->input('name', '')),
            'category' => trim((string) $request->input('category', '')),
            'default_duration_minutes' => max(5, (int) $request->input('default_duration_minutes', 30)),
            'base_price' => $basePrice !== null ? number_format($basePrice, 2, '.', '') : null,
            'base_price_max' => $basePriceMax !== null ? number_format($basePriceMax, 2, '.', '') : null,
            'requires_deposit' => (bool) $request->input('requires_deposit', ''),
            'deposit_amount' => $rawDeposit === '' ? null : number_format((float) $rawDeposit, 2, '.', ''),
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
        } elseif (! in_array($data['category'], $this->categories->names(), true)) {
            $errors['category'] = 'Selecciona una categoría del catálogo (se administran en Configuración).';
        }

        if ($data['default_duration_minutes'] < 5) {
            $errors['default_duration_minutes'] = 'La duración mínima es 5 minutos.';
        }

        if ($data['base_price'] !== null && (float) $data['base_price'] <= 0) {
            $errors['base_price'] = 'El precio mínimo debe ser mayor a 0 (déjalo vacío si no aplica).';
        }

        if ($data['base_price_max'] !== null && (float) $data['base_price_max'] <= 0) {
            $errors['base_price_max'] = 'El precio máximo debe ser mayor a 0.';
        }

        if ($data['base_price'] === null && $data['base_price_max'] !== null) {
            $errors['base_price_max'] = 'El precio máximo requiere un precio mínimo.';
        }

        if ($data['base_price'] !== null && $data['base_price_max'] !== null
            && (float) $data['base_price_max'] < (float) $data['base_price']) {
            $errors['base_price_max'] = 'El precio máximo debe ser mayor o igual al mínimo.';
        }

        if ($data['requires_deposit'] && $data['deposit_amount'] === null) {
            $errors['deposit_amount'] = 'Si requiere anticipo, indica la cantidad del anticipo.';
        }

        if ($data['deposit_amount'] !== null && (float) $data['deposit_amount'] <= 0) {
            $errors['deposit_amount'] = 'La cantidad del anticipo debe ser mayor a 0.';
        }

        return $errors;
    }
}
