<?php

namespace Database\Seeders;

class TahapSeleksiSeeder extends TargetCountSeeder
{
    public function run(): void
    {
        $lamaranIds = $this->referenceIds('lamaran', 'id_lamaran');
        $penggunaIds = $this->referenceIds('pengguna', 'id_pengguna');

        $this->seedRows('tahap_seleksi', 'id_tahap', function (int $id) use ($lamaranIds, $penggunaIds): array {
            return [
                'id_tahap' => $id,
                'id_lamaran' => fake()->randomElement($lamaranIds),
                'tahap_lama' => fake()->numberBetween(1, 5),
                'tahap_baru' => fake()->numberBetween(1, 5),
                'id_pelaku' => fake()->randomElement($penggunaIds),
                'waktu' => fake()->dateTimeBetween('-180 days', 'now')->format('Y-m-d H:i:s'),
                'alasan_perubahan' => fake()->sentence(),
            ];
        });
    }
}
