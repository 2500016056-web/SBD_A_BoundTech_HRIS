<?php

namespace Database\Seeders;

class LamaranSeeder extends TargetCountSeeder
{
    public function run(): void
    {
        $kandidatIds = $this->referenceIds('kandidat', 'id_kandidat');
        $lowonganIds = $this->referenceIds('lowongan', 'id_lowongan');
        $penggunaIds = $this->referenceIds('pengguna', 'id_pengguna');

        $this->seedRows('lamaran', 'id_lamaran', function (int $id) use ($kandidatIds, $lowonganIds, $penggunaIds): array {
            $status = fake()->randomElement(['baru', 'dalam_proses', 'diterima', 'ditolak']);

            return [
                'id_lamaran' => $id,
                'id_kandidat' => fake()->randomElement($kandidatIds),
                'id_lowongan' => fake()->randomElement($lowonganIds),
                'id_recruiter' => fake()->randomElement($penggunaIds),
                'sumber_lamaran' => fake()->randomElement(['website', 'referensi', 'job_portal']),
                'id_tahap_saat_ini' => null,
                'status_lamaran' => $status,
                'alasan_penolakan' => $status === 'ditolak' ? fake()->sentence() : null,
                'tanggal_lamaran' => fake()->dateTimeBetween('-180 days', 'now')->format('Y-m-d'),
                'tanggal_ditolak' => $status === 'ditolak' ? now()->toDateString() : null,
            ];
        });
    }
}
