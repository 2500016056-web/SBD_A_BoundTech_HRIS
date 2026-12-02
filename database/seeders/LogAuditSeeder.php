<?php

namespace Database\Seeders;

class LogAuditSeeder extends TargetCountSeeder
{
    public function run(): void
    {
        $penggunaIds = $this->referenceIds('pengguna', 'id_pengguna');

        $this->seedRows('log_audit', 'id_log_audit', function (int $id) use ($penggunaIds): array {
            return [
                'id_log_audit' => $id,
                'objek' => fake()->randomElement(['lamaran', 'lowongan', 'offer', 'jadwal_interview']),
                'id_pelaku' => fake()->randomElement($penggunaIds),
                'status_lama' => fake()->randomElement(['baru', 'dalam_proses', 'ditolak']),
                'status_baru' => fake()->randomElement(['dalam_proses', 'diterima', 'ditolak']),
                'alasan' => fake()->sentence(),
                'jenis_perubahan' => fake()->randomElement(['buat', 'ubah', 'hapus']),
            ];
        });
    }
}
