<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProcedureSeeder extends Seeder
{
    /**
     * Catálogo PROVISIONAL de procedimientos.
     * Los precios y duraciones reales los entregará el dueño (ver DECISIONES_PENDIENTES).
     */
    public function run(): void
    {
        $procedures = [
            // Diagnóstico
            ['Consulta', 'diagnostico', 30, 400.00, false, 50],
            ['Radiografía periapical', 'diagnostico', 20, 150.00, false, 50],
            ['Ortopantomografía', 'diagnostico', 15, 350.00, false, 50],

            // Preventiva
            ['Limpieza (profilaxis)', 'preventiva', 30, 500.00, false, 50],
            ['Aplicación de flúor', 'preventiva', 20, 150.00, false, 50],

            // Estética
            ['Limpieza + blanqueamiento', 'estetica', 60, 2300.00, true, 50],
            ['Blanqueamiento dental', 'estetica', 60, 2000.00, true, 50],

            // Restauradora
            ['Resina dental', 'restauradora', 60, 650.00, false, 50],

            // Cirugía
            ['Extracción simple', 'cirugia', 60, 800.00, false, 50],
            ['Extracción compleja', 'cirugia', 90, 1500.00, false, 50],

            // Endodoncia (a cargo del especialista invitado)
            ['Endodoncia (conductos)', 'endodoncia', 90, 4000.00, true, 50],

            // Ortodoncia
            ['Ortodoncia (control mensual)', 'ortodoncia', 30, 1200.00, true, 50],

            // Prostodoncia
            ['Placa de descarga', 'prostodoncia', 30, 3000.00, true, 50],
            ['Puente dental', 'prostodoncia', 60, 9000.00, true, 50],
        ];

        foreach ($procedures as [$name, $category, $duration, $price, $deposit, $percent]) {
            DB::table('procedures')->insert([
                'name' => $name,
                'category' => $category,
                'default_duration_minutes' => $duration,
                'base_price' => $price,
                'requires_deposit' => $deposit,
                'deposit_percent' => $percent,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
