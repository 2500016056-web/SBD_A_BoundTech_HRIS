<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\UTCDateTime;

class TampilkanDokumenKandidat extends Command
{
    protected $signature = 'mongo:tampilkan-kandidat
        {id=55 : id_kandidat yang ditampilkan}';

    protected $description = 'Tampilkan riwayat satu kandidat: hasil JOIN MySQL dan dokumen jadinya di MongoDB';

    public function handle(): int
    {
        $id = (int) $this->argument('id');

        $baris = DB::select('
            SELECT k.id_kandidat, k.nama, l.id_lamaran, l.tanggal_lamaran, l.status_lamaran,
                   p.nama_posisi, d.nama_departemen, c.nama_cabang
            FROM kandidat k
            JOIN lamaran l ON l.id_kandidat = k.id_kandidat
            JOIN lowongan w ON w.id_lowongan = l.id_lowongan
            JOIN posisi p ON p.id_posisi = w.id_posisi
            JOIN departemen d ON d.id_departemen = w.id_departemen
            JOIN cabang c ON c.id_cabang = w.id_cabang
            WHERE k.id_kandidat = ?
            ORDER BY l.tanggal_lamaran, l.id_lamaran', [$id]);

        $dokumen = DB::connection('mongodb')->getDatabase()->selectCollection('kandidat')
            ->findOne(['_id' => $id], ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']]);

        if ($dokumen === null) {
            $this->error("Kandidat {$id} tidak ada di MongoDB. Jalankan php artisan mongo:migrasi-kandidat dulu.");

            return self::FAILURE;
        }

        $this->info('MySQL: JOIN 6 tabel (kandidat, lamaran, lowongan, posisi, departemen, cabang)');
        $this->table(
            ['id_kandidat', 'nama', 'id_lamaran', 'tanggal', 'status', 'posisi', 'departemen', 'cabang'],
            array_map(fn (object $item): array => (array) $item, $baris),
        );
        $this->line(sprintf('%d baris, data kandidat diulang di setiap baris.', count($baris)));
        $this->newLine();

        $this->info('MongoDB: 1 dokumen di collection kandidat, tanpa JOIN');
        $this->line(json_encode($this->rapikan($dokumen), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->line(sprintf('1 dokumen berisi %d lamaran.', count($dokumen['lamaran'])));

        return self::SUCCESS;
    }

    /**
     * Ubah tanggal BSON menjadi teks Y-m-d supaya mudah dibaca.
     */
    private function rapikan(mixed $nilai): mixed
    {
        if ($nilai instanceof UTCDateTime) {
            return $nilai->toDateTime()->format('Y-m-d');
        }

        if (is_array($nilai)) {
            return array_map(fn (mixed $isi): mixed => $this->rapikan($isi), $nilai);
        }

        return $nilai;
    }
}
