<?php

namespace Database\Seeders;

use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TargetCountSeeder extends Seeder
{
    protected const TARGET_COUNT = 100_000;

    protected const BATCH_SIZE = 1_000;

    /**
     * @param  Closure(int): array<string, mixed>  $makeRow
     */
    protected function seedRows(string $table, string $primaryKey, Closure $makeRow): void
    {
        $remaining = self::TARGET_COUNT - DB::table($table)->count();

        if ($remaining <= 0) {
            return;
        }

        $nextId = (int) DB::table($table)->max($primaryKey) + 1;
        $lastId = $nextId + $remaining - 1;

        if ($lastId > 2_147_483_647) {
            throw new RuntimeException("No available {$table} IDs remain in the signed integer range.");
        }

        while ($remaining > 0) {
            $batchCount = min(self::BATCH_SIZE, $remaining);
            $rows = [];

            for ($offset = 0; $offset < $batchCount; $offset++) {
                $rows[] = $makeRow($nextId++);
            }

            DB::table($table)->insert($rows);
            $remaining -= $batchCount;
        }
    }

    /**
     * @return array<int, int>
     */
    protected function referenceIds(string $table, string $primaryKey): array
    {
        $ids = DB::table($table)->pluck($primaryKey)->all();

        if ($ids === []) {
            throw new RuntimeException("Cannot seed records before {$table} has been seeded.");
        }

        return $ids;
    }
}
