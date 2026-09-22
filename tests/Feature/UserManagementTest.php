<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $extra = []): User
    {
        return User::factory()->create(['role' => Role::Admin->value, ...$extra]);
    }

    private function userData(array $overrides = []): array
    {
        return [
            'name' => 'Nuevo Usuario',
            'email' => 'nuevo@dentalfs.test',
            'role' => Role::Assistant->value,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            ...$overrides,
        ];
    }

    public function test_only_admin_can_access_users_module(): void
    {
        $dentist = User::factory()->create(['role' => Role::Dentist->value]);
        $assistant = User::factory()->create(['role' => Role::Assistant->value]);

        $this->actingAs($dentist)->get('/usuarios')->assertForbidden();
        $this->actingAs($dentist)->get('/usuarios/nuevo')->assertForbidden();

        $this->actingAs($assistant)->get('/usuarios')->assertForbidden();
    }

    public function test_admin_lists_users_and_sees_themselves(): void
    {
        $admin = $this->admin();
        User::factory()->create(['name' => 'Nuevo Usuario', 'role' => Role::Assistant->value]);

        $this->actingAs($admin)->get('/usuarios')->assertOk()->assertSee('Nuevo Usuario')->assertSee('(yo)');
    }

    public function test_admin_creates_user_and_it_can_login(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/usuarios', $this->userData())->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'nuevo@dentalfs.test', 'role' => Role::Assistant->value, 'is_active' => true]);

        $this->post('/logout');
        $this->post('/login', ['email' => 'nuevo@dentalfs.test', 'password' => 'secret123'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticated();
    }

    public function test_admin_creates_user_with_invalid_email_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post('/usuarios', $this->userData([
                'email' => 'no-es-correo',
            ]))
            ->assertSessionHasErrors('email');
    }

    public function test_duplicate_email_rejected(): void
    {
        User::factory()->create(['email' => 'repetido@dentalfs.test']);

        $this->actingAs($this->admin())
            ->post('/usuarios', $this->userData(['email' => 'repetido@dentalfs.test']))
            ->assertSessionHasErrors('email');
    }

    public function test_update_user_keeps_password_when_left_blank(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create([
            'email' => 'a-editar@dentalfs.test',
            'password' => Hash::make('password-vieja'),
            'role' => Role::Assistant->value,
        ]);

        $this->actingAs($admin)
            ->patch("/usuarios/{$user->id}", [
                'name' => 'Nombre Editado',
                'email' => 'a-editar@dentalfs.test',
                'role' => Role::Dentist->value,
                'password' => '',
            ])
            ->assertRedirect(route('users.index'));

        $user->refresh();

        $this->assertSame('Nombre Editado', $user->name);
        $this->assertSame(Role::Dentist->value, $user->role->value);
        $this->assertTrue(Hash::check('password-vieja', $user->password));
    }

    public function test_update_requires_min_password_when_filled(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['role' => Role::Assistant->value]);

        $this->actingAs($admin)
            ->patch("/usuarios/{$user->id}", [
                'name' => $user->name,
                'email' => $user->email,
                'role' => Role::Assistant->value,
                'password' => 'corta',
                'password_confirmation' => 'corta',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_admin_cannot_deactivate_their_own_account(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post("/usuarios/{$admin->id}/alternar")
            ->assertSessionHasErrors('user');

        $this->assertTrue($admin->refresh()->is_active);
    }

    public function test_admin_cannot_demote_themselves(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->patch("/usuarios/{$admin->id}", [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => Role::Dentist->value,
                'password' => '',
            ])
            ->assertSessionHasErrors('role');

        $this->assertSame(Role::Admin->value, $admin->refresh()->role->value);
    }

    public function test_deactivated_user_cannot_login(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['role' => Role::Assistant->value]);

        $this->actingAs($admin)->post("/usuarios/{$user->id}/alternar")->assertSessionHasNoErrors();
        $this->assertFalse($user->refresh()->is_active);

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_reactivating_user_restores_login(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['role' => Role::Assistant->value, 'is_active' => false]);

        $this->actingAs($admin)->post("/usuarios/{$user->id}/alternar")->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->is_active);
    }
}
