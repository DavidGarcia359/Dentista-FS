<?php

namespace Database\Seeders;

use App\Enums\ProviderType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProviderSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@dentalfs.test')->first();
        $dentist = User::where('email', 'dentista@dentalfs.test')->first();

        DB::table('providers')->insert([
            [
                'name' => 'Dr. Juan Pérez Martínez',
                'type' => ProviderType::Internal->value,
                'specialty' => 'Odontología general',
                'user_id' => $admin?->id,
                'phone' => null,
                'email' => 'admin@dentalfs.test',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Dra. María López García',
                'type' => ProviderType::Internal->value,
                'specialty' => 'Odontología general',
                'user_id' => $dentist?->id,
                'phone' => null,
                'email' => 'dentista@dentalfs.test',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Dr. Carlos Ruiz Soto',
                'type' => ProviderType::Guest->value,
                'specialty' => 'Endodoncia',
                'user_id' => null,
                'phone' => null,
                'email' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
