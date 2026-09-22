<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Gestión de usuarios (solo admin). Los usuarios se crean, editan,
 * activan o desactivan; no se eliminan para conservar la bitácora.
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('manage.users');

        $users = User::query()
            ->when($request->filled('q'), fn ($q) => $q
                ->where(function ($q) use ($request) {
                    $q->where('name', 'like', '%'.$request->input('q').'%')
                        ->orWhere('email', 'like', '%'.$request->input('q').'%');
                }))
            ->orderBy('is_active', 'desc')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('usuarios.index', compact('users'));
    }

    public function create(): View
    {
        $this->authorize('manage.users');

        return view('usuarios.form', ['user' => null, 'roles' => Role::cases()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('manage.users');

        $data = $this->validated($request, requiredPassword: true);

        $user = User::create([
            ...$data,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        AuditLog::log('user.created', $user);

        return redirect()->route('users.index')->with('success', 'Usuario creado.');
    }

    public function edit(User $user): View
    {
        $this->authorize('manage.users');

        return view('usuarios.form', ['user' => $user, 'roles' => Role::cases()]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('manage.users');

        $data = $this->validated($request, requiredPassword: false, ignoreUserId: $user->id);

        if ($user->is(auth()->user()) && $data['role'] !== Role::Admin->value) {
            return back()->withErrors(['role' => 'No puedes dejar de ser administrador desde tu propio usuario.'])->withInput();
        }

        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'password' => $data['password'] ? $data['password'] : $user->password,
        ]);

        AuditLog::log('user.updated', $user, ['changes' => $user->getChanges()]);

        return redirect()->route('users.index')->with('success', 'Usuario actualizado.');
    }

    /**
     * Activa o desactiva un usuario. No se permite desactivar el propio.
     * Al desactivar un dentista también se inactiva su ficha de doctor.
     */
    public function toggle(User $user): RedirectResponse
    {
        $this->authorize('manage.users');

        if ($user->is(auth()->user())) {
            return back()->withErrors(['user' => 'No puedes desactivar tu propio usuario.']);
        }

        $user->update(['is_active' => ! $user->is_active]);

        $user->provider?->update(['is_active' => $user->is_active]);

        AuditLog::log($user->is_active ? 'user.activated' : 'user.deactivated', $user);

        return back()->with('success', $user->is_active ? 'Usuario reactivado.' : 'Usuario desactivado (ya no puede entrar).');
    }

    protected function validated(Request $request, bool $requiredPassword, ?int $ignoreUserId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($ignoreUserId)],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => $requiredPassword
                ? ['required', 'string', 'min:8', 'confirmed']
                : ['nullable', 'string', 'min:8', 'confirmed'],
        ]);
    }
}
