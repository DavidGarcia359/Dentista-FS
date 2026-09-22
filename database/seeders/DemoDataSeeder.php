<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\TreatmentPlanStatus;
use App\Models\Appointment;
use App\Models\Chair;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Procedure;
use App\Models\Provider;
use App\Models\TreatmentPlan;
use App\Models\User;
use App\Services\ReminderService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    private array $patients = [];

    public function run(): void
    {
        if (Patient::exists()) {
            $this->command?->warn('Ya existen pacientes; el seeder demo se omitió.');

            return;
        }

        if (Chair::count() === 0) {
            $this->call(ChairSeeder::class);
        }

        $this->seedPatients();

        $this->seedAppointments();

        $this->seedTreatmentPlan();
    }

    protected function seedPatients(): void
    {
        $rows = [
            [
                'first_name' => 'Sofía', 'last_name' => 'Hernández', 'phone' => '6441029374',
                'email' => 'sofia.hernandez@example.com', 'birth_date' => '1992-04-18', 'referred_by' => 'Google',
                'allergies' => 'Penicilina', 'smoking' => false, 'pregnancy' => false,
            ],
            [
                'first_name' => 'Miguel', 'last_name' => 'Torres', 'phone' => '6442091188',
                'email' => 'miguel.torres@example.com', 'birth_date' => '1985-09-30', 'referred_by' => 'Paciente',
                'medications' => 'Metformina', 'smoking' => true,
            ],
            [
                'first_name' => 'Lucía', 'last_name' => 'Ramírez', 'phone' => '6443154672',
                'email' => null, 'birth_date' => '2001-01-12', 'referred_by' => null,
                'allergies' => 'Látex', 'pregnancy' => true,
            ],
            [
                'first_name' => 'Jorge', 'last_name' => 'Sánchez', 'phone' => '6448027719',
                'email' => 'jorge.sanchez@example.com', 'birth_date' => '1978-11-05', 'referred_by' => 'Publicidad',
                'medications' => 'Losartán', 'smoking' => false,
            ],
            [
                'first_name' => 'Mariana', 'last_name' => 'Cruz', 'phone' => '6445664301',
                'email' => null, 'birth_date' => '1998-06-22', 'referred_by' => null,
                'pregnancy' => false,
            ],
        ];

        foreach ($rows as $row) {
            $history = array_intersect_key($row, array_flip(['pathological_history', 'allergies', 'medications', 'pregnancy', 'smoking']));
            $patient = Patient::create(array_diff_key($row, array_flip(['pathological_history', 'allergies', 'medications', 'pregnancy', 'smoking'])));

            MedicalHistory::create([
                'patient_id' => $patient->id,
                'pathological_history' => $history['pathological_history'] ?? null,
                'allergies' => $history['allergies'] ?? null,
                'medications' => $history['medications'] ?? null,
                'pregnancy' => $history['pregnancy'] ?? null,
                'smoking' => $history['smoking'] ?? null,
                'consent_agreed_at' => now()->subMonth(),
                'privacy_agreed_at' => now()->subMonth(),
            ]);

            $this->patients[] = $patient;
        }

        $patient = $this->patients[0];
        $patient->clinicalNotes()->create([
            'body' => 'Primera consulta: paciente refiere sensibilidad dental. Se programó limpieza.',
            'provider_id' => Provider::first()?->id,
        ]);
    }

    protected function seedAppointments(): void
    {
        $providers = Provider::all();
        $chairs = Chair::orderBy('sort')->pluck('id')->all();
        $procedures = Procedure::all();
        $admin = User::where('email', 'admin@dentalfs.test')->value('id');
        $reminders = app(ReminderService::class);

        if ($providers->isEmpty() || count($chairs) === 0) {
            return;
        }

        $now = Carbon::now(config('app.timezone'));

        $make = function (Patient $patient, int $dayOffset, string $time, AppointmentStatus $status, int $duration = 30) use ($providers, $chairs, $procedures, $admin, $now, $reminders): void {
            $start = (clone $now)->addDays($dayOffset)->hour((int) substr($time, 0, 2))->minute((int) substr($time, 3, 2))->second(0);
            $end = (clone $start)->addMinutes($duration);

            $provider = $providers->random();
            $procedure = $procedures->where('category', 'preventiva')->first();

            $appointment = Appointment::create([
                'patient_id' => $patient->id,
                'provider_id' => $provider->id,
                'chair_id' => $chairs[abs($dayOffset) % count($chairs)],
                'starts_at' => $start,
                'ends_at' => $end,
                'duration_minutes' => $duration,
                'status' => $status,
                'notes' => $status === AppointmentStatus::NoShow ? 'No se presentó' : null,
            ]);

            $appointment->procedures()->attach(optional($procedure)->id ? [$procedure->id] : []);
            $appointment->statusHistory()->create([
                'from_status' => null,
                'to_status' => $status,
                'user_id' => $admin,
                'notes' => 'Dato de demostración',
            ]);

            if ($status === AppointmentStatus::Scheduled || $status === AppointmentStatus::Confirmed) {
                $reminders->scheduleForAppointment($appointment);
            }
        };

        // Histórico de la semana pasada
        $make($this->patients[0], -6, '10:00', AppointmentStatus::Confirmed);
        $make($this->patients[1], -5, '11:00', AppointmentStatus::Completed);
        $make($this->patients[2], -3, '09:30', AppointmentStatus::Completed);
        $make($this->patients[3], -2, '12:00', AppointmentStatus::NoShow);
        $make($this->patients[4], -1, '17:00', AppointmentStatus::Completed);

        // Próximos días
        $make($this->patients[0], 1, '10:00', AppointmentStatus::Confirmed);
        $make($this->patients[1], 1, '16:30', AppointmentStatus::Scheduled);
        $make($this->patients[2], 2, '09:00', AppointmentStatus::Scheduled);
        $make($this->patients[3], 3, '18:00', AppointmentStatus::Scheduled);
        $make($this->patients[4], 7, '11:30', AppointmentStatus::Confirmed);
    }

    protected function seedTreatmentPlan(): void
    {
        $patient = $this->patients[0];
        $provider = Provider::first();
        $admin = User::where('email', 'admin@dentalfs.test')->value('id');

        $resina = Procedure::where('category', 'restauradora')->orWhere('name', 'like', '%Resina%')->first();
        $consulta = Procedure::where('category', 'diagnostico')->first();
        $limpieza = Procedure::where('category', 'preventiva')->first();

        $items = [];
        if ($consulta) {
            $items[] = ['procedure_id' => $consulta->id, 'tooth' => null, 'description' => $consulta->name, 'quantity' => 1, 'price' => $consulta->base_price];
        }
        if ($limpieza) {
            $items[] = ['procedure_id' => $limpieza->id, 'tooth' => null, 'description' => $limpieza->name, 'quantity' => 1, 'price' => $limpieza->base_price];
        }
        if ($resina) {
            $items[] = ['procedure_id' => $resina->id, 'tooth' => '16', 'description' => 'Resina clase I', 'quantity' => 2, 'price' => $resina->base_price];
        }

        if (empty($items)) {
            return;
        }

        $total = collect($items)->sum(fn ($i) => $i['price'] * $i['quantity']);

        $plan = TreatmentPlan::create([
            'patient_id' => $patient->id,
            'provider_id' => $provider?->id,
            'description' => 'Plan de tratamiento inicial',
            'status' => TreatmentPlanStatus::Accepted->value,
            'accepted_at' => Carbon::now(config('app.timezone')),
        ]);

        foreach ($items as $item) {
            $plan->items()->create($item);
        }

        $plan->update(['total' => $total]);

        Payment::create([
            'patient_id' => $patient->id,
            'treatment_plan_id' => $plan->id,
            'amount' => round($total * 0.50, 2),
            'method' => PaymentMethod::Transfer->value,
            'received_at' => Carbon::now(config('app.timezone'))->subDay(),
            'notes' => 'Anticipo 50% del plan de tratamiento.',
            'user_id' => $admin,
        ]);
    }
}