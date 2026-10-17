<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Services\WhatsAppManualSender;
use PHPUnit\Framework\TestCase;

/**
 * Tarjeta "Interfaz ReminderSender": el proveedor manual del MVP
 * (WhatsAppManualSender) expone el canal, genera el enlace wa.me y nunca
 * envía solo. Un Cloud API futuro implementaría send() con envío real.
 */
final class WhatsAppSenderTest extends TestCase
{
    private WhatsAppManualSender $sender;

    protected function setUp(): void
    {
        $this->sender = new WhatsAppManualSender();
    }

    public function testCanalWhatsapp(): void
    {
        $this->assertSame('whatsapp', $this->sender->channel());
    }

    public function testLinkConstruyeWaMeConMensaje(): void
    {
        $link = $this->sender->link('526441234567', 'Hola, te recuerdo tu cita.');

        $this->assertSame('https://wa.me/526441234567?text=Hola%2C%20te%20recuerdo%20tu%20cita.', $link);
    }

    public function testLinkNuloSinTelefonoUtilizable(): void
    {
        $this->assertNull($this->sender->link('no-telefono', 'Hola'));
    }

    public function testSendManualNuncaEnviaSolo(): void
    {
        // El MVP manual siempre devuelve false: el envío lo hace la
        // persona abriendo el enlace desde la pantalla de pendientes.
        $this->assertFalse($this->sender->send('526441234567', 'Hola'));
    }
}
