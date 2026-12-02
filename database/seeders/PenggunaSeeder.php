<?php

namespace Database\Seeders;

use App\Models\Pengguna;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PenggunaSeeder extends Seeder
{
    private const TARGET_COUNT = 100_000;

    private const BATCH_SIZE = 1_000;

    /**
     * Seed the pengguna table.
     */
    public function run(): void
    {
        $remaining = self::TARGET_COUNT - Pengguna::query()->count();

        if ($remaining <= 0) {
            return;
        }

        $existingIds = array_fill_keys(DB::table('pengguna')->pluck('id_pengguna')->all(), true);
        $nextId = 1;

        while ($remaining > 0) {
            $batchCount = min(self::BATCH_SIZE, $remaining);

            $rows = Pengguna::factory()
                ->count($batchCount)
                ->state(function (array $attributes) use (&$existingIds, &$nextId): array {
                    while (isset($existingIds[$nextId])) {
                        $nextId++;
                    }

                    if ($nextId > 2_147_483_647) {
                        throw new RuntimeException('No available pengguna IDs remain in the signed integer range.');
                    }

                    $id = $nextId++;
                    $existingIds[$id] = true;

                    return ['id_pengguna' => $id];
                })
                ->make()
                ->map(fn (Pengguna $pengguna): array => $pengguna->getAttributes())
                ->all();

            DB::table('pengguna')->insert($rows);
            $remaining -= $batchCount;
        }
    }
}
