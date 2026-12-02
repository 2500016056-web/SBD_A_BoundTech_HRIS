<?php

namespace Database\Seeders;

use App\Models\Kandidat;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class KandidatSeeder extends Seeder
{
    private const TARGET_COUNT = 100_000;

    private const BATCH_SIZE = 1_000;

    /**
     * Seed the kandidat table.
     */
    public function run(): void
    {
        $remaining = self::TARGET_COUNT - Kandidat::query()->count();

        if ($remaining <= 0) {
            return;
        }

        $existingIds = array_fill_keys(DB::table('kandidat')->pluck('id_kandidat')->all(), true);
        $nextId = 1;

        while ($remaining > 0) {
            $batchCount = min(self::BATCH_SIZE, $remaining);

            $rows = Kandidat::factory()
                ->count($batchCount)
                ->state(function (array $attributes) use (&$existingIds, &$nextId): array {
                    while (isset($existingIds[$nextId])) {
                        $nextId++;
                    }

                    if ($nextId > 2_147_483_647) {
                        throw new RuntimeException('No available kandidat IDs remain in the signed integer range.');
                    }

                    $id = $nextId++;
                    $existingIds[$id] = true;

                    return ['id_kandidat' => $id];
                })
                ->make()
                ->map(fn (Kandidat $kandidat): array => $kandidat->getAttributes())
                ->all();

            DB::table('kandidat')->insert($rows);
            $remaining -= $batchCount;
        }
    }
}
