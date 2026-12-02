<?php

namespace Database\Seeders;

use App\Models\Lowongan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LowonganSeeder extends Seeder
{
    private const TARGET_COUNT = 100_000;

    private const BATCH_SIZE = 1_000;

    /**
     * Seed the lowongan table.
     */
    public function run(): void
    {
        $referenceIds = $this->ensureReferenceData();
        $this->fillMissingReferences($referenceIds);

        $remaining = self::TARGET_COUNT - Lowongan::query()->count();

        if ($remaining <= 0) {
            return;
        }

        $existingIds = array_fill_keys(DB::table('lowongan')->pluck('id_lowongan')->all(), true);
        $nextId = 1;

        while ($remaining > 0) {
            $batchCount = min(self::BATCH_SIZE, $remaining);

            $rows = Lowongan::factory()
                ->count($batchCount)
                ->state(function (array $attributes) use (&$existingIds, &$nextId): array {
                    while (isset($existingIds[$nextId])) {
                        $nextId++;
                    }

                    if ($nextId > 2_147_483_647) {
                        throw new RuntimeException('No available lowongan IDs remain in the signed integer range.');
                    }

                    $id = $nextId++;
                    $existingIds[$id] = true;

                    return ['id_lowongan' => $id];
                })
                ->make()
                ->map(fn (Lowongan $lowongan): array => $lowongan->getAttributes())
                ->all();

            DB::table('lowongan')->insert($rows);
            $remaining -= $batchCount;
        }
    }

    /**
     * Ensure lowongan has valid references even on an otherwise empty database.
     *
     * @return array{posisi: array<int, int>, departemen: array<int, int>, cabang: array<int, int>}
     */
    private function ensureReferenceData(): array
    {
        $departemenIds = DB::table('departemen')->pluck('id_departemen')->all();

        if ($departemenIds === []) {
            $departemenId = (int) DB::table('departemen')->max('id_departemen') + 1;
            DB::table('departemen')->insert([
                'id_departemen' => $departemenId,
                'nama_departemen' => 'Umum',
            ]);
            $departemenIds[] = $departemenId;
        }

        $posisiIds = DB::table('posisi')->pluck('id_posisi')->all();

        if ($posisiIds === []) {
            $posisiId = (int) DB::table('posisi')->max('id_posisi') + 1;
            DB::table('posisi')->insert([
                'id_posisi' => $posisiId,
                'nama_posisi' => 'Staf Umum',
                'id_departemen' => $departemenIds[0],
            ]);
            $posisiIds[] = $posisiId;
        }

        $cabangIds = DB::table('cabang')->pluck('id_cabang')->all();

        if ($cabangIds === []) {
            $cabangId = (int) DB::table('cabang')->max('id_cabang') + 1;
            DB::table('cabang')->insert([
                'id_cabang' => $cabangId,
                'nama_cabang' => 'Kantor Pusat',
                'lokasi' => 'Jakarta',
            ]);
            $cabangIds[] = $cabangId;
        }

        return [
            'posisi' => $posisiIds,
            'departemen' => $departemenIds,
            'cabang' => $cabangIds,
        ];
    }

    /**
     * Replace missing optional foreign keys on lowongan rows created by earlier runs.
     *
     * @param  array{posisi: array<int, int>, departemen: array<int, int>, cabang: array<int, int>}  $referenceIds
     */
    private function fillMissingReferences(array $referenceIds): void
    {
        DB::table('lowongan')->whereNull('id_posisi')->update([
            'id_posisi' => fake()->randomElement($referenceIds['posisi']),
        ]);
        DB::table('lowongan')->whereNull('id_departemen')->update([
            'id_departemen' => fake()->randomElement($referenceIds['departemen']),
        ]);
        DB::table('lowongan')->whereNull('id_cabang')->update([
            'id_cabang' => fake()->randomElement($referenceIds['cabang']),
        ]);
    }
}
