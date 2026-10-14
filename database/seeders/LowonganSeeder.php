<?php

namespace Database\Seeders;

use App\Models\Lowongan;
use Illuminate\Database\Seeder;

class LowonganSeeder extends Seeder
{
    /**
     * Seed the lowongan table.
     */
    public function run(): void
    {
        if (! Lowongan::query()->exists()) {
            Lowongan::factory()->count(1000)->create();
        }
    }
}
