<?php

declare(strict_types=1);

namespace Tests\Core;

use Dental\Core\Auth;
use Dental\Core\Nav;
use PHPUnit\Framework\TestCase;

final class NavTest extends TestCase
{
    public function testForReturnsEmptyListsWhenUserIsNull(): void
    {
        $auth = $this->createMock(Auth::class);
        $auth->method('user')->willReturn(null);

        $this->assertSame(
            ['primary' => [], 'secondary' => []],
            Nav::for($auth)
        );
    }

    public function testForReturnsOnlyHomeWhenAuthenticatedWithoutPermissions(): void
    {
        $auth = $this->createMock(Auth::class);
        $auth->method('user')->willReturn(['id' => 1, 'role' => 'guest']);
        $auth->method('can')->willReturn(false);
        $auth->method('check')->willReturn(false);

        $this->assertSame(
            [
                'primary' => [
                    ['label' => 'Inicio', 'href' => '/dashboard'],
                ],
                'secondary' => [],
            ],
            Nav::for($auth)
        );
    }

    public function testForIncludesAllPrimaryAndSecondaryItemsWhenPermitted(): void
    {
        $permissions = [
            'view.reminders' => true,
            'view.patients' => true,
            'view.patients.contact' => false,
            'view.reports' => true,
            'manage.providers' => true,
            'manage.chairs' => true,
            'manage.procedures' => true,
            'manage.users' => true,
            'manage.settings' => true,
            'view.audit_log' => true,
        ];

        $auth = $this->createMock(Auth::class);
        $auth->method('user')->willReturn(['id' => 1, 'role' => 'admin']);
        $auth->method('can')->willReturnCallback(
            static fn (string $perm): bool => $permissions[$perm] ?? false
        );
        $auth->method('check')->willReturn(true);

        $this->assertSame(
            [
                'primary' => [
                    ['label' => 'Inicio', 'href' => '/dashboard'],
                    ['label' => 'Recordatorios', 'href' => '/recordatorios'],
                    ['label' => 'Pacientes', 'href' => '/pacientes'],
                    ['label' => 'Reportes', 'href' => '/reportes'],
                ],
                'secondary' => [
                    ['label' => 'Dentistas', 'href' => '/dentistas'],
                    ['label' => 'Sillones', 'href' => '/sillones'],
                    ['label' => 'Procedimientos', 'href' => '/procedimientos'],
                    ['label' => 'Usuarios', 'href' => '/usuarios'],
                    ['label' => 'Configuración', 'href' => '/configuracion'],
                    ['label' => 'Accesibilidad', 'href' => '/configuracion/accesibilidad'],
                    ['label' => 'Bitácora', 'href' => '/bitacora'],
                ],
            ],
            Nav::for($auth)
        );
    }

    public function testForShowsPatientsWhenOnlyContactPermissionIsGranted(): void
    {
        $auth = $this->createMock(Auth::class);
        $auth->method('user')->willReturn(['id' => 2, 'role' => 'reception']);
        $auth->method('can')->willReturnCallback(
            static fn (string $perm): bool => $perm === 'view.patients.contact'
        );
        $auth->method('check')->willReturn(false);

        $nav = Nav::for($auth);

        $this->assertSame(
            [
                ['label' => 'Inicio', 'href' => '/dashboard'],
                ['label' => 'Pacientes', 'href' => '/pacientes'],
            ],
            $nav['primary']
        );
    }
}