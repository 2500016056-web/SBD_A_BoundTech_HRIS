<?php

namespace Database\Seeders;

class PosisiSeeder extends TargetCountSeeder
{
    public function run(): void
    {
        $departemenIds = $this->referenceIds('departemen', 'id_departemen');

        $this->seedRows('posisi', 'id_posisi', fn (int $id): array => [
            'id_posisi' => $id,
            'nama_posisi' => "Posisi {$id}",
            'id_departemen' => fake()->randomElement($departemenIds),
        ]);
    }
}
