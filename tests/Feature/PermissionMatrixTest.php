<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role): User
    {
        return User::factory()->create(['role' => $role->value]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_assistant_can_access_only_its_allowed_modules(): void
    {
        $user = $this->user(Role::Assistant);

        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->actingAs($user)->get('/agenda')->assertOk();
        $this->actingAs($user)->get('/recordatorios')->assertOk();
        $this->actingAs($user)->get('/pacientes')->assertOk(); // solo datos de contacto

        $this->actingAs($user)->get('/reportes')->assertForbidden();
        $this->actingAs($user)->get('/usuarios')->assertForbidden();
        $this->actingAs($user)->get('/configuracion')->assertForbidden();
    }

    public function test_dentist_can_access_agenda_records_and_presupuestos_modules(): void
    {
        $user = $this->user(Role::Dentist);

        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->actingAs($user)->get('/agenda')->assertOk();
        $this->actingAs($user)->get('/recordatorios')->assertOk();
        $this->actingAs($user)->get('/pacientes')->assertOk();

        $this->actingAs($user)->get('/reportes')->assertForbidden();
        $this->actingAs($user)->get('/usuarios')->assertForbidden();
        $this->actingAs($user)->get('/configuracion')->assertForbidden();
    }

    public function test_admin_can_access_every_module(): void
    {
        $user = $this->user(Role::Admin);

        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->actingAs($user)->get('/agenda')->assertOk();
        $this->actingAs($user)->get('/recordatorios')->assertOk();
        $this->actingAs($user)->get('/pacientes')->assertOk();
        $this->actingAs($user)->get('/reportes')->assertOk();
        $this->actingAs($user)->get('/usuarios')->assertOk();
        $this->actingAs($user)->get('/configuracion')->assertOk();
    }
}
