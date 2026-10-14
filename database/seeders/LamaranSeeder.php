<?php

namespace Database\Seeders;

use App\Models\Lamaran;
use Illuminate\Database\Seeder;

class LamaranSeeder extends Seeder
{
    /**
     * Seed the lamaran table.
     */
    public function run(): void
    {
        if (! Lamaran::query()->exists()) {
            Lamaran::factory()->count(10)->create();
        }
    }
}
