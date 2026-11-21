<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Audit;
use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\ChairRepository;
use Dental\Repositories\SettingRepository;
use Dental\Support\ColorPalette;

final class ChairController extends Controller
{
    public function __construct(
        Auth $auth,
        private ChairRepository $chairs,
        private ?SettingRepository $settings = null,
    ) {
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
            'chairColors' => $this->colorMap(),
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
            'selectedColor' => 'amber',
            'colorPresets' => ColorPalette::CHAIR_PRESETS,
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
        $color = trim((string) $request->input('color', ''));
        $errors = $this->validate($data);

        if ($errors !== []) {
            return $this->render('chairs/form', [
                'title' => 'Nuevo sillón',
                'chair' => null,
                'errors' => $errors,
                'old' => $data,
                'selectedColor' => isset(ColorPalette::CHAIR_PRESETS[$color]) ? $color : 'amber',
                'colorPresets' => ColorPalette::CHAIR_PRESETS,
            ]);
        }

        $id = $this->chairs->create($data['name'], $data['sort'], $data['is_active']);
        $this->saveColor($id, $color);
        Audit::log('chair_create', 'chair', $id, ['name' => $data['name']]);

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

        $style = ColorPalette::chair((int) $chair['id'], $this->colorMap());

        return $this->render('chairs/form', [
            'title' => 'Editar sillón',
            'chair' => $chair,
            'errors' => [],
            'selectedColor' => $style['key'],
            'colorPresets' => ColorPalette::CHAIR_PRESETS,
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
        $color = trim((string) $request->input('color', ''));
        $errors = $this->validate($data, $id);

        if ($errors !== []) {
            $style = ColorPalette::chair($id, $this->colorMap());

            return $this->render('chairs/form', [
                'title' => 'Editar sillón',
                'chair' => $chair + $data,
                'errors' => $errors,
                'selectedColor' => isset(ColorPalette::CHAIR_PRESETS[$color]) ? $color : $style['key'],
                'colorPresets' => ColorPalette::CHAIR_PRESETS,
            ]);
        }

        $this->chairs->update($id, $data['name'], $data['sort'], $data['is_active']);
        $this->saveColor($id, $color);
        Audit::log('chair_update', 'chair', $id, ['name' => $data['name']]);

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

        $id = (int) $params['id'];
        $chair = $this->chairs->find($id);
        $this->chairs->delete($id);
        Audit::log('chair_delete', 'chair', $id, ['name' => (string) ($chair['name'] ?? '')]);

        return $this->flashTo('/sillones', 'Sillón eliminado.');
    }

    /** @return array<int, string> */
    private function colorMap(): array
    {
        if ($this->settings === null) {
            return [];
        }

        return ColorPalette::parseColorMap($this->settings->get('chair_colors'));
    }

    private function saveColor(int $chairId, string $colorKey): void
    {
        if ($this->settings === null || $chairId <= 0 || ! isset(ColorPalette::CHAIR_PRESETS[$colorKey])) {
            return;
        }

        $map = $this->colorMap();
        $map[$chairId] = $colorKey;
        $this->settings->set('chair_colors', ColorPalette::encodeColorMap($map));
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
