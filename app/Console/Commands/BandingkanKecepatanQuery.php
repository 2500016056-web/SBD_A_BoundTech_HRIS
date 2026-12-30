<?php

namespace App\Console\Commands;

use App\Support\DokumenKandidat;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use IteratorIterator;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;

class BandingkanKecepatanQuery extends Command
{
    protected $signature = 'mongo:bandingkan-kecepatan
        {--ulang=20 : Berapa kali tiap query dijalankan}
        {--id=55 : id_kandidat untuk skenario riwayat satu orang}
        {--cabang=Cabang Jakarta : Nama cabang untuk skenario penerimaan}';

    protected $description = 'Bandingkan kecepatan JOIN MySQL dengan dokumen kandidat di MongoDB untuk pertanyaan yang sama';

    public function handle(): int
    {
        $ulang = max(1, (int) $this->option('ulang'));
        $id = (int) $this->option('id');
        $cabang = (string) $this->option('cabang');
        $mongo = DB::connection('mongodb')->getDatabase()->selectCollection('kandidat');

        $skenario = [
            'Riwayat satu kandidat' => [
                fn (): int => count($this->riwayatMysql($id)),
                fn (): int => $this->riwayatMongo($mongo, $id),
            ],
            "Orang yang diterima di {$cabang}" => [
                fn (): int => count($this->diterimaMysql($cabang)),
                fn (): int => count($this->diterimaMongo($mongo, $cabang)),
            ],
            'Jumlah lamaran per cabang' => [
                fn (): int => (int) array_sum(array_column($this->perCabangMysql(), 'jumlah')),
                fn (): int => (int) array_sum(array_column($this->perCabangMongo($mongo), 'jumlah')),
            ],
            'Seluruh isi collection kandidat' => [
                fn (): string => $this->seluruhMysql(),
                fn (): string => $this->seluruhMongo($mongo),
            ],
        ];

        $this->info("Setiap query dijalankan {$ulang} kali setelah 1 kali pemanasan. Waktu = median.");
        $baris = [];
        $hasilBeda = false;

        foreach ($skenario as $nama => [$mysql, $mongodb]) {
            [$waktuMysql, $hasilMysql] = $this->ukur($mysql, $ulang);
            [$waktuMongo, $hasilMongo] = $this->ukur($mongodb, $ulang);
            $hasilBeda = $hasilBeda || $hasilMysql !== $hasilMongo;

            $baris[] = [
                $nama,
                $this->detik($waktuMysql),
                $this->detik($waktuMongo),
                $this->detik(abs($waktuMysql - $waktuMongo)),
                $waktuMysql > $waktuMongo
                    ? sprintf('MongoDB %sx lebih cepat', number_format($waktuMysql / max($waktuMongo, 1e-9), 2, ',', '.'))
                    : sprintf('MySQL %sx lebih cepat', number_format($waktuMongo / max($waktuMysql, 1e-9), 2, ',', '.')),
                $hasilMysql === $hasilMongo ? "sama ({$hasilMysql})" : "BEDA ({$hasilMysql} vs {$hasilMongo})",
            ];
        }

        $this->table(['Skenario', 'MySQL (JOIN)', 'MongoDB (dokumen)', 'Selisih', 'Lebih cepat', 'Hasil'], $baris);

        $this->info('Mencocokkan isi setiap dokumen MySQL dan MongoDB...');
        $dokumenBeda = $this->dokumenBerbeda($mongo);

        if ($dokumenBeda === null) {
            $this->info('Isi seluruh dokumen sama persis, field demi field.');
        } else {
            $this->error("Isi dokumen kandidat {$dokumenBeda} berbeda antara MySQL dan MongoDB.");
            $hasilBeda = true;
        }

        if ($hasilBeda) {
            $this->error('Ada skenario yang hasilnya berbeda, jadi perbandingan waktunya tidak adil.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return array{float, int|string} Median detik dan hasil terakhir.
     */
    private function ukur(Closure $query, int $ulang): array
    {
        $hasil = $query();
        $waktu = [];

        for ($i = 0; $i < $ulang; $i++) {
            $mulai = hrtime(true);
            $hasil = $query();
            $waktu[] = (hrtime(true) - $mulai) / 1e9;
        }

        sort($waktu);

        return [$waktu[intdiv(count($waktu), 2)], $hasil];
    }

    private function detik(float $detik): string
    {
        return number_format($detik, 6, ',', '.').' detik';
    }

    /**
     * @return list<object>
     */
    private function riwayatMysql(int $id): array
    {
        return DB::select('
            SELECT k.nama, l.tanggal_lamaran, l.status_lamaran, p.nama_posisi, c.nama_cabang
            FROM kandidat k
            JOIN lamaran l ON l.id_kandidat = k.id_kandidat
            JOIN lowongan w ON w.id_lowongan = l.id_lowongan
            JOIN posisi p ON p.id_posisi = w.id_posisi
            JOIN cabang c ON c.id_cabang = w.id_cabang
            WHERE k.id_kandidat = ?
            ORDER BY l.tanggal_lamaran', [$id]);
    }

    private function riwayatMongo(Collection $mongo, int $id): int
    {
        $dokumen = $mongo->findOne(['_id' => $id], ['projection' => ['lamaran' => 1]]);

        return $dokumen === null ? 0 : count($dokumen['lamaran']);
    }

    /**
     * @return list<object>
     */
    private function diterimaMysql(string $cabang): array
    {
        return DB::select("
            SELECT k.nama, p.nama_posisi
            FROM lamaran l
            JOIN kandidat k ON k.id_kandidat = l.id_kandidat
            JOIN lowongan w ON w.id_lowongan = l.id_lowongan
            JOIN posisi p ON p.id_posisi = w.id_posisi
            JOIN cabang c ON c.id_cabang = w.id_cabang
            WHERE l.status_lamaran = 'diterima' AND c.nama_cabang = ?", [$cabang]);
    }

    /**
     * @return list<mixed>
     */
    private function diterimaMongo(Collection $mongo, string $cabang): array
    {
        return $mongo->find(
            ['diterima_di.cabang' => $cabang],
            ['projection' => ['nama' => 1, 'diterima_di.posisi' => 1]],
        )->toArray();
    }

    /**
     * @return list<array{cabang: string, jumlah: int}>
     */
    private function perCabangMysql(): array
    {
        return array_map(fn (object $baris): array => (array) $baris, DB::select('
            SELECT c.nama_cabang AS cabang, COUNT(*) AS jumlah
            FROM lamaran l
            JOIN lowongan w ON w.id_lowongan = l.id_lowongan
            JOIN cabang c ON c.id_cabang = w.id_cabang
            GROUP BY c.nama_cabang'));
    }

    /**
     * JOIN 6 tabel lalu susun menjadi dokumen yang sama dengan isi collection.
     */
    private function seluruhMysql(): string
    {
        $dokumen = 0;
        $lamaran = 0;

        foreach (DokumenKandidat::semuaDariMysql() as $kandidat) {
            $dokumen++;
            $lamaran += $kandidat['jumlah_lamaran'];
        }

        return "{$dokumen} dokumen, {$lamaran} lamaran";
    }

    /**
     * Ambil seluruh dokumen lengkap dari collection kandidat.
     */
    private function seluruhMongo(Collection $mongo): string
    {
        $dokumen = 0;
        $lamaran = 0;

        foreach ($this->seluruhDokumenMongo($mongo) as $kandidat) {
            $dokumen++;
            $lamaran += $kandidat['jumlah_lamaran'];
        }

        return "{$dokumen} dokumen, {$lamaran} lamaran";
    }

    private function seluruhDokumenMongo(Collection $mongo): IteratorIterator
    {
        return new IteratorIterator($mongo->find([], [
            'sort' => ['_id' => 1],
            'typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
        ]));
    }

    /**
     * Bandingkan dokumen hasil MySQL dan MongoDB satu per satu.
     *
     * @return int|string|null id kandidat pertama yang berbeda, atau null kalau semuanya sama.
     */
    private function dokumenBerbeda(Collection $mongo): int|string|null
    {
        $dokumenMongo = $this->seluruhDokumenMongo($mongo);
        $dokumenMongo->rewind();

        foreach (DokumenKandidat::semuaDariMysql() as $dokumenMysql) {
            if (! $dokumenMongo->valid() || $this->normalkan($dokumenMysql) !== $this->normalkan($dokumenMongo->current())) {
                return $dokumenMysql['_id'];
            }

            $dokumenMongo->next();
        }

        return $dokumenMongo->valid() ? 'tambahan di MongoDB' : null;
    }

    private function normalkan(mixed $nilai): mixed
    {
        if ($nilai instanceof UTCDateTime) {
            return (string) $nilai;
        }

        if (is_array($nilai)) {
            return array_map(fn (mixed $isi): mixed => $this->normalkan($isi), $nilai);
        }

        return $nilai;
    }

    /**
     * @return list<array{cabang: string, jumlah: int}>
     */
    private function perCabangMongo(Collection $mongo): array
    {
        $hasil = $mongo->aggregate([
            ['$unwind' => '$lamaran'],
            ['$group' => ['_id' => '$lamaran.lowongan.cabang', 'jumlah' => ['$sum' => 1]]],
        ], ['typeMap' => ['root' => 'array']])->toArray();

        return array_map(fn (array $baris): array => ['cabang' => $baris['_id'], 'jumlah' => $baris['jumlah']], $hasil);
    }
}
