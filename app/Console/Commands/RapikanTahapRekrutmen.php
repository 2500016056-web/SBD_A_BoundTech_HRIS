<?php

namespace App\Console\Commands;

use App\Support\SimulasiTahapRekrutmen;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RapikanTahapRekrutmen extends Command
{
    protected $signature = 'hris:rapikan-tahap {--force : Jalankan tanpa konfirmasi}';

    protected $description = 'Isi ulang tabel selain kandidat, lowongan, dan lamaran supaya cocok dengan lamarannya';

    private const UKURAN_BATCH = 2_000;

    private const CADANGAN_NAMA = 500;

    /** Urutan hapus: tabel yang merujuk didahulukan. */
    private const TABEL_DIISI_ULANG = [
        'penilaian_interview', 'jadwal_interview', 'offer', 'tahap_seleksi', 'log_audit',
        'pengguna', 'posisi', 'departemen', 'cabang',
    ];

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Semua isi '.implode(', ', self::TABEL_DIISI_ULANG).' akan dihapus dan diisi ulang. Lanjutkan?')) {
            return self::FAILURE;
        }

        mt_srand(2026);

        $simulasi = new SimulasiTahapRekrutmen(now()->toDateString());
        $data = $simulasi->buat($this->ambilLowongan(), $this->baca('lamaran'), $this->ambilNama());

        $pelanggaran = DB::transaction(function () use ($data, $simulasi): array {
            $this->simpan($data);

            $tersimpan = [];

            foreach ($data as $tabel => $baris) {
                $tersimpan[$tabel] = $this->baca($tabel);

                if (count($tersimpan[$tabel]) !== count($baris)) {
                    throw new RuntimeException("Jumlah {$tabel} tidak sesuai, semua perubahan dibatalkan.");
                }
            }

            $pelanggaran = $simulasi->periksa($tersimpan);

            if (array_sum($pelanggaran) > 0) {
                throw new RuntimeException('Ada aturan yang dilanggar, semua perubahan dibatalkan: '.json_encode(array_filter($pelanggaran)));
            }

            return $pelanggaran;
        });

        $this->table(['Tabel', 'Jumlah'], array_map(fn (string $tabel): array => [$tabel, count($data[$tabel])], array_keys($data)));
        $this->table(['Aturan', 'Pelanggaran'], array_map(null, array_keys($pelanggaran), $pelanggaran));
        $this->info('Semua tabel sudah rapi.');

        return self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ambilLowongan(): array
    {
        return DB::table('lowongan')
            ->join('posisi', 'posisi.id_posisi', '=', 'lowongan.id_posisi')
            ->join('departemen', 'departemen.id_departemen', '=', 'lowongan.id_departemen')
            ->join('cabang', 'cabang.id_cabang', '=', 'lowongan.id_cabang')
            ->orderBy('lowongan.id_lowongan')
            ->get(['lowongan.*', 'posisi.nama_posisi', 'departemen.nama_departemen', 'cabang.lokasi'])
            ->map(fn (object $baris): array => (array) $baris)
            ->all();
    }

    /**
     * Nama pengguna lama tanpa gelar, yang tidak sama dengan nama kandidat.
     *
     * @return list<string>
     */
    private function ambilNama(): array
    {
        $kandidat = DB::table('kandidat')->pluck('nama')->mapWithKeys(fn (string $nama): array => [mb_strtolower($nama) => true])->all();
        $hasil = [];

        foreach (DB::table('pengguna')->orderBy('id_pengguna')->select('nama')->cursor() as $baris) {
            $nama = trim(preg_replace('/(\s+[SM]\.[A-Z][A-Za-z.]*)+$/', '', $baris->nama));
            $kunci = mb_strtolower($nama);

            if (! isset($kandidat[$kunci]) && preg_match('/^\p{L}+( \p{L}+)+$/u', $nama) === 1) {
                $hasil[$kunci] ??= $nama;
            }

            if (count($hasil) === self::CADANGAN_NAMA) {
                break;
            }
        }

        return array_values($hasil);
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $data
     */
    private function simpan(array $data): void
    {
        DB::table('lamaran')->update(['id_tahap_saat_ini' => null, 'id_recruiter' => null]);
        DB::table('lowongan')->update(['id_posisi' => null, 'id_departemen' => null, 'id_cabang' => null, 'id_pengaju' => null, 'id_pembuka' => null]);

        foreach (self::TABEL_DIISI_ULANG as $tabel) {
            DB::table($tabel)->delete();
        }

        foreach (['cabang', 'departemen', 'posisi', 'pengguna', 'tahap_seleksi', 'jadwal_interview', 'penilaian_interview', 'offer', 'log_audit'] as $tabel) {
            foreach (array_chunk($data[$tabel], self::UKURAN_BATCH) as $batch) {
                DB::table($tabel)->insert($batch);
            }
        }

        $this->perbarui('lowongan', $data['lowongan'], ['id_posisi', 'id_departemen', 'id_cabang', 'id_pengaju', 'id_pembuka']);
        $this->perbarui('lamaran', $data['lamaran'], ['id_recruiter', 'id_tahap_saat_ini']);
    }

    /**
     * @param  list<array<string, mixed>>  $baris
     * @param  list<string>  $kolom
     */
    private function perbarui(string $tabel, array $baris, array $kolom): void
    {
        foreach (array_chunk($baris, self::UKURAN_BATCH) as $batch) {
            DB::table($tabel)->upsert($batch, ["id_{$tabel}"], $kolom);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function baca(string $tabel): array
    {
        $kunci = ['tahap_seleksi' => 'id_tahap'][$tabel] ?? "id_{$tabel}";

        return DB::table($tabel)->orderBy($kunci)->get()->map(fn (object $baris): array => (array) $baris)->all();
    }
}
