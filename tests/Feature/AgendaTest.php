<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\Chair;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\ProviderBlock;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use App\Services\ReminderService;
use App\Support\Phones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AgendaTest extends TestCase
{
    use RefreshDatabase;

    private function provider(): Provider
    {
        return Provider::create([
            'name' => 'Dr. Prueba',
            'type' => 'internal',
            'is_active' => true,
        ]);
    }

    private function patient(): Patient
    {
        return Patient::create([
            'first_name' => 'Ana',
            'last_name' => 'Garcia',
            'phone' => '6441234567',
        ]);
    }

    private function chair1(): Chair
    {
        return Chair::create(['name' => 'Sillon-1']);
    }

    private function chair2(): Chair
    {
        return Chair::create(['name' => 'Sillon-2']);
    }

    private function at(string $datetime): Carbon
    {
        return Carbon::parse($datetime, config('app.timezone'));
    }

    public function test_phone_normalization(): void
    {
        $this->assertSame('526441234567', Phones::normalize('6441234567'));
        $this->assertSame('526441234567', Phones::normalize('(644) 123-4567'));
        $this->assertSame('526441234567', Phones::normalize('5216441234567'));
        $this->assertSame('526441234567', Phones::normalize('52 644 123 4567'));
        $this->assertNull(Phones::normalize(''));
    }

    public function test_appointment_overlap_is_rejected(): void
    {
        $provider = $this->provider();
        $patient = $this->patient();
        $this->chair1();
        $this->chair2();

        Appointment::create([
            'patient_id' => $patient->id,
            'provider_id' => $provider->id,
            'chair_id' => $this->chair1()->id,
            'starts_at' => $this->at('2026-10-05 10:00'),
            'ends_at' => $this->at('2026-10-05 11:00'),
            'duration_minutes' => 60,
            'status' => AppointmentStatus::Scheduled,
        ]);

        $service = app(AppointmentService::class);

        // Empalma con el mismo dentista
        $conflict = $service->validate($provider->id, $this->chair2()->id, $this->at('2026-10-05 10:30'), $this->at('2026-10-05 11:30'));
        $this->assertNotNull($conflict);
        $this->assertStringContainsString('empalma', $conflict['error']);

        // Horario libre después no conflictúa
        $this->assertNull($service->validate($provider->id, $this->chair1()->id, $this->at('2026-10-05 11:00'), $this->at('2026-10-05 12:00')));
    }

    public function test_only_two_simultaneous_chairs_are_allowed(): void
    {
        $providerA = $this->provider();
        $providerB = Provider::create(['name' => 'Dr. B', 'type' => 'guest', 'is_active' => true]);
        $providerC = Provider::create(['name' => 'Dr. C', 'type' => 'guest', 'is_active' => true]);
        $patient = $this->patient();
        $chair1 = $this->chair1();
        $chair2 = $this->chair2();

        $service = app(AppointmentService::class);

        $create = fn ($p, $chair, $start, $end) => Appointment::create([
            'patient_id' => $patient->id, 'provider_id' => $p->id, 'chair_id' => $chair,
            'starts_at' => $this->at($start), 'ends_at' => $this->at($end),
            'duration_minutes' => 60,
            'status' => AppointmentStatus::Scheduled,
        ]);

        $create($providerA, $chair1->id, '2026-10-06 10:00', '2026-10-06 11:00');
        $create($providerB, $chair2->id, '2026-10-06 10:00', '2026-10-06 11:00');

        // Un tercer dentista no puede agendar mientras ambos sillones están ocupados
        $conflict = $service->validate($providerC->id, $chair1->id, $this->at('2026-10-06 10:15'), $this->at('2026-10-06 10:45'));
        $this->assertNotNull($conflict);
        $this->assertStringContainsString('ocupado a esa hora', $conflict['error']);
        $this->assertStringNotContainsString('empalma', $conflict['error']);

        // A las 11:00 sí hay espacio para cualquier dentista
        $this->assertNull($service->validate($providerC->id, $chair2->id, $this->at('2026-10-06 11:00'), $this->at('2026-10-06 12:00')));
    }

    public function test_availability_search_finds_free_slots(): void
    {
        $provider = $this->provider();
        $patient = $this->patient();
        $this->chair1();

        Appointment::create([
            'patient_id' => $patient->id,
            'provider_id' => $provider->id,
            'chair_id' => $this->chair1()->id,
            'starts_at' => $this->at('2026-10-07 10:00'),
            'ends_at' => $this->at('2026-10-07 11:00'),
            'duration_minutes' => 60,
            'status' => AppointmentStatus::Scheduled,
        ]);

        $slots = app(AvailabilityService::class)->nextSlots(
            $provider->id,
            30,
            $this->at('2026-10-07 00:00'),
            $this->at('2026-10-07 00:00')->addDays(1),
            10,
        );

        $this->assertTrue($slots->isNotEmpty());

        $overlaps = $slots->filter(fn ($s) => $s['start']->lt($this->at('2026-10-07 11:00')) && $s['end']->gt($this->at('2026-10-07 10:00')));
        $this->assertTrue($overlaps->isEmpty(), 'La búsqueda de disponibilidad entrega huecos dentro de una cita ocupada.');
    }

    public function test_provider_block_invalidates_schedule(): void
    {
        $provider = $this->provider();
        $patient = $this->patient();
        $this->chair1();

        ProviderBlock::create([
            'provider_id' => $provider->id,
            'starts_at' => $this->at('2026-10-08 09:00'),
            'ends_at' => $this->at('2026-10-08 18:00'),
            'type' => 'absence',
            'reason' => 'Consulta medica',
        ]);

        $result = app(AppointmentService::class)->validate(
            $provider->id, $this->chair1()->id,
            $this->at('2026-10-08 11:00'), $this->at('2026-10-08 12:00')
        );

        $this->assertNotNull($result);
        $this->assertStringContainsString('disponible', $result['error']);
    }

    public function test_reminder_rule_schedules_previous_evening_or_same_morning(): void
    {
        $provider = $this->provider();
        $patient = $this->patient();
        $chair = $this->chair1();

        $service = app(ReminderService::class);

        $morning = Appointment::create([
            'patient_id' => $patient->id, 'provider_id' => $provider->id, 'chair_id' => $chair->id,
            'starts_at' => $this->at('2026-10-12 10:00'), 'ends_at' => $this->at('2026-10-12 10:30'),
            'duration_minutes' => 30,
            'status' => AppointmentStatus::Scheduled,
        ]);
        $service->scheduleForAppointment($morning);

        $this->assertSame(
            $this->at('2026-10-11 17:00')->timestamp,
            $morning->reminders()->first()->scheduled_at->timestamp
        );

        $afternoon = Appointment::create([
            'patient_id' => $patient->id, 'provider_id' => $provider->id, 'chair_id' => $chair->id,
            'starts_at' => $this->at('2026-10-12 15:00'), 'ends_at' => $this->at('2026-10-12 15:30'),
            'duration_minutes' => 30,
            'status' => AppointmentStatus::Scheduled,
        ]);
        $service->scheduleForAppointment($afternoon);

        $this->assertSame(
            $this->at('2026-10-12 08:00')->timestamp,
            $afternoon->reminders()->first()->scheduled_at->timestamp
        );

        $this->assertSame('526441234567', $afternoon->reminders()->first()->recipient_phone);
    }

    public function test_status_change_writes_history_and_audit(): void
    {
        $provider = $this->provider();
        $patient = $this->patient();
        $chair = $this->chair1();
        $user = User::factory()->create(['role' => Role::Admin->value]);
        $this->actingAs($user);

        $appointment = Appointment::create([
            'patient_id' => $patient->id, 'provider_id' => $provider->id, 'chair_id' => $chair->id,
            'starts_at' => $this->at('2026-10-13 09:00'), 'ends_at' => $this->at('2026-10-13 09:30'),
            'duration_minutes' => 30,
            'status' => AppointmentStatus::Scheduled,
        ]);

        app(AppointmentService::class)->changeStatus($appointment, AppointmentStatus::Completed);

        $this->assertDatabaseHas('appointment_status_history', [
            'appointment_id' => $appointment->id,
            'to_status' => 'completed',
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'appointment.status_changed',
            'auditable_type' => Appointment::class,
            'auditable_id' => $appointment->id,
        ]);
    }

    public function test_create_appointment_via_http_creates_reminder(): void
    {
        $user = User::factory()->create(['role' => Role::Assistant->value]);
        $this->actingAs($user);

        $provider = $this->provider();
        $patient = $this->patient();
        $chair = $this->chair1();

        $this->post('/agenda/citas', [
            'patient_id' => $patient->id,
            'provider_id' => $provider->id,
            'chair_id' => $chair->id,
            'fecha' => '2026-10-14',
            'hora' => '09:00',
            'duration' => 30,
        ])->assertRedirect();

        $this->assertDatabaseHas('appointments', [
            'patient_id' => $patient->id,
            'provider_id' => $provider->id,
            'status' => 'scheduled',
        ]);

        $this->assertDatabaseHas('reminders', [
            'recipient_phone' => '526441234567',
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('appointment_status_history', ['to_status' => 'scheduled']);
    }

    public function test_quick_patient_requires_phone_and_normalizes_it(): void
    {
        $user = User::factory()->create(['role' => Role::Assistant->value]);
        $this->actingAs($user);

        $provider = $this->provider();
        $chair = $this->chair1();

        // Sin teléfono ni paciente seleccionado → error de validación
        $this->post('/agenda/citas', [
            'provider_id' => $provider->id,
            'fecha' => '2026-10-15',
            'hora' => '10:00',
            'duration' => 30,
        ])->assertSessionHasErrors(['new_patient_name']);

        $this->assertDatabaseCount('patients', 0);

        // Alta rápida válida: crea paciente, normaliza teléfono y agenda
        $this->post('/agenda/citas', [
            'new_patient_name' => 'Ana María López',
            'new_patient_phone' => '(644) 123-4567',
            'provider_id' => $provider->id,
            'chair_id' => $chair->id,
            'fecha' => '2026-10-15',
            'hora' => '10:00',
            'duration' => 30,
        ])->assertRedirect();

        $this->assertDatabaseHas('patients', [
            'first_name' => 'Ana',
            'last_name' => 'María López',
            'phone' => '526441234567',
        ]);
        $this->assertDatabaseHas('appointments', [
            'status' => 'scheduled',
        ]);
    }

    public function test_recordatorios_page_renders_due_reminders(): void
    {
        $user = User::factory()->create(['role' => Role::Assistant->value]);
        $this->actingAs($user);

        $provider = $this->provider();
        $patient = $this->patient();
        $chair = $this->chair1();

        $appointment = Appointment::create([
            'patient_id' => $patient->id, 'provider_id' => $provider->id, 'chair_id' => $chair->id,
            'starts_at' => Carbon::parse('tomorrow 10:00', config('app.timezone')),
            'ends_at' => Carbon::parse('tomorrow 10:30', config('app.timezone')),
            'duration_minutes' => 30,
            'status' => AppointmentStatus::Scheduled,
        ]);
        app(ReminderService::class)->scheduleForAppointment($appointment);

        $this->get('/recordatorios')->assertOk()->assertSee('Ana Garcia');
    }
}