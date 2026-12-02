<?php

namespace Database\Seeders;

class PenilaianInterviewSeeder extends TargetCountSeeder
{
    public function run(): void
    {
        $jadwalIds = $this->referenceIds('jadwal_interview', 'id_jadwal_interview');
        $penggunaIds = $this->referenceIds('pengguna', 'id_pengguna');

        $this->seedRows('penilaian_interview', 'id_penilaian_interview', function (int $id) use ($jadwalIds, $penggunaIds): array {
            return [
                'id_penilaian_interview' => $id,
                'id_jadwal_interview' => fake()->randomElement($jadwalIds),
                'id_penilai' => fake()->randomElement($penggunaIds),
                'skor' => fake()->numberBetween(1, 100),
                'rekomendasi' => fake()->randomElement(['direkomendasikan', 'dipertimbangkan', 'tidak_direkomendasikan']),
                'catatan' => fake()->sentence(),
            ];
        });
    }
}
