<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportAndWeekTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::Admin->value]);
    }

    public function test_reportes_page_loads_with_default_period(): void
    {
        $this->actingAs($this->admin())->get('/reportes')->assertOk()->assertSee('Reportes');
    }

    public function test_reportes_accepts_iso_and_local_date_formats(): void
    {
        $this->actingAs($this->admin());

        $this->get('/reportes?desde=2026-08-01&hasta=2026-09-21')->assertOk();
        $this->get('/reportes?desde=01/08/2026&hasta=21/09/2026')->assertOk();
    }

    public function test_reportes_tolerates_invalid_dates(): void
    {
        $this->actingAs($this->admin());

        $this->get('/reportes?desde=invalid&hasta=tambien')->assertOk();
    }

    public function test_income_export_returns_csv(): void
    {
        $this->actingAs($this->admin());

        $this->get('/reportes/exportar/income?desde=01/08/2026&hasta=21/09/2026')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_week_view_renders(): void
    {
        $dentist = User::factory()->create(['role' => Role::Dentist->value]);

        $this->actingAs($dentist)->get('/agenda/semana')->assertOk()->assertSee('Semana del');
    }
}