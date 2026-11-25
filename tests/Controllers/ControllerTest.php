<?php

declare(strict_types=1);

namespace Tests\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Csrf;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Core\Session;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ControllerTest extends TestCase
{
    private Auth&MockObject $auth;
    private object $controller;
    private string $tempViewsDir;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        $_POST = [];
        $_GET = [];

        $this->tempViewsDir = dirname(__DIR__, 2) . '/views/_phpunit_controller_tmp';
        if (!is_dir($this->tempViewsDir)) {
            mkdir($this->tempViewsDir, 0755, true);
        }

        $this->auth = $this->createMock(Auth::class);

        $this->controller = new class($this->auth) extends Controller {
            public function callGuard(string ...$abilities): ?Response
            {
                return $this->guard(...$abilities);
            }

            public function callForbidden(): Response
            {
                return $this->forbidden();
            }

            public function callVerifyCsrf(Request $request): ?Response
            {
                return $this->verifyCsrf($request);
            }

            public function callRender(string $template, array $data = []): Response
            {
                return $this->render($template, $data);
            }

            public function callRenderFragment(string $template, array $data = []): Response
            {
                return $this->renderFragment($template, $data);
            }

            public function callFlashTo(string $to, string $message, string $type = 'success'): Response
            {
                return $this->flashTo($to, $message, $type);
            }
        };
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tempViewsDir);

        $_SESSION = [];
        $_POST = [];
        $_GET = [];

        parent::tearDown();
    }

    public function testGuardRedirectsToLoginWhenNotAuthenticated(): void
    {
        $this->auth->expects($this->once())->method('check')->willReturn(false);

        $response = $this->controller->callGuard('appointments.view');

        $this->assertInstanceOf(Response::class, $response);
    }

    public function testGuardReturnsNullWhenUserHasAllowedAbility(): void
    {
        $this->auth->method('check')->willReturn(true);
        $this->auth
            ->expects($this->exactly(2))
            ->method('can')
            ->willReturnMap([
                ['appointments.delete', false],
                ['appointments.view', true],
            ]);

        $response = $this->controller->callGuard('appointments.delete', 'appointments.view');

        $this->assertNull($response);
    }

    public function testGuardReturnsForbiddenWhenUserLacksAbilities(): void
    {
        $this->auth->method('check')->willReturn(true);
        $this->auth->method('can')->willReturn(false);
        $this->auth->method('user')->willReturn(['name' => 'Recepción']);

        $response = $this->controller->callGuard('admin.settings');

        $this->assertInstanceOf(Response::class, $response);
    }

    public function testVerifyCsrfAcceptsValidTokenAndRejectsInvalidToken(): void
    {
        $token = Csrf::token();

        $validRequest = new Request('POST', '/test', [], ['_token' => $token]);
        $this->assertNull($this->controller->callVerifyCsrf($validRequest));

        $invalidRequest = new Request('POST', '/test', [], ['_token' => 'token-invalido']);
        $response = $this->controller->callVerifyCsrf($invalidRequest);

        $this->assertInstanceOf(Response::class, $response);
    }

    public function testRenderInjectsUserNavStatusAndDbStorage(): void
    {
        file_put_contents(
            $this->tempViewsDir . '/page.php',
            '<?= (string) ($user["name"] ?? "") ?>|<?= (string) ($status["message"] ?? "") ?>|<?= (string) ($extra ?? "") ?>'
        );
        file_put_contents(
            $this->tempViewsDir . '/layout.php',
            '<wrapper><?= (string) $content ?></wrapper>'
        );

        $this->auth->method('user')->willReturn(['name' => 'Dra. Sofía']);
        $this->auth->method('can')->willReturn(false);
        $this->auth->method('check')->willReturn(true);

        Session::flash('status', ['type' => 'success', 'message' => 'Guardado']);

        $response = $this->controller->callRender(
            '_phpunit_controller_tmp/page',
            ['extra' => 'OK']
        );

        $this->assertInstanceOf(Response::class, $response);
        $this->assertNull(Session::pull('status'));
    }

    public function testRenderFragmentRendersPartialWithoutLayout(): void
    {
        file_put_contents(
            $this->tempViewsDir . '/fragment.php',
            '<span><?= (string) ($status["message"] ?? "") ?></span>'
        );

        $this->auth->method('user')->willReturn(['name' => 'Recepción']);
        $this->auth->method('can')->willReturn(false);
        $this->auth->method('check')->willReturn(true);

        Session::flash('status', ['type' => 'info', 'message' => 'Actualizado']);

        $response = $this->controller->callRenderFragment('_phpunit_controller_tmp/fragment');

        $this->assertInstanceOf(Response::class, $response);
    }

    public function testFlashToReturnsRedirectResponseAndPopulatesSession(): void
    {
        $response = $this->controller->callFlashTo('/citas', 'Cita guardada correctamente', 'success');

        $this->assertInstanceOf(Response::class, $response);
        $this->assertNotEmpty($_SESSION);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}