<?php

declare(strict_types=1);

namespace Tests\Core;

use Dental\Core\Session;
use PHPUnit\Framework\TestCase;

final class SessionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        parent::tearDown();
    }

    public function testPutGetAndForgetOperateOnSession(): void
    {
        $this->assertNull(Session::get('missing'));
        $this->assertSame('fallback', Session::get('missing', 'fallback'));

        Session::put('theme', 'dark');
        $this->assertSame('dark', Session::get('theme'));

        Session::forget('theme');
        $this->assertNull(Session::get('theme'));
    }

    public function testFlashLifecycleAgesAndPullsOnce(): void
    {
        Session::flash('status', ['type' => 'success', 'message' => 'Guardado']);

        // Antes de envejecer el flash, aún no está en _flash vigente.
        $this->assertNull(Session::pull('status'));
        $this->assertArrayHasKey('status', $_SESSION['_flash_new']);

        // Envejece: _flash_new pasa a _flash y se limpia _flash_new.
        Session::ageFlash();
        $this->assertArrayNotHasKey('_flash_new', $_SESSION);

        // Primera lectura devuelve el valor y lo borra.
        $this->assertSame(
            ['type' => 'success', 'message' => 'Guardado'],
            Session::pull('status')
        );

        // Segunda lectura ya no existe.
        $this->assertSame('empty', Session::pull('status', 'empty'));
    }

    public function testAgeFlashExpiresPreviousFlashMessages(): void
    {
        $_SESSION['_flash'] = ['old' => 'mensaje viejo'];
        $_SESSION['_flash_new'] = ['new' => 'mensaje nuevo'];

        Session::ageFlash();

        $this->assertNull(Session::pull('old'));
        $this->assertSame('mensaje nuevo', Session::pull('new'));
    }

    public function testEnforceIdleAllowsGuestAndRefreshesActiveUser(): void
    {
        $this->assertTrue(Session::enforceIdle());

        $recent = time() - 120;
        $_SESSION['user_id'] = 4;
        $_SESSION['last_activity'] = $recent;

        $this->assertTrue(Session::enforceIdle());
        $this->assertGreaterThanOrEqual($recent, $_SESSION['last_activity']);
    }

    public function testEnforceIdleExpiresInactiveSessionAndSetsFlash(): void
    {
        $_SESSION['user_id'] = 4;
        $_SESSION['last_activity'] = time() - ((Session::IDLE_MINUTES * 60) + 10);

        $expired = Session::enforceIdle();

        $this->assertFalse($expired);
        $this->assertNull(Session::get('user_id'));
        $this->assertSame(
            'Tu sesión expiró por inactividad. Inicia sesión de nuevo.',
            $_SESSION['_flash_new']['error'] ?? null
        );
    }

    public function testRegenerateAndDestroyInCli(): void
    {
        $_SESSION['user_id'] = 1;
        Session::regenerate();
        $this->assertSame(1, Session::get('user_id'));

        Session::destroy();
        $this->assertSame([], $_SESSION);
    }
}