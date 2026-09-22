<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            // Horario laboral semanal (provisional). Se trabaja los sábados.
            'business_hours' => json_encode([
                'monday' => ['start' => '09:00', 'end' => '19:00'],
                'tuesday' => ['start' => '09:00', 'end' => '19:00'],
                'wednesday' => ['start' => '09:00', 'end' => '19:00'],
                'thursday' => ['start' => '09:00', 'end' => '19:00'],
                'friday' => ['start' => '09:00', 'end' => '19:00'],
                'saturday' => ['start' => '09:00', 'end' => '14:00'],
                'sunday' => null,
            ]),

            // Regla de recordatorios por defecto:
            // Citas antes de las 12:00 -> tarde anterior a las 17:00.
            // Citas desde las 12:00   -> mañana del mismo día a las 08:00.
            'reminder_rule' => json_encode([
                'cutoff_time' => '12:00',
                'previous_day_send_at' => '17:00',
                'same_day_send_at' => '08:00',
            ]),

            'reminder_template' => 'Hola {nombre}, le recordamos su cita en Dental FS el {fecha} a las {hora} con {dentista}. {reglamento}',

            'appointment_policy' => 'Por favor, si no puede asistir avísenos con al menos 24 horas de anticipación para reprogramar. Las cancelaciones con menos de 24 horas pueden sujetarse a la política del consultorio. ¡Gracias por su comprensión!',
        ];

        foreach ($settings as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
