<?php

namespace Database\Seeders;

class OfferSeeder extends TargetCountSeeder
{
    public function run(): void
    {
        $lamaranIds = $this->referenceIds('lamaran', 'id_lamaran');
        $penggunaIds = $this->referenceIds('pengguna', 'id_pengguna');

        $this->seedRows('offer', 'id_offer', function (int $id) use ($lamaranIds, $penggunaIds): array {
            $tanggalPenyusun = fake()->dateTimeBetween('-180 days', '-30 days');
            $tanggalPengirim = (clone $tanggalPenyusun)->modify('+'.fake()->numberBetween(1, 7).' days');
            $tanggalRespons = (clone $tanggalPengirim)->modify('+'.fake()->numberBetween(1, 21).' days');

            return [
                'id_offer' => $id,
                'id_lamaran' => fake()->randomElement($lamaranIds),
                'rincian_offer' => fake()->sentence(),
                'id_recruiter' => fake()->randomElement($penggunaIds),
                'id_pengonfirmasi' => fake()->randomElement($penggunaIds),
                'id_penyetuju' => fake()->randomElement($penggunaIds),
                'hasil_verifikasi_anggaran' => fake()->randomElement(['disetujui', 'ditolak', 'menunggu']),
                'tanggal_penyusun' => $tanggalPenyusun->format('Y-m-d'),
                'tanggal_pengirim' => $tanggalPengirim->format('Y-m-d'),
                'tanggal_respons' => $tanggalRespons->format('Y-m-d'),
            ];
        });
    }
}
