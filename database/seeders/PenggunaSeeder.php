<?php

namespace Database\Seeders;

use App\Models\Pengguna;
use Illuminate\Database\Seeder;

class PenggunaSeeder extends Seeder
{
    /**
     * Seed the pengguna table.
     */
    public function run(): void
    {
        if (! Pengguna::query()->exists()) {
            Pengguna::factory()->count(10)->create();
        }
    }
}
