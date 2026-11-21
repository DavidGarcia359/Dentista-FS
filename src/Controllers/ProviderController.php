<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Audit;
use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\ProviderRepository;
use Dental\Repositories\SettingRepository;
use Dental\Support\ColorPalette;

final class ProviderController extends Controller
{
    public function __construct(
        Auth $auth,
        private ProviderRepository $providers,
        private ?SettingRepository $settings = null,
    ) {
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
            'providerColors' => $this->colorMap(),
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
            'selectedColor' => 'blue',
            'colorPresets' => ColorPalette::PROVIDER_PRESETS,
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
        $color = trim((string) $request->input('color', ''));
        $errors = $this->validate($data);

        if ($errors !== []) {
            return $this->render('providers/form', [
                'title' => 'Nuevo dentista',
                'provider' => null,
                'errors' => $errors,
                'old' => $data,
                'selectedColor' => isset(ColorPalette::PROVIDER_PRESETS[$color]) ? $color : 'blue',
                'colorPresets' => ColorPalette::PROVIDER_PRESETS,
            ]);
        }

        $id = $this->providers->create($data);
        $this->saveColor($id, $color);
        Audit::log('provider_create', 'provider', $id, ['name' => $data['name'], 'type' => $data['type']]);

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

        $style = ColorPalette::provider((int) $provider['id'], $this->colorMap());

        return $this->render('providers/form', [
            'title' => 'Editar dentista',
            'provider' => $provider,
            'errors' => [],
            'selectedColor' => $style['key'],
            'colorPresets' => ColorPalette::PROVIDER_PRESETS,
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
        $color = trim((string) $request->input('color', ''));
        $errors = $this->validate($data);

        if ($errors !== []) {
            $style = ColorPalette::provider($id, $this->colorMap());

            return $this->render('providers/form', [
                'title' => 'Editar dentista',
                'provider' => $provider + $data,
                'errors' => $errors,
                'selectedColor' => isset(ColorPalette::PROVIDER_PRESETS[$color]) ? $color : $style['key'],
                'colorPresets' => ColorPalette::PROVIDER_PRESETS,
            ]);
        }

        $this->providers->update($id, $data);
        $this->saveColor($id, $color);
        Audit::log('provider_update', 'provider', $id, ['name' => $data['name']]);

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

        $nextActive = ! (bool) $provider['is_active'];
        $this->providers->setActive((int) $provider['id'], $nextActive);
        Audit::log('provider_toggle', 'provider', (int) $provider['id'], [
            'name' => (string) $provider['name'],
            'activated' => $nextActive,
        ]);

        return $this->flashTo('/dentistas', $nextActive ? 'Dentista activado.' : 'Dentista desactivado.');
    }

    /** @return array<int, string> */
    private function colorMap(): array
    {
        if ($this->settings === null) {
            return [];
        }

        return ColorPalette::parseColorMap($this->settings->get('provider_colors'));
    }

    private function saveColor(int $providerId, string $colorKey): void
    {
        if ($this->settings === null || $providerId <= 0 || ! isset(ColorPalette::PROVIDER_PRESETS[$colorKey])) {
            return;
        }

        $map = $this->colorMap();
        $map[$providerId] = $colorKey;
        $this->settings->set('provider_colors', ColorPalette::encodeColorMap($map));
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

        if ($data['phone'] !== '' && ! preg_match('/^\d{10}$/', $data['phone'])) {
            $errors['phone'] = 'El teléfono debe tener 10 dígitos.';
        }

        if ($data['email'] !== '' && ! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'El correo no tiene un formato válido.';
        }

        return $errors;
    }
}
