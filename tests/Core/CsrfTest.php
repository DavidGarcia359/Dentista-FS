<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Csrf;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testTokenSeGeneraUnaSolaVez(): void
    {
        $first = Csrf::token();
        $second = Csrf::token();

        $this->assertSame($first, $second);
        $this->assertSame(64, strlen($first));
        $this->assertMatchesRegularExpression('/^[0-9a-f]+$/', $first);
    }

    public function testVerificacionAceptaElTokenValido(): void
    {
        $token = Csrf::token();

        $this->assertTrue(Csrf::verify($token));
    }

    public function testVerificacionRechazaTokenIncorrecto(): void
    {
        Csrf::token();

        $this->assertFalse(Csrf::verify('atacante'));
    }

    public function testVerificacionRechazaNuloOVacio(): void
    {
        Csrf::token();

        $this->assertFalse(Csrf::verify(null));
        $this->assertFalse(Csrf::verify(''));
    }

    public function testVerificacionFallaSinTokenEnSesion(): void
    {
        $this->assertFalse(Csrf::verify('cualquiera'));
    }

    public function testCampoOcultoIncluyeElToken(): void
    {
        $field = Csrf::field();

        $this->assertStringContainsString('name="_token"', $field);
        $this->assertStringContainsString(Csrf::token(), $field);
    }
}
