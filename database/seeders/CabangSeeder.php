<?php

namespace Database\Seeders;

class CabangSeeder extends TargetCountSeeder
{
    public function run(): void
    {
        $this->seedRows('cabang', 'id_cabang', fn (int $id): array => [
            'id_cabang' => $id,
            'nama_cabang' => "Cabang {$id}",
            'lokasi' => fake()->city(),
        ]);
    }
}
