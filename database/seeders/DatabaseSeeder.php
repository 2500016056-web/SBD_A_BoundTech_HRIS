<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            CabangSeeder::class,
            DepartemenSeeder::class,
            PosisiSeeder::class,
            KandidatSeeder::class,
            PenggunaSeeder::class,
            LowonganSeeder::class,
            LamaranSeeder::class,
            TahapSeleksiSeeder::class,
            JadwalInterviewSeeder::class,
            PenilaianInterviewSeeder::class,
            OfferSeeder::class,
            LogAuditSeeder::class,
        ]);
    }
}
