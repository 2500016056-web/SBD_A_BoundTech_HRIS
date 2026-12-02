<?php

namespace Database\Seeders;

class DepartemenSeeder extends TargetCountSeeder
{
    public function run(): void
    {
        $this->seedRows('departemen', 'id_departemen', fn (int $id): array => [
            'id_departemen' => $id,
            'nama_departemen' => "Departemen {$id}",
        ]);
    }
}
