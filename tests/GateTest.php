<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Gate;
use PHPUnit\Framework\TestCase;

final class GateTest extends TestCase
{
    private Gate $gate;

    /** @var array{abilities: list<string>, roles: array<string, list<string>>} */
    private array $matrix;

    protected function setUp(): void
    {
        $this->matrix = require dirname(__DIR__) . '/config/permissions.php';
        $this->gate = new Gate($this->matrix);
    }

    public function testAdminTieneAccesoTotal(): void
    {
        foreach ($this->matrix['abilities'] as $ability) {
            $this->assertTrue(
                $this->gate->allows('admin', $ability),
                "admin debería poder: {$ability}",
            );
        }

        $this->assertTrue($this->gate->allows('admin', 'cualquier.cosa'));
    }

    public function testDentistaVeHistoriaClinicaPeroNoReportesNiUsuarios(): void
    {
        $this->assertTrue($this->gate->allows('dentist', 'view.medical_history'));
        $this->assertTrue($this->gate->allows('dentist', 'manage.presupuestos'));
        $this->assertTrue($this->gate->allows('dentist', 'manage.payments'));

        $this->assertFalse($this->gate->allows('dentist', 'view.reports'));
        $this->assertFalse($this->gate->allows('dentist', 'manage.users'));
        $this->assertFalse($this->gate->allows('dentist', 'manage.settings'));
    }

    public function testAsistenteSoloContactoSinHistoriaNiPagos(): void
    {
        $this->assertTrue($this->gate->allows('assistant', 'view.patients.contact'));
        $this->assertTrue($this->gate->allows('assistant', 'manage.appointments'));

        $this->assertFalse($this->gate->allows('assistant', 'view.patients'));
        $this->assertFalse($this->gate->allows('assistant', 'view.medical_history'));
        $this->assertFalse($this->gate->allows('assistant', 'manage.payments'));
        $this->assertFalse($this->gate->allows('assistant', 'view.reports'));
    }

    public function testRolDesconocidoSinAcceso(): void
    {
        $this->assertFalse($this->gate->allows('recepcionista', 'view.dashboard'));
    }

    public function testSinRolNoHayAcceso(): void
    {
        $this->assertFalse($this->gate->allows(null, 'view.dashboard'));
        $this->assertFalse($this->gate->allows('', 'view.dashboard'));
    }

    public function testTodaHabilidadDeRolesEstaDeclaradaEnAbilities(): void
    {
        foreach ($this->matrix['roles'] as $role => $abilities) {
            foreach ($abilities as $ability) {
                $this->assertContains(
                    $ability,
                    $this->matrix['abilities'],
                    "El rol {$role} usa la habilidad no declarada: {$ability}",
                );
            }
        }
    }
}
