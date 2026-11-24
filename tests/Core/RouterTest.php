<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\MethodNotAllowedException;
use Dental\Core\NotFoundException;
use Dental\Core\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testRutaSimpleDisparaSuHandler(): void
    {
        $router = new Router();
        $router->get('/saludo', static fn (): string => 'hola', 'saludo');

        $match = $router->dispatch('GET', '/saludo');

        $this->assertSame('saludo', $match['name']);
        $this->assertSame([], $match['params']);
        $this->assertSame('hola', ($match['handler'])());
    }

    public function testExtraeParametrosDeLaRuta(): void
    {
        $router = new Router();
        $router->get('/pacientes/{id}/citas/{cita}', static fn (): string => 'ok');

        $match = $router->dispatch('GET', '/pacientes/7/citas/3');

        $this->assertSame(['id' => '7', 'cita' => '3'], $match['params']);
    }

    public function testRutaDesconocidaLanza404(): void
    {
        $router = new Router();
        $router->get('/existe', static fn (): string => 'ok');

        $this->expectException(NotFoundException::class);
        $router->dispatch('GET', '/no-existe');
    }

    public function testPrefijoNoBastaParaCoincidir(): void
    {
        $router = new Router();
        $router->get('/pacientes/nuevo', static fn (): string => 'ok');

        $this->expectException(NotFoundException::class);
        $router->dispatch('GET', '/pacientes');
    }

    public function testMetodoIncorrectoLanza405ConLosPermitidos(): void
    {
        $router = new Router();
        $router->get('/citas', static fn (): string => 'ok');

        try {
            $router->dispatch('POST', '/citas');
            $this->fail('Se esperaba MethodNotAllowedException');
        } catch (MethodNotAllowedException $e) {
            $this->assertSame(['GET'], $e->allowed());
        }
    }

    public function testUrlNombradaSustituyeParametros(): void
    {
        $router = new Router();
        $router->get('/pacientes/{id}', static fn (): string => 'ok', 'pacientes.show');

        $this->assertSame('/pacientes/42', $router->url('pacientes.show', ['id' => 42]));
    }

    public function testUrlDeRutaInexistenteLanza404(): void
    {
        $router = new Router();

        $this->expectException(NotFoundException::class);
        $router->url('no.existe');
    }
}
