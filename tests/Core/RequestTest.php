<?php

declare(strict_types=1);

namespace Tests\Core;

use Dental\Core\Request;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    private array $serverBackup = [];
    private array $getBackup = [];
    private array $postBackup = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->serverBackup = $_SERVER;
        $this->getBackup = $_GET;
        $this->postBackup = $_POST;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        $_GET = $this->getBackup;
        $_POST = $this->postBackup;

        parent::tearDown();
    }

    public function testGettersReturnMethodAndPath(): void
    {
        $request = new Request('put', '/citas/12');

        $this->assertSame('put', $request->method());
        $this->assertSame('/citas/12', $request->path());
    }

    public function testInputPrefersBodyOverQueryAndReturnsDefaultWhenMissing(): void
    {
        $request = new Request(
            'POST',
            '/pacientes',
            ['page' => '2', 'filter' => 'activos'],
            ['filter' => 'inactivos', 'name' => 'Ana']
        );

        $this->assertSame('inactivos', $request->input('filter'));
        $this->assertSame('Ana', $request->input('name'));
        $this->assertSame('2', $request->input('page'));
        $this->assertNull($request->input('missing'));
        $this->assertSame('fallback', $request->input('missing', 'fallback'));
    }

    public function testQueryReadsOnlyFromQueryParameters(): void
    {
        $request = new Request(
            'GET',
            '/agenda',
            ['fecha' => '2026-12-01'],
            ['fecha' => '2026-12-02']
        );

        $this->assertSame('2026-12-01', $request->query('fecha'));
        $this->assertNull($request->query('otro'));
        $this->assertSame('default-val', $request->query('otro', 'default-val'));
    }

    public function testHeaderNormalizesNameAndReadsFromServer(): void
    {
        $_SERVER['HTTP_HX_REQUEST'] = 'true';
        $_SERVER['HTTP_X_CUSTOM_TOKEN'] = 'abc-123';

        $request = new Request('GET', '/');

        $this->assertSame('true', $request->header('HX-Request'));
        $this->assertSame('abc-123', $request->header('x-custom-token'));
        $this->assertNull($request->header('X-Missing'));
        $this->assertSame('no-header', $request->header('X-Missing', 'no-header'));
    }

    public function testFromGlobalsBuildsRequestFromSuperglobals(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'post';
        $_SERVER['REQUEST_URI'] = '/recordatorios/enviar?tab=pendientes';
        $_GET = ['tab' => 'pendientes'];
        $_POST = ['id' => '9'];

        $request = Request::fromGlobals();

        $this->assertSame('POST', $request->method());
        $this->assertSame('/recordatorios/enviar', $request->path());
        $this->assertSame('pendientes', $request->query('tab'));
        $this->assertSame('9', $request->input('id'));
    }

    public function testFromGlobalsUsesDefaultsWhenServerKeysAreMissing(): void
    {
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
        $_GET = [];
        $_POST = [];

        $request = Request::fromGlobals();

        $this->assertSame('GET', $request->method());
        $this->assertSame('/', $request->path());
    }
}