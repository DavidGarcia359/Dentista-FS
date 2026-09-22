<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ChairSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('chairs')->insert([
            ['name' => 'Sillón 1', 'is_active' => true, 'sort' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Sillón 2', 'is_active' => true, 'sort' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
}
