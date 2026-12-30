<?php

namespace App\Console\Commands;

use App\Support\SimulasiRekrutmen;
use Generator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RapikanDataRekrutmen extends Command
{
    protected $signature = 'hris:rapikan-rekrutmen {--force : Jalankan tanpa konfirmasi}';

    protected $description = 'Tulis ulang kandidat, lowongan, dan lamaran di MySQL supaya jumlah dan isinya realistis';

    private const JUMLAH_LOWONGAN = 2_000;

    private const JUMLAH_KANDIDAT = 40_000;

    private const JUMLAH_LAMARAN = 100_000;

    private const UKURAN_BATCH = 2_000;

    /** Dipakai halaman flash sale, jadi harus selalu berstatus dibuka. */
    private const ID_LOWONGAN_FLASH_SALE = 2;

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Isi kandidat, lowongan, dan lamaran akan ditulis ulang dan kelebihannya dihapus. Lanjutkan?')) {
            return self::FAILURE;
        }

        mt_srand(2026);

        $idLamaran = DB::table('lamaran')->orderBy('id_lamaran')->pluck('id_lamaran')->all();
        $orang = $this->ambilOrang();

        if (count($idLamaran) !== self::JUMLAH_LAMARAN || count($orang) !== self::JUMLAH_KANDIDAT) {
            $this->error(sprintf('Butuh %d lamaran dan %d nama unik, yang ada %d dan %d.', self::JUMLAH_LAMARAN, self::JUMLAH_KANDIDAT, count($idLamaran), count($orang)));

            return self::FAILURE;
        }

        $simulasi = new SimulasiRekrutmen(now()->toDateString());
        $data = $this->sediakanLowonganFlashSale($simulasi->buat($orang, self::JUMLAH_LOWONGAN, self::JUMLAH_LAMARAN));

        foreach ($data['lamaran'] as $i => $baris) {
            $data['lamaran'][$i]['id_lamaran'] = $idLamaran[$i];
        }

        $pelanggaran = DB::transaction(function () use ($data, $simulasi): array {
            $this->simpan($data);

            $pelanggaran = $simulasi->periksa($this->baca('lowongan'), $this->baca('kandidat'), $this->baca('lamaran'));
            $jumlah = array_map(fn (string $tabel): int => DB::table($tabel)->count(), ['lowongan', 'kandidat', 'lamaran']);

            if (array_sum($pelanggaran) > 0 || $jumlah !== [self::JUMLAH_LOWONGAN, self::JUMLAH_KANDIDAT, self::JUMLAH_LAMARAN]) {
                throw new RuntimeException('Hasil tidak sesuai, semua perubahan dibatalkan: '.json_encode([$jumlah, array_filter($pelanggaran)]));
            }

            return $pelanggaran;
        });

        $this->table(['Aturan', 'Pelanggaran'], array_map(null, array_keys($pelanggaran), $pelanggaran));
        $this->info('Data rekrutmen sudah rapi.');

        return self::SUCCESS;
    }

    /**
     * Ambil satu baris untuk tiap nama, tanpa gelar akademik.
     *
     * @return array<string, array{id_kandidat: int, nama: string}>
     */
    private function ambilOrang(): array
    {
        $orang = [];

        foreach (DB::table('kandidat')->orderBy('id_kandidat')->select('id_kandidat', 'nama')->cursor() as $baris) {
            $nama = trim(preg_replace('/(\s+[SM]\.[A-Z][A-Za-z.]*)+$/', '', $baris->nama));

            if (preg_match('/^\p{L}[\p{L}.\'-]*( [\p{L}.\'-]+)+$/u', $nama) !== 1) {
                continue;
            }

            $orang[mb_strtolower($nama)] ??= ['id_kandidat' => $baris->id_kandidat, 'nama' => $nama];

            if (count($orang) === self::JUMLAH_KANDIDAT) {
                break;
            }
        }

        return $orang;
    }

    /**
     * Tukar nomor lowongan flash sale dengan lowongan yang masih dibuka dan kursinya paling banyak.
     *
     * @param  array<string, list<array<string, mixed>>>  $data
     * @return array<string, list<array<string, mixed>>>
     */
    private function sediakanLowonganFlashSale(array $data): array
    {
        $dibuka = array_filter($data['lowongan'], fn (array $baris): bool => $baris['status_lowongan'] === 'dibuka');
        usort($dibuka, fn (array $a, array $b): int => $b['jumlah_posisi'] <=> $a['jumlah_posisi']);
        $idDibuka = $dibuka[0]['id_lowongan'];
        $tukar = [$idDibuka => self::ID_LOWONGAN_FLASH_SALE, self::ID_LOWONGAN_FLASH_SALE => $idDibuka];

        foreach (['lowongan', 'lamaran'] as $tabel) {
            foreach ($data[$tabel] as $i => $baris) {
                $data[$tabel][$i]['id_lowongan'] = $tukar[$baris['id_lowongan']] ?? $baris['id_lowongan'];
            }
        }

        return $data;
    }

    /**
     * Lamaran dipindahkan lebih dulu supaya kandidat dan lowongan lama bisa dihapus tanpa melanggar foreign key.
     *
     * @param  array<string, list<array<string, mixed>>>  $data
     */
    private function simpan(array $data): void
    {
        $this->timpa('lowongan', $this->lengkapiReferensi($data['lowongan']));
        $this->timpa('lamaran', $data['lamaran']);

        $this->hapusSelain('kandidat', array_column($data['kandidat'], 'id_kandidat'));
        $this->hapusSelain('lowongan', array_column($data['lowongan'], 'id_lowongan'));

        DB::table('kandidat')->update([
            'nik' => DB::raw("CONCAT('sementara-', id_kandidat)"),
            'email' => DB::raw("CONCAT('sementara-', id_kandidat)"),
        ]);
        $this->timpa('kandidat', $data['kandidat']);
    }

    /**
     * @param  list<array<string, mixed>>  $lowongan
     * @return list<array<string, mixed>>
     */
    private function lengkapiReferensi(array $lowongan): array
    {
        $cache = [];
        $id = function (string $tabel, array $kolom) use (&$cache): int {
            return $cache[$tabel.json_encode($kolom)] ??= $this->cariAtauBuat($tabel, $kolom);
        };

        return array_map(function (array $baris) use ($id): array {
            $departemen = $id('departemen', ['nama_departemen' => $baris['nama_departemen']]);

            return [
                'id_lowongan' => $baris['id_lowongan'],
                'id_posisi' => $id('posisi', ['nama_posisi' => $baris['nama_posisi'], 'id_departemen' => $departemen]),
                'id_departemen' => $departemen,
                'id_cabang' => $id('cabang', ['nama_cabang' => 'Cabang '.$baris['kota'], 'lokasi' => $baris['kota']]),
                'jumlah_posisi' => $baris['jumlah_posisi'],
                'status_lowongan' => $baris['status_lowongan'],
                'tanggal_buka' => $baris['tanggal_buka'],
                'tanggal_tutup' => $baris['tanggal_tutup'],
                'version' => 1,
            ];
        }, $lowongan);
    }

    /**
     * @param  array<string, int|string>  $kolom
     */
    private function cariAtauBuat(string $tabel, array $kolom): int
    {
        $id = DB::table($tabel)->where($kolom)->value("id_{$tabel}");

        if ($id === null) {
            $id = (int) DB::table($tabel)->max("id_{$tabel}") + 1;
            DB::table($tabel)->insert(["id_{$tabel}" => $id] + $kolom);
        }

        return $id;
    }

    /**
     * @param  list<array<string, mixed>>  $baris
     */
    private function timpa(string $tabel, array $baris): void
    {
        foreach (array_chunk($baris, self::UKURAN_BATCH) as $batch) {
            DB::table($tabel)->upsert($batch, ["id_{$tabel}"]);
        }
    }

    /**
     * @param  list<int>  $dipertahankan
     */
    private function hapusSelain(string $tabel, array $dipertahankan): void
    {
        $dihapus = array_diff(DB::table($tabel)->pluck("id_{$tabel}")->all(), $dipertahankan);

        foreach (array_chunk($dihapus, self::UKURAN_BATCH) as $batch) {
            DB::table($tabel)->whereIn("id_{$tabel}", $batch)->delete();
        }
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    private function baca(string $tabel): Generator
    {
        foreach (DB::table($tabel)->cursor() as $baris) {
            yield (array) $baris;
        }
    }
}
