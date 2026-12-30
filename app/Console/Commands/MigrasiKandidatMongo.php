<?php

namespace App\Console\Commands;

use App\Support\DokumenKandidat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MongoDB\Collection;

class MigrasiKandidatMongo extends Command
{
    protected $signature = 'mongo:migrasi-kandidat';

    protected $description = 'Salin kandidat, lamaran, dan lowongan dari MySQL ke MongoDB sebagai satu dokumen per kandidat';

    private const COLLECTION = 'kandidat';

    private const UKURAN_BATCH = 1_000;

    public function handle(): int
    {
        $collection = DB::connection('mongodb')->getDatabase()->selectCollection(self::COLLECTION);
        $collection->drop();

        $this->info('Menyalin data dari MySQL...');
        $bar = $this->output->createProgressBar(DB::table('kandidat')->count());

        $batch = [];

        foreach (DokumenKandidat::semuaDariMysql() as $dokumen) {
            $batch[] = $dokumen;
            $bar->advance();

            if (count($batch) === self::UKURAN_BATCH) {
                $collection->insertMany($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $collection->insertMany($batch);
        }

        $bar->finish();
        $this->newLine(2);

        $collection->createIndex(['nik' => 1], ['unique' => true]);
        $collection->createIndex(['email' => 1], ['unique' => true]);
        $collection->createIndex(['lamaran.status' => 1]);
        $collection->createIndex(['lamaran.lowongan.id' => 1]);

        return $this->cocokkan($collection);
    }

    private function cocokkan(Collection $collection): int
    {
        $hitung = fn (array $pipeline): int => (int) ($collection->aggregate($pipeline)->toArray()[0]['n'] ?? 0);

        $hasil = [
            ['Kandidat (dokumen)', DB::table('kandidat')->count(), $collection->countDocuments()],
            ['Lamaran (di dalam dokumen)', DB::table('lamaran')->count(), $hitung([['$group' => ['_id' => null, 'n' => ['$sum' => '$jumlah_lamaran']]]])],
            ['Lamaran diterima', DB::table('lamaran')->where('status_lamaran', 'diterima')->count(), $collection->countDocuments(['diterima_di' => ['$ne' => null]])],
            ['Lowongan berbeda yang dilamar', DB::table('lamaran')->distinct()->count('id_lowongan'), $hitung([['$unwind' => '$lamaran'], ['$group' => ['_id' => '$lamaran.lowongan.id']], ['$count' => 'n']])],
        ];

        $this->table(['Data', 'MySQL', 'MongoDB'], $hasil);

        foreach ($hasil as [, $mysql, $mongo]) {
            if ($mysql !== $mongo) {
                $this->error('Jumlah MySQL dan MongoDB tidak sama.');

                return self::FAILURE;
            }
        }

        $this->info('Migrasi selesai: semua jumlah cocok.');

        return self::SUCCESS;
    }
}
