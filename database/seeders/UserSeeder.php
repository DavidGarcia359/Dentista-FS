<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['name' => 'Dr. Juan Pérez Martínez', 'email' => 'admin@dentalfs.test', 'role' => Role::Admin],
            ['name' => 'Dra. María López García', 'email' => 'dentista@dentalfs.test', 'role' => Role::Dentist],
            ['name' => 'Ana García Hernández', 'email' => 'asistente@dentalfs.test', 'role' => Role::Assistant],
        ];

        foreach ($users as $user) {
            User::firstOrCreate(
                ['email' => $user['email']],
                [
                    'name' => $user['name'],
                    'password' => 'password',
                    'role' => $user['role']->value,
                    'email_verified_at' => now(),
                ]
            );
        }

        DB::table('users')->update(['updated_at' => now()]);
    }
}
