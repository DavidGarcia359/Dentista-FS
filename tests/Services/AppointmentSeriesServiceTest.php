<?php

declare(strict_types=1);

namespace Tests\Services;

use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\AppointmentSeriesRepository;
use Dental\Services\AppointmentSeriesService;
use Dental\Services\AppointmentService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AppointmentSeriesServiceTest extends TestCase
{
    private AppointmentSeriesRepository&MockObject $seriesRepo;
    private AppointmentRepository&MockObject $appointmentsRepo;
    private AppointmentService&MockObject $validator;
    private AppointmentSeriesService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seriesRepo = $this->createMock(AppointmentSeriesRepository::class);
        $this->appointmentsRepo = $this->createMock(AppointmentRepository::class);
        $this->validator = $this->createMock(AppointmentService::class);

        $this->service = new AppointmentSeriesService(
            $this->seriesRepo,
            $this->appointmentsRepo,
            $this->validator
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'patient_id' => 1,
            'provider_id' => 2,
            'chair_id' => 1,
            'procedure_id' => 3,
            'duration' => 30,
            'fecha' => '2026-12-10',
            'hora' => '09:00',
            'visits' => 3,
            'notes' => 'Control ortodoncia',
            'user_id' => 1,
        ], $overrides);
    }

    public function testMonthAddAdjustsEndOfMonthAndYearRollover(): void
    {
        $this->assertSame('2026-12-10', AppointmentSeriesService::monthAdd('2026-12-10', 0));
        $this->assertSame('2026-02-28', AppointmentSeriesService::monthAdd('2026-01-31', 1));
        $this->assertSame('2024-02-29', AppointmentSeriesService::monthAdd('2024-01-31', 1));
        $this->assertSame('2027-02-15', AppointmentSeriesService::monthAdd('2026-11-15', 3));
    }

    public function testCreateRejectsInvalidInputWithoutTouchingRepositories(): void
    {
        $this->seriesRepo->expects($this->never())->method('create');
        $this->appointmentsRepo->expects($this->never())->method('create');

        $resInvalidIds = $this->service->create($this->validPayload(['patient_id' => 0]));
        $this->assertNotNull($resInvalidIds['error']);
        $this->assertNull($resInvalidIds['series_id']);
        $this->assertSame([], $resInvalidIds['visits']);

        $resInvalidUser = $this->service->create($this->validPayload(['user_id' => 0]));
        $this->assertSame('No se pudo identificar al usuario que agenda la serie.', $resInvalidUser['error']);

        $resInvalidDate = $this->service->create($this->validPayload(['fecha' => '10-12-2026']));
        $this->assertSame('Indica una fecha de inicio válida.', $resInvalidDate['error']);

        $resInvalidTime = $this->service->create($this->validPayload(['hora' => '25:99']));
        $this->assertSame('Indica una hora válida (HH:MM).', $resInvalidTime['error']);

        $resInvalidVisits = $this->service->create($this->validPayload(['visits' => 0]));
        $this->assertStringContainsString('visitas', (string) $resInvalidVisits['error']);

        $resInvalidDuration = $this->service->create($this->validPayload(['duration' => 10]));
        $this->assertStringContainsString('duración', (string) $resInvalidDuration['error']);
    }

    public function testCreateStopsAllOrNothingWhenAVisitHasConflict(): void
    {
        $this->validator
            ->expects($this->exactly(2))
            ->method('validate')
            ->willReturnOnConsecutiveCalls(
                null,
                'Horario ocupado'
            );

        $this->seriesRepo->expects($this->never())->method('create');
        $this->appointmentsRepo->expects($this->never())->method('create');

        $result = $this->service->create($this->validPayload(['visits' => 3]));

        $this->assertNull($result['series_id']);
        $this->assertSame([], $result['visits']);
        $this->assertSame('Visita 2 (10/01/2027): Horario ocupado', $result['error']);
    }

    public function testCreateSucceedsAndReturnsSeriesAndVisits(): void
    {
        $payload = $this->validPayload([
            'fecha' => '2026-12-01',
            'hora' => '10:30',
            'duration' => 45,
            'visits' => 2,
        ]);

        $this->validator
            ->expects($this->exactly(2))
            ->method('validate')
            ->willReturn(null);

        $this->seriesRepo
            ->expects($this->once())
            ->method('create')
            ->with(1, 2, 1, 3, 45, '2026-12-01', '10:30', 2, 'Control ortodoncia')
            ->willReturn(77);

        $this->appointmentsRepo
            ->expects($this->exactly(2))
            ->method('create')
            ->willReturnOnConsecutiveCalls(101, 102);

        $result = $this->service->create($payload);

        $this->assertNull($result['error']);
        $this->assertSame(77, $result['series_id']);
        $this->assertCount(2, $result['visits']);
        $this->assertSame(['id' => 101, 'starts_at' => '2026-12-01 10:30:00'], $result['visits'][0]);
        $this->assertSame(['id' => 102, 'starts_at' => '2027-01-01 10:30:00'], $result['visits'][1]);
    }

    public function testCreateRollsBackCreatedAppointmentsAndSeriesOnFailure(): void
    {
        $this->validator->method('validate')->willReturn(null);
        $this->seriesRepo->method('create')->willReturn(50);

        $this->appointmentsRepo
            ->expects($this->exactly(2))
            ->method('create')
            ->willReturnOnConsecutiveCalls(
                201,
                $this->throwException(new RuntimeException('Error al insertar'))
            );

        $this->appointmentsRepo
            ->expects($this->once())
            ->method('delete')
            ->with(201);

        $this->seriesRepo
            ->expects($this->once())
            ->method('delete')
            ->with(50);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Error al insertar');

        $this->service->create($this->validPayload(['visits' => 2]));
    }
}