<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Audit;
use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\UserRepository;

/**
 * CRUD de usuarios (solo admin): crear, editar y activar/desactivar.
 * No se eliminan usuarios; protecciones: nadie se desactiva a sí mismo
 * ni se cambia su propio rol.
 */
final class UserController extends Controller
{
    private const ROLES = ['admin', 'dentist', 'assistant'];

    public function __construct(Auth $auth, private UserRepository $users)
    {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('manage.users')) {
            return $deny;
        }

        return $this->render('users/index', [
            'title' => 'Usuarios',
            'users' => $this->users->all(),
        ]);
    }

    public function create(Request $request): Response
    {
        if ($deny = $this->guard('manage.users')) {
            return $deny;
        }

        return $this->render('users/form', [
            'title' => 'Nuevo usuario',
            'userEdit' => null,
            'errors' => [],
        ]);
    }

    public function store(Request $request): Response
    {
        if ($deny = $this->guard('manage.users')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $data = $this->data($request, requireNewPassword: true);
        $errors = $this->validate($data, id: null);

        if ($errors !== []) {
            return $this->render('users/form', [
                'title' => 'Nuevo usuario',
                'userEdit' => null,
                'errors' => $errors,
                'old' => $data,
            ]);
        }

        $this->users->create($data['name'], $data['email'], password_hash($data['password'], PASSWORD_DEFAULT), $data['role']);
        Audit::log('user_create', 'user', null, ['email' => $data['email'], 'role' => $data['role']]);

        return $this->flashTo('/usuarios', 'Usuario creado.');
    }

    public function edit(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.users')) {
            return $deny;
        }

        $userEdit = $this->users->find((int) $params['id']);

        if ($userEdit === null) {
            return Response::html('Usuario no encontrado.', 404);
        }

        return $this->render('users/form', [
            'title' => 'Editar usuario',
            'userEdit' => $userEdit,
            'errors' => [],
        ]);
    }

    public function update(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.users')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) $params['id'];
        $userEdit = $this->users->find($id);

        if ($userEdit === null) {
            return Response::html('Usuario no encontrado.', 404);
        }

        $data = $this->data($request, requireNewPassword: false);
        $errors = $this->validate($data, $id);

        if ($errors !== []) {
            return $this->render('users/form', [
                'title' => 'Editar usuario',
                'userEdit' => $userEdit + ['name' => $data['name'], 'email' => $data['email'], 'role' => $data['role']],
                'errors' => $errors,
            ]);
        }

        $this->users->update(
            $id,
            $data['name'],
            $data['email'],
            $data['role'],
            $data['password'] !== '' ? password_hash($data['password'], PASSWORD_DEFAULT) : null,
        );
        Audit::log('user_update', 'user', $id, ['email' => $data['email'], 'role' => $data['role']]);

        return $this->flashTo('/usuarios', 'Cambios guardados.');
    }

    public function toggle(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.users')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) $params['id'];
        $userEdit = $this->users->find($id);

        if ($userEdit === null) {
            return Response::html('Usuario no encontrado.', 404);
        }

        // Protección: nadie desactiva su propio usuario.
        if ($id === $this->auth->id()) {
            return $this->flashTo('/usuarios', 'No puedes desactivar tu propio usuario.', 'error');
        }

        $this->users->setActive($id, !(bool) $userEdit['is_active']);
        Audit::log('user_toggle', 'user', $id, ['activated' => !(bool) $userEdit['is_active']]);

        return $this->flashTo('/usuarios', (bool) $userEdit['is_active'] ? 'Usuario desactivado.' : 'Usuario activado.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request, bool $requireNewPassword): array
    {
        $role = (string) $request->input('role', 'assistant');

        return [
            'name' => trim((string) $request->input('name', '')),
            'email' => trim((string) $request->input('email', '')),
            'role' => in_array($role, self::ROLES, true) ? $role : 'assistant',
            'password' => (string) $request->input('password', ''),
            'requireNewPassword' => $requireNewPassword,
        ];
    }

    /** @param array<string, mixed> $data @return array<string, string> */
    private function validate(array $data, ?int $id): array
    {
        $errors = [];

        if ($data['name'] === '') {
            $errors['name'] = 'El nombre es obligatorio.';
        }

        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'El correo no tiene un formato válido.';
        } else {
            $existing = $this->users->findByEmail($data['email']);

            if ($existing !== null && (int) $existing['id'] !== $id) {
                $errors['email'] = 'Ese correo ya está registrado.';
            }
        }

        if ($data['requireNewPassword'] && strlen($data['password']) < 8) {
            $errors['password'] = 'La contraseña debe tener al menos 8 caracteres.';
        }

        if (!$data['requireNewPassword'] && $data['password'] !== '' && strlen($data['password']) < 8) {
            $errors['password'] = 'La contraseña debe tener al menos 8 caracteres.';
        }

        // Protección: no se puede cambiar el rol de uno mismo.
        if ($id !== null && $id === $this->auth->id() && $data['role'] !== $this->auth->user()['role']) {
            $errors['role'] = 'No puedes cambiar tu propio rol.';
        }

        return $errors;
    }
}
