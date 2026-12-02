<?php

namespace Database\Seeders;

class JadwalInterviewSeeder extends TargetCountSeeder
{
    public function run(): void
    {
        $lamaranIds = $this->referenceIds('lamaran', 'id_lamaran');
        $penggunaIds = $this->referenceIds('pengguna', 'id_pengguna');

        $this->seedRows('jadwal_interview', 'id_jadwal_interview', function (int $id) use ($lamaranIds, $penggunaIds): array {
            return [
                'id_jadwal_interview' => $id,
                'id_lamaran' => fake()->randomElement($lamaranIds),
                'id_pewawancara' => fake()->randomElement($penggunaIds),
                'waktu' => fake()->dateTimeBetween('-90 days', '+30 days')->format('Y-m-d'),
                'lokasi_tautan' => fake()->randomElement([
                    'Kantor pusat',
                    'https://meet.example.com/interview',
                ]),
                'status_jadwal' => fake()->randomElement(['terjadwal', 'selesai', 'dibatalkan']),
            ];
        });
    }
}
