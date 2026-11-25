<?php

declare(strict_types=1);

namespace Tests\Services;

use Dental\Contracts\ReminderSender;
use Dental\Repositories\ReminderRepository;
use Dental\Repositories\SettingRepository;
use Dental\Services\ReminderService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class ReminderServiceTest extends TestCase
{
    private ReminderRepository&MockObject $reminders;
    private SettingRepository&MockObject $settings;
    private ReminderSender&MockObject $sender;
    private ReminderService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reminders = $this->createMock(ReminderRepository::class);
        $this->settings = $this->createMock(SettingRepository::class);
        $this->sender = $this->createMock(ReminderSender::class);

        $this->service = new ReminderService(
            $this->reminders,
            $this->settings,
            $this->sender
        );
    }

    public function testScheduleDeletesPendingAndReturnsNullWhenPhoneIsInvalid(): void
    {
        $this->reminders
            ->expects($this->once())
            ->method('deletePending')
            ->with(42);

        $this->reminders
            ->expects($this->never())
            ->method('insert');

        $result = $this->service->schedule(42, 'abc', '2026-11-26 10:00:00', 7);

        $this->assertNull($result);
    }

    public function testScheduleComputesDueAtFromSettingsAndInsertsReminder(): void
    {
        $this->reminders
            ->expects($this->once())
            ->method('deletePending')
            ->with(15);

        $this->settings
            ->expects($this->once())
            ->method('get')
            ->with('reminder_rule')
            ->willReturn('{"cutoff_time":"12:00","previous_day_send_at":"17:00","same_day_send_at":"08:00","confirm_hours":6}');

        $this->sender
            ->expects($this->once())
            ->method('channel')
            ->willReturn('whatsapp');

        $this->reminders
            ->expects($this->once())
            ->method('insert')
            ->with(
                15,
                '2026-11-25 17:00:00',
                '526441234567',
                3,
                'whatsapp'
            )
            ->willReturn(101);

        $id = $this->service->schedule(15, '644-123-4567', '2026-11-26 10:00:00', 3);

        $this->assertSame(101, $id);
    }

    public function testDueAttachesProceduresPerAppointment(): void
    {
        $this->reminders
            ->expects($this->once())
            ->method('due')
            ->willReturn([
                ['id' => 1, 'appointment_id' => 10, 'patient_name' => 'Ana'],
                ['id' => 2, 'appointment_id' => 20, 'patient_name' => 'Luis'],
            ]);

        $this->reminders
            ->expects($this->once())
            ->method('proceduresFor')
            ->with([10, 20])
            ->willReturn([
                10 => 'Limpieza dental',
            ]);

        $rows = $this->service->due();

        $this->assertSame('Limpieza dental', $rows[0]['procedures']);
        $this->assertSame('', $rows[1]['procedures']);
    }

    public function testFindDelegatesToRepository(): void
    {
        $expected = ['id' => 9, 'status' => 'pending'];

        $this->reminders
            ->expects($this->once())
            ->method('find')
            ->with(9)
            ->willReturn($expected);

        $this->assertSame($expected, $this->service->find(9));
    }

    public function testMessageRendersTemplateWithReminderAndSettingsValues(): void
    {
        $this->settings
            ->method('get')
            ->willReturnMap([
                ['whatsapp_template', 'Hola {paciente}, cita el {fecha} a las {hora} con {dentista}. Confirmar antes: {confirmar_antes}. Política: {reglamento}'],
                ['reminder_rule', '{"confirm_hours":4}'],
                ['appointment_policy', 'Llegar 10 min antes.'],
            ]);

        $rendered = $this->service->message([
            'patient_name' => 'María López',
            'starts_at' => '2026-11-26 14:30:00',
            'provider_name' => 'Dr. Pérez',
        ]);

        $this->assertStringContainsString('María López', $rendered);
        $this->assertStringContainsString('26/11/2026', $rendered);
        $this->assertStringContainsString('14:30', $rendered);
        $this->assertStringContainsString('Dr. Pérez', $rendered);
        $this->assertStringContainsString('26/11/2026 a las 10:30', $rendered);
        $this->assertStringContainsString('Llegar 10 min antes.', $rendered);
    }

    public function testWaLinkPassesRecipientPhoneAndRenderedMessageToSender(): void
    {
        $this->settings
            ->method('get')
            ->willReturnMap([
                ['whatsapp_template', 'Cita para {paciente} el {fecha}'],
                ['reminder_rule', null],
                ['appointment_policy', 'Política de prueba'],
            ]);

        $reminder = [
            'recipient_phone' => '526441112233',
            'patient_name' => 'Carlos',
            'starts_at' => '2026-11-26 09:00:00',
            'provider_name' => 'Dra. Ruiz',
        ];

        $this->sender
            ->expects($this->once())
            ->method('link')
            ->with(
                '526441112233',
                $this->stringContains('Cita para Carlos el 26/11/2026')
            )
            ->willReturn('https://wa.me/526441112233?text=...');

        $link = $this->service->waLink($reminder);

        $this->assertSame('https://wa.me/526441112233?text=...', $link);
    }
    public function testMarkSentDelegatesToRepository(): void
    {
        $this->reminders
            ->expects($this->once())
            ->method('markSent')
            ->with(55, 8)
            ->willReturn(true);

        $this->assertTrue($this->service->markSent(55, 8));
    }

    public function testRecordResponseTrimsNotesAndNormalizesBlankToNull(): void
    {
        $this->reminders
            ->expects($this->exactly(2))
            ->method('recordResponse')
            ->willReturnMap([
                [77, 'confirmed', 'Prefiere en la tarde', 4, true],
                [78, 'cannot_attend', null, 4, true],
            ]);

        $this->assertTrue($this->service->recordResponse(77, 'confirmed', '   Prefiere en la tarde   ', 4));
        $this->assertTrue($this->service->recordResponse(78, 'cannot_attend', '   ', 4));
    }
}