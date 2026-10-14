<?php

namespace Database\Seeders;

use App\Models\Kandidat;
use Illuminate\Database\Seeder;

class KandidatSeeder extends Seeder
{
    /**
     * Seed the kandidat table.
     */
    public function run(): void
    {
        if (! Kandidat::query()->exists()) {
            Kandidat::factory()->count(10)->create();
        }
    }
}
