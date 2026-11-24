<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Services\MessageTemplate;
use PHPUnit\Framework\TestCase;

/**
 * Tarjeta "Plantillas de mensajes editables con variables": validación y
 * render de MessageTemplate (puro, sin BD).
 */
final class MessageTemplateTest extends TestCase
{
    public function testRenderSustituyeTodasLasVariables(): void
    {
        $out = MessageTemplate::render(
            'Hola {paciente}, cita el {fecha} a las {hora} con {dentista}.',
            ['paciente' => 'Ana López', 'fecha' => '23/10/2026', 'hora' => '10:00', 'dentista' => 'Dra. Ruiz'],
        );

        $this->assertSame('Hola Ana López, cita el 23/10/2026 a las 10:00 con Dra. Ruiz.', $out);
    }

    public function testRenderRepiteUnaVariableVariasVeces(): void
    {
        $out = MessageTemplate::render('{paciente} y otra vez {paciente}', ['paciente' => 'Luis']);

        $this->assertSame('Luis y otra vez Luis', $out);
    }

    public function testRenderDejaVariablesDesconocidasIguales(): void
    {
        $out = MessageTemplate::render('valor {inexistente}', ['paciente' => 'Ana']);

        $this->assertSame('valor {inexistente}', $out);
    }

    public function testRenderConValorVacioDejaElCampoEnBlanco(): void
    {
        $out = MessageTemplate::render('Reglamento: {reglamento}', ['reglamento' => '']);

        $this->assertSame('Reglamento: ', $out);
    }

    public function testPlantillaValidaNoTieneError(): void
    {
        $this->assertNull(MessageTemplate::validate('Hola {paciente}, ¿ok?'));
        $this->assertNull(MessageTemplate::validate(MessageTemplate::DEFAULT));
    }

    public function testVariableDesconocidaSeRechazaConSuNombre(): void
    {
        $error = MessageTemplate::validate('Hola {cliente}');

        $this->assertNotNull($error);
        $this->assertStringContainsString('{cliente}', $error);
        $this->assertStringContainsString('{paciente}', $error);
    }

    public function testPlantillaVaciaSeRechaza(): void
    {
        $this->assertNotNull(MessageTemplate::validate('   '));
    }

    public function testPlantillaDemasiadoLargaSeRechaza(): void
    {
        $this->assertNotNull(MessageTemplate::validate(str_repeat('a', MessageTemplate::MAX + 1)));
    }
}
