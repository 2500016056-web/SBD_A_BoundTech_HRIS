<?php

namespace App\Http\Controllers;

use App\Support\RunSummary;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FlashSaleController extends Controller
{
    private const ID_LOWONGAN = 2;   // baris yang diperebutkan
    private const KUOTA_AWAL  = 20;  // nilai awal jumlah_posisi
    private const JEDA_DETIK  = 3;   // jeda pemrosesan agar transaksi konkuren terlihat

    // Batas tunggu lock untuk jalur 2PL (detik). Default MySQL = 50 dtk, padahal
    // antrean 20 transaksi x 3 dtk = ~60 dtk, sehingga transaksi paling belakang
    // gagal karena konfigurasi, bukan karena sifat 2PL. Isi null untuk memakai
    // default server dan menampilkan lock timeout apa adanya.
    private const LOCK_WAIT_DETIK = 120;

    /* ---------------------------------------------------------------
     |  GET /  (Halaman Landing / Career Overview)
     --------------------------------------------------------------- */
    public function landing(): Response
    {
        $lowongan = DB::table('lowongan')
            ->where('id_lowongan', self::ID_LOWONGAN)
            ->first();

        abort_if(! $lowongan, 404, 'Lowongan #2 tidak ditemukan. Pastikan data dummy sudah ada.');

        $kuotaAwal     = self::KUOTA_AWAL;
        $sisa          = (int) $lowongan->jumlah_posisi;
        $jumlahPelamar = DB::table('lamaran')
            ->where('id_lowongan', self::ID_LOWONGAN)
            ->count();
        $kuotaTerpakai = $kuotaAwal - $sisa;

        return Inertia::render('Landing', [
            'lowongan'      => $lowongan,
            'kuotaAwal'     => $kuotaAwal,
            'sisa'          => $sisa,
            'jumlahPelamar' => $jumlahPelamar,
            'kuotaTerpakai' => $kuotaTerpakai,
        ]);
    }

    /* ---------------------------------------------------------------
     |  GET /flashsale  (?monitor=1 untuk layar server)
     --------------------------------------------------------------- */
    public function index(Request $request): Response
    {
        $monitor = $request->boolean('monitor');

        // SELECT biasa: tidak memblokir transaksi lain (MVCC)
        $lowongan = DB::table('lowongan')
            ->where('id_lowongan', self::ID_LOWONGAN)
            ->first();

        abort_if(! $lowongan, 404, 'Lowongan #2 tidak ditemukan. Pastikan data dummy sudah ada.');

        $pelamar = DB::table('lamaran')
            ->join('kandidat', 'kandidat.id_kandidat', '=', 'lamaran.id_kandidat')
            ->where('lamaran.id_lowongan', self::ID_LOWONGAN)
            ->orderBy('lamaran.tanggal_lamaran')
            ->get([
                'lamaran.id_lamaran',
                'lamaran.id_kandidat',
                'kandidat.nama',
                'lamaran.status_lamaran',
            ]);

        // Pemeriksaan konsistensi: pelamar tercatat vs kuota yang berkurang
        $kuotaAwal      = self::KUOTA_AWAL;
        $sisa           = (int) $lowongan->jumlah_posisi;
        $jumlahPelamar  = $pelamar->count();
        $kuotaTerpakai  = $kuotaAwal - $sisa;
        $selisih        = $jumlahPelamar - $kuotaTerpakai;

        // Live Lock Monitoring, Log Transaksi, Ringkasan & Riwayat (hanya mode monitor)
        $locks      = collect();
        $lockError  = false;
        $logs       = collect();
        $ringkasan  = null;
        $integritas = null;
        $runs       = collect();

        if ($monitor) {
            $logs = DB::table('transaction_logs')
                ->orderBy('id', 'asc')
                ->get();

            $ringkasan = RunSummary::dariLogs($logs, $kuotaAwal);

            $namaGanda = $pelamar
                ->pluck('nama')
                ->map(fn ($n) => mb_strtolower((string) $n))
                ->duplicates()
                ->isNotEmpty();

            $integritas = [
                'kuota_tidak_melebihi' => $jumlahPelamar <= $kuotaAwal,
                'sisa_tidak_negatif'   => $sisa >= 0,
                'tanpa_nama_ganda'     => ! $namaGanda,
                'selisih'              => $selisih,
            ];

            $runs = DB::table('simulation_runs')
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(function ($r) {
                    $r->ringkasan = json_decode($r->ringkasan, true);

                    return $r;
                });

            try {
                $locks = collect(DB::select("
                    SELECT lock_type   AS tipe_kunci,
                           lock_mode   AS mode_kunci,
                           lock_status AS status_kunci,
                           lock_data   AS data_kunci
                    FROM performance_schema.data_locks
                    WHERE object_schema = DATABASE()
                      AND object_name = 'lowongan'
                    ORDER BY lock_type DESC, lock_status, engine_transaction_id
                "));
            } catch (\Throwable $e) {
                $lockError = true;
            }
        }

        return Inertia::render('FlashSale', [
            'monitor'       => $monitor,
            'lowongan'      => $lowongan,
            'pelamar'       => $pelamar,
            'kuotaAwal'     => $kuotaAwal,
            'jedaDetik'     => self::JEDA_DETIK,
            'sisa'          => $sisa,
            'jumlahPelamar' => $jumlahPelamar,
            'kuotaTerpakai' => $kuotaTerpakai,
            'selisih'       => $selisih,
            'locks'         => $locks,
            'lockError'     => $lockError,
            'logs'          => $logs,
            'ringkasan'     => $ringkasan,
            'integritas'    => $integritas,
            'runs'          => $runs,
            'dbName'        => config('database.connections.' . config('database.default') . '.database'),
        ]);
    }

    /* ---------------------------------------------------------------
     |  Metode 1: Strict 2PL (Pesimis - SELECT ... FOR UPDATE)
     --------------------------------------------------------------- */
    public function lamarPakaiLock(Request $request): RedirectResponse
    {
        $this->longgarkanBatasWaktu();

        [$idKandidat, $nama] = $this->siapkanKandidat($request);

        // Catat transaksi masuk ke server (di luar transaksi utama agar tetap tercatat walau rollback)
        $logId = DB::table('transaction_logs')->insertGetId([
            'nama_pelamar' => $nama,
            'mode'         => '2PL',
            'waktu_mulai'  => $this->sekarang(),
            'status'       => 'Waiting',
            'keterangan'   => 'Meminta/menunggu Exclusive Lock (FOR UPDATE)',
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        // Saat lock X benar-benar didapat. Selisih waktu_mulai -> waktu_lock = lama antre.
        $waktuLock = null;

        try {
            $hasil = DB::transaction(function () use ($idKandidat, $nama, &$waktuLock) {
                // Growing phase: Exclusive Lock (X) pada baris lowongan #2.
                $lowongan = DB::table('lowongan')
                    ->where('id_lowongan', self::ID_LOWONGAN)
                    ->lockForUpdate()
                    ->first();

                $waktuLock = $this->sekarang();

                sleep(self::JEDA_DETIK);

                if ($tolak = $this->alasanDitolak($lowongan, $nama)) {
                    return ['ok' => false, 'alasan' => $tolak['pesan'], 'kode' => $tolak['kode']];
                }

                $dibaca    = (int) $lowongan->jumlah_posisi;
                $versiLama = (int) ($lowongan->version ?? 1);

                DB::table('lowongan')
                    ->where('id_lowongan', self::ID_LOWONGAN)
                    ->update([
                        'jumlah_posisi' => $dibaca - 1,
                        'version'       => $versiLama + 1,
                    ]);

                $this->simpanLamaran($idKandidat);

                return ['ok' => true, 'dibaca' => $dibaca, 'versi_baru' => $versiLama + 1];
            }); // COMMIT => shrinking phase, kunci dilepas
        } catch (QueryException $e) {
            $pesanError = $e->errorInfo[2] ?? 'kesalahan database';
            DB::table('transaction_logs')->where('id', $logId)->update([
                'waktu_validasi' => $waktuLock, // null bila lock tidak pernah didapat
                'waktu_selesai'  => $this->sekarang(),
                'status'         => 'Rolled Back',
                'alasan'         => $this->kodeDariQueryException($e),
                'keterangan'     => 'Error DB: ' . $pesanError,
                'updated_at'     => now(),
            ]);

            return $this->flash(false, '2PL', 'Transaksi gagal: ' . $pesanError . '.');
        }

        $waktuSelesai = $this->sekarang();

        if (! $hasil['ok']) {
            DB::table('transaction_logs')->where('id', $logId)->update([
                'waktu_validasi' => $waktuLock,
                'waktu_selesai'  => $waktuSelesai,
                'status'         => 'Rolled Back',
                'alasan'         => $hasil['kode'],
                'keterangan'     => 'Ditolak 2PL: ' . $hasil['alasan'],
                'updated_at'     => now(),
            ]);

            return $this->flash(false, '2PL', "{$nama} ditolak: {$hasil['alasan']}.");
        }

        DB::table('transaction_logs')->where('id', $logId)->update([
            'waktu_validasi' => $waktuLock,
            'waktu_selesai'  => $waktuSelesai,
            'status'         => 'Committed',
            'alasan'         => null,
            'keterangan'     => "Berhasil via 2PL (kuota {$hasil['dibaca']} -> " . ($hasil['dibaca'] - 1) . ", v{$hasil['versi_baru']})",
            'updated_at'     => now(),
        ]);

        return $this->flash(
            true,
            '2PL',
            "{$nama} diterima via Strict 2PL. Kunci X didapat, kuota {$hasil['dibaca']} menjadi " . ($hasil['dibaca'] - 1) . ', lalu COMMIT.'
        );
    }

    /* ---------------------------------------------------------------
     |  Metode 2: OCC (Optimistic Concurrency Control - Version Check)
     --------------------------------------------------------------- */
    public function lamarPakaiOcc(Request $request): RedirectResponse
    {
        [$idKandidat, $nama] = $this->siapkanKandidat($request);
        $versionAwal = (int) $request->input('version_awal', 1);

        // 1. Fase Read dimulai: catat transaksi masuk ke monitor server tanpa kunci
        $logId = DB::table('transaction_logs')->insertGetId([
            'nama_pelamar' => $nama,
            'mode'         => 'OCC',
            'waktu_mulai'  => $this->sekarang(),
            'status'       => 'Waiting',
            'keterangan'   => "Fase Read: membaca data versi v{$versionAwal} tanpa kunci",
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        // Jeda simulasi pemrosesan klien sebelum masuk fase validasi
        sleep(self::JEDA_DETIK);

        $waktuValidasi = $this->sekarang();

        try {
            // 2. Fase Validasi & Write (atomik tanpa lock di fase baca)
            $hasil = DB::transaction(function () use ($idKandidat, $nama, $versionAwal) {
                $lowongan = DB::table('lowongan')
                    ->where('id_lowongan', self::ID_LOWONGAN)
                    ->first();

                if ($tolak = $this->alasanDitolak($lowongan, $nama)) {
                    return ['ok' => false, 'alasan' => $tolak['pesan'], 'kode' => $tolak['kode']];
                }

                $versiServer = (int) ($lowongan->version ?? 1);

                // Cek apakah versi di database masih sama dengan versi awal yang dibaca klien
                if ($versiServer !== $versionAwal) {
                    return [
                        'ok'     => false,
                        'kode'   => 'konflik_versi',
                        'alasan' => "konflik versi OCC (klien membaca v{$versionAwal}, tetapi server sudah di v{$versiServer})",
                    ];
                }

                $dibaca = (int) $lowongan->jumlah_posisi;

                // Compare-And-Swap atomik untuk mencegah dua transaksi OCC menulis bersamaan
                $updated = DB::table('lowongan')
                    ->where('id_lowongan', self::ID_LOWONGAN)
                    ->where('version', $versionAwal)
                    ->where('jumlah_posisi', '>', 0)
                    ->update([
                        'jumlah_posisi' => DB::raw('jumlah_posisi - 1'),
                        'version'       => $versionAwal + 1,
                    ]);

                if ($updated === 0) {
                    return [
                        'ok'     => false,
                        'kode'   => 'konflik_versi',
                        'alasan' => "konflik validasi OCC saat tulis (data v{$versionAwal} baru saja diubah transaksi lain)",
                    ];
                }

                $this->simpanLamaran($idKandidat);

                return [
                    'ok'         => true,
                    'dibaca'     => $dibaca,
                    'versi_awal' => $versionAwal,
                    'versi_baru' => $versionAwal + 1,
                ];
            });
        } catch (QueryException $e) {
            $pesanError = $e->errorInfo[2] ?? 'kesalahan database';
            DB::table('transaction_logs')->where('id', $logId)->update([
                'waktu_validasi' => $waktuValidasi,
                'waktu_selesai'  => $this->sekarang(),
                'status'         => 'Rolled Back',
                'alasan'         => $this->kodeDariQueryException($e),
                'keterangan'     => 'Error DB: ' . $pesanError,
                'updated_at'     => now(),
            ]);

            return $this->flash(false, 'OCC', 'Transaksi gagal: ' . $pesanError . '.');
        }

        $waktuSelesai = $this->sekarang();

        if (! $hasil['ok']) {
            DB::table('transaction_logs')->where('id', $logId)->update([
                'waktu_validasi' => $waktuValidasi,
                'waktu_selesai'  => $waktuSelesai,
                'status'         => 'Rolled Back',
                'alasan'         => $hasil['kode'],
                'keterangan'     => 'Rolled Back: ' . ucfirst($hasil['alasan']),
                'updated_at'     => now(),
            ]);

            return $this->flash(false, 'OCC', "{$nama} dibatalkan (Rolled Back): {$hasil['alasan']}.");
        }

        DB::table('transaction_logs')->where('id', $logId)->update([
            'waktu_validasi' => $waktuValidasi,
            'waktu_selesai'  => $waktuSelesai,
            'status'         => 'Committed',
            'alasan'         => null,
            'keterangan'     => "Lolos validasi OCC (v{$hasil['versi_awal']} -> v{$hasil['versi_baru']}, kuota {$hasil['dibaca']} -> " . ($hasil['dibaca'] - 1) . ')',
            'updated_at'     => now(),
        ]);

        return $this->flash(
            true,
            'OCC',
            "{$nama} diterima via OCC. Validasi v{$hasil['versi_awal']} lolos, kuota menjadi " . ($hasil['dibaca'] - 1) . " (v{$hasil['versi_baru']})."
        );
    }

    /* ---------------------------------------------------------------
     |  Reset antar-skenario (tombol ada di mode monitor)
     --------------------------------------------------------------- */
    public function reset(): RedirectResponse
    {
        // Simpan ringkasan ronde ini SEBELUM log dikosongkan, supaya 2PL vs OCC
        // tetap bisa dibandingkan lintas ronde.
        $logs      = DB::table('transaction_logs')->orderBy('id')->get();
        $tersimpan = $this->simpanRonde($logs);

        DB::transaction(function () {
            DB::table('lowongan')
                ->where('id_lowongan', self::ID_LOWONGAN)
                ->update([
                    'jumlah_posisi' => self::KUOTA_AWAL,
                    'version'       => 1,
                ]);

            // Hanya lamaran dari simulasi (tanpa recruiter). Lamaran asli lowongan ini
            // punya riwayat tahap dan interview, jadi tidak boleh ikut terhapus.
            DB::table('lamaran')
                ->where('id_lowongan', self::ID_LOWONGAN)
                ->whereNull('id_recruiter')
                ->delete();

            DB::table('kandidat')
                ->where('email', 'like', '%@simulasi.local')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')
                    ->from('lamaran')
                    ->whereColumn('lamaran.id_kandidat', 'kandidat.id_kandidat'))
                ->delete();
        });

        // Kosongkan log transaksi agar nomor urut kembali dari #1
        DB::table('transaction_logs')->truncate();

        $pesan = 'Reset selesai. Kuota kembali ke ' . self::KUOTA_AWAL . ', versi ke v1, dan log transaksi dikosongkan.';
        if ($tersimpan) {
            $pesan .= ' Ronde ' . implode(' dan ', $tersimpan) . ' tersimpan ke riwayat.';
        }

        return redirect()
            ->route('flashsale', ['monitor' => 1])
            ->with([
                'status'      => $pesan,
                'status_type' => 'success',
            ]);
    }

    /* ---------------------------------------------------------------
     |  Helper
     --------------------------------------------------------------- */

    /** Format waktu milidetik yang dipakai semua kolom waktu_* */
    private function sekarang(): string
    {
        return now()->format('Y-m-d H:i:s.v');
    }

    /** Hanya untuk jalur 2PL: cegah kegagalan akibat batas waktu konfigurasi */
    private function longgarkanBatasWaktu(): void
    {
        @set_time_limit(0);

        if (self::LOCK_WAIT_DETIK !== null) {
            DB::statement('SET SESSION innodb_lock_wait_timeout = ' . (int) self::LOCK_WAIT_DETIK);
        }
    }

    private function kodeDariQueryException(QueryException $e): string
    {
        return match ((int) ($e->errorInfo[1] ?? 0)) {
            1205    => 'lock_timeout',
            1213    => 'deadlock',
            default => 'error',
        };
    }

    /** Simpan satu baris riwayat per mode yang muncul di log. Return daftar mode tersimpan. */
    private function simpanRonde(Collection $logs): array
    {
        $tersimpan = [];

        foreach (RunSummary::dariLogs($logs, self::KUOTA_AWAL) as $mode => $data) {
            if ($data['n_request'] === 0) {
                continue;
            }

            DB::table('simulation_runs')->insert([
                'mode'       => $mode,
                'kuota_awal' => self::KUOTA_AWAL,
                'n_request'  => $data['n_request'],
                'started_at' => $data['mulai_pertama'],
                'ended_at'   => $data['selesai_terakhir'],
                'ringkasan'  => json_encode($data),
                'created_at' => now(),
            ]);

            $tersimpan[] = $mode;
        }

        return $tersimpan;
    }

    private function siapkanKandidat(Request $request): array
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'min:2', 'max:100'],
        ], [
            'nama.required' => 'Nama kandidat wajib diisi sebelum melamar.',
            'nama.min'      => 'Nama minimal 2 karakter.',
        ]);

        $nama = preg_replace('/\s+/', ' ', trim($validated['nama']));

        $existing = DB::table('kandidat')
            ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
            ->first(['id_kandidat', 'nama']);

        if ($existing) {
            return [(int) $existing->id_kandidat, $existing->nama];
        }

        $idKandidat = random_int(100000000, 999999999);
        $slug       = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $nama)) ?: 'kandidat';

        DB::table('kandidat')->insert([
            'id_kandidat' => $idKandidat,
            'nama'        => $nama,
            'nik'         => (string) random_int(1000000000000000, 9999999999999999),
            'email'       => $slug . random_int(100, 999) . '@simulasi.local',
            'telepon'     => '08' . random_int(1000000000, 9999999999),
        ]);

        return [$idKandidat, $nama];
    }

    /** @return array{kode: string, pesan: string}|null */
    private function alasanDitolak(?object $lowongan, string $nama): ?array
    {
        if (! $lowongan || strtolower(trim((string) $lowongan->status_lowongan)) !== 'dibuka') {
            return ['kode' => 'lowongan_tutup', 'pesan' => 'lowongan tidak dibuka'];
        }

        if ((int) $lowongan->jumlah_posisi <= 0) {
            return ['kode' => 'kuota_habis', 'pesan' => 'kuota habis (jumlah_posisi = 0)'];
        }

        $sudahMelamar = DB::table('lamaran')
            ->join('kandidat', 'kandidat.id_kandidat', '=', 'lamaran.id_kandidat')
            ->where('lamaran.id_lowongan', self::ID_LOWONGAN)
            ->whereRaw('LOWER(kandidat.nama) = ?', [mb_strtolower($nama)])
            ->exists();

        if ($sudahMelamar) {
            return ['kode' => 'nama_duplikat', 'pesan' => 'nama ini sudah dipakai melamar'];
        }

        return null;
    }

    private function simpanLamaran(int $idKandidat): int
    {
        $idLamaran = random_int(100000000, 999999999);

        DB::table('lamaran')->insert([
            'id_lamaran'      => $idLamaran,
            'id_lowongan'     => self::ID_LOWONGAN,
            'id_kandidat'     => $idKandidat,
            'sumber_lamaran'  => 'website',
            'status_lamaran'  => 'baru',
            'tanggal_lamaran' => date('Y-m-d'),
        ]);

        return $idLamaran;
    }

    private function flash(bool $berhasil, string $skenario, string $pesan): RedirectResponse
    {
        return back()->withInput()->with([
            'status'      => $pesan,
            'status_type' => $berhasil ? 'success' : 'error',
            'skenario'    => $skenario,
        ]);
    }
}