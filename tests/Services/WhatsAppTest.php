<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Services\WhatsApp;
use PHPUnit\Framework\TestCase;

/**
 * Tarjeta "Botón wa.me + normalización de teléfono": formato internacional
 * mexicano y URL con mensaje precargado (puro, sin BD).
 */
final class WhatsAppTest extends TestCase
{
    public function testNumeroLocalDeDiezDigitosSePrefijaCon52(): void
    {
        $this->assertSame('526441234567', WhatsApp::normalize('6441234567'));
    }

    public function testNumeroConFormatoSeNormaliza(): void
    {
        $this->assertSame('526441234567', WhatsApp::normalize('644-123-4567'));
        $this->assertSame('526441234567', WhatsApp::normalize('  644 123 4567  '));
    }

    public function testNumeroInternacionalSeConserva(): void
    {
        $this->assertSame('526441234567', WhatsApp::normalize('+52 644 123 4567'));
        $this->assertSame('526441234567', WhatsApp::normalize('526441234567'));
        $this->assertSame('5216441234567', WhatsApp::normalize('5216441234567'));
    }

    public function testNumerosInvalidosDanNull(): void
    {
        $this->assertNull(WhatsApp::normalize('5550101'));   // muy corto
        $this->assertNull(WhatsApp::normalize(''));          // vacío
        $this->assertNull(WhatsApp::normalize('123abc'));    // con letras
        $this->assertNull(WhatsApp::normalize('6441234567890')); // largo raro
    }

    public function testLinkIncluyeNumeroYMensajeCodificado(): void
    {
        $link = WhatsApp::link('526441234567', 'Hola Ana, ¿ok?');

        $this->assertSame(
            'https://wa.me/526441234567?text=Hola%20Ana%2C%20%C2%BFok%3F',
            $link,
        );
    }

    public function testLinkSinNumeroEsNull(): void
    {
        $this->assertNull(WhatsApp::link(null, 'x'));
        $this->assertNull(WhatsApp::link('', 'x'));
    }

    public function testLinkCodificaSaltosDeLinea(): void
    {
        $link = WhatsApp::link('526441234567', "línea1\nlínea2");

        $this->assertNotNull($link);
        $this->assertStringContainsString('%0A', $link);
        $this->assertStringNotContainsString("\n", $link);
    }
}
