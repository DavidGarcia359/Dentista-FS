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
            'colorKey' => '',
            'colorPresets' => ColorPalette::PROVIDER_PRESETS,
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
                'colorKey' => $data['color'],
                'colorPresets' => ColorPalette::PROVIDER_PRESETS,
                'errors' => $errors,
                'old' => $data,
            ]);
        }

        $id = $this->providers->create($data);
        $this->saveColor($id, $data['color']);
        Audit::log('provider_create', 'provider', $id, ['name' => $data['name']]);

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

        $colors = $this->colorMap();
        $resolved = ColorPalette::provider((int) $provider['id'], $colors);

        return $this->render('providers/form', [
            'title' => 'Editar dentista',
            'provider' => $provider,
            'colorKey' => $resolved['key'],
            'colorPresets' => ColorPalette::PROVIDER_PRESETS,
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
                'colorKey' => $data['color'],
                'colorPresets' => ColorPalette::PROVIDER_PRESETS,
                'errors' => $errors,
            ]);
        }

        $this->providers->update($id, $data);
        $this->saveColor($id, $data['color']);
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

        $active = ! (bool) $provider['is_active'];
        $this->providers->setActive((int) $provider['id'], $active);
        Audit::log('provider_toggle', 'provider', (int) $provider['id'], [
            'name' => (string) $provider['name'],
            'activated' => $active,
        ]);

        return $this->flashTo('/dentistas', $active ? 'Dentista activado.' : 'Dentista desactivado.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $type = (string) $request->input('type', 'internal');

        $color = trim((string) $request->input('color', ''));

        return [
            'name' => trim((string) $request->input('name', '')),
            'type' => in_array($type, ['internal', 'guest'], true) ? $type : 'internal',
            'specialty' => trim((string) $request->input('specialty', '')),
            'phone' => trim((string) $request->input('phone', '')),
            'email' => trim((string) $request->input('email', '')),
            'color' => isset(ColorPalette::PROVIDER_PRESETS[$color]) ? $color : '',
        ];
    }

    /** @return array<int, string> */
    private function colorMap(): array
    {
        return $this->settings !== null
            ? ColorPalette::parseColorMap($this->settings->get('provider_colors'))
            : [];
    }

    private function saveColor(int $providerId, string $color): void
    {
        if ($this->settings === null || $providerId <= 0 || ! isset(ColorPalette::PROVIDER_PRESETS[$color])) {
            return;
        }

        $map = $this->colorMap();
        $map[$providerId] = $color;
        $this->settings->set('provider_colors', ColorPalette::encodeColorMap($map));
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
