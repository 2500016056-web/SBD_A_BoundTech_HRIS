<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FlashSaleController extends Controller
{
    private const ID_LOWONGAN = 2;   // baris yang diperebutkan
    private const KUOTA_AWAL  = 20;  // nilai awal jumlah_posisi
    private const JEDA_DETIK  = 3;   // jeda pemrosesan agar race condition terlihat

    /* ---------------------------------------------------------------
     |  GET /  dan  GET /flashsale  (?monitor=1 untuk layar server)
     --------------------------------------------------------------- */
    public function index(Request $request)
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

        // Live Lock Monitoring (hanya mode monitor)
        $locks     = collect();
        $lockError = false;

        if ($monitor) {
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
                $lockError = true; // user DB tidak punya akses ke performance_schema
            }
        }

        return view('flashsale', compact(
            'monitor', 'lowongan', 'pelamar',
            'kuotaAwal', 'sisa', 'jumlahPelamar', 'kuotaTerpakai', 'selisih',
            'locks', 'lockError'
        ));
    }

    /* ---------------------------------------------------------------
     |  Skenario A: tanpa penguncian (rawan Lost Update)
     --------------------------------------------------------------- */
    public function lamarTanpaLock(Request $request): RedirectResponse
    {
        [$idKandidat, $nama] = $this->siapkanKandidat($request);

        try {
            $hasil = DB::transaction(function () use ($idKandidat, $nama) {
                // 1) READ: SELECT biasa, tanpa kunci
                $lowongan = DB::table('lowongan')
                    ->where('id_lowongan', self::ID_LOWONGAN)
                    ->first();

                // 2) Jeda: klien lain ikut membaca nilai yang sama
                sleep(self::JEDA_DETIK);

                if ($alasan = $this->alasanDitolak($lowongan, $nama)) {
                    return ['ok' => false, 'alasan' => $alasan];
                }

                // 3) MODIFY + WRITE dari nilai basi => saling menimpa
                $dibaca = (int) $lowongan->jumlah_posisi;

                DB::table('lowongan')
                    ->where('id_lowongan', self::ID_LOWONGAN)
                    ->update(['jumlah_posisi' => $dibaca - 1]);

                $this->simpanLamaran($idKandidat);

                return ['ok' => true, 'dibaca' => $dibaca];
            });
        } catch (QueryException $e) {
            return $this->flash(false, 'A', 'Transaksi gagal: ' . ($e->errorInfo[2] ?? 'kesalahan database') . '.');
        }

        if (! $hasil['ok']) {
            return $this->flash(false, 'A', "{$nama} ditolak: {$hasil['alasan']}.");
        }

        return $this->flash(
            true,
            'A',
            "{$nama} diterima. Kuota dibaca {$hasil['dibaca']}, lalu ditulis " . ($hasil['dibaca'] - 1) . ' tanpa kunci.'
        );
    }

    /* ---------------------------------------------------------------
     |  Skenario B: Strict 2PL (SELECT ... FOR UPDATE)
     --------------------------------------------------------------- */
    public function lamarPakaiLock(Request $request): RedirectResponse
    {
        [$idKandidat, $nama] = $this->siapkanKandidat($request);

        try {
            $hasil = DB::transaction(function () use ($idKandidat, $nama) {
                // Growing phase: Exclusive Lock (X) pada baris lowongan #2.
                // Klien lain mengantre (WAITING) sampai transaksi ini COMMIT.
                $lowongan = DB::table('lowongan')
                    ->where('id_lowongan', self::ID_LOWONGAN)
                    ->lockForUpdate()
                    ->first();

                sleep(self::JEDA_DETIK);

                if ($alasan = $this->alasanDitolak($lowongan, $nama)) {
                    return ['ok' => false, 'alasan' => $alasan];
                }

                $dibaca = (int) $lowongan->jumlah_posisi;

                DB::table('lowongan')
                    ->where('id_lowongan', self::ID_LOWONGAN)
                    ->decrement('jumlah_posisi');

                $this->simpanLamaran($idKandidat);

                return ['ok' => true, 'dibaca' => $dibaca];
            }); // COMMIT => shrinking phase, kunci dilepas
        } catch (QueryException $e) {
            return $this->flash(false, 'B', 'Transaksi gagal: ' . ($e->errorInfo[2] ?? 'kesalahan database') . '.');
        }

        if (! $hasil['ok']) {
            return $this->flash(false, 'B', "{$nama} ditolak: {$hasil['alasan']}.");
        }

        return $this->flash(
            true,
            'B',
            "{$nama} diterima. Kunci X didapat, kuota {$hasil['dibaca']} menjadi " . ($hasil['dibaca'] - 1) . ', lalu COMMIT.'
        );
    }

    /* ---------------------------------------------------------------
     |  Reset antar-skenario (tombol ada di mode monitor)
     --------------------------------------------------------------- */
    public function reset(): RedirectResponse
    {
        DB::transaction(function () {
            DB::table('lowongan')
                ->where('id_lowongan', self::ID_LOWONGAN)
                ->update(['jumlah_posisi' => self::KUOTA_AWAL]);

            DB::table('lamaran')
                ->where('id_lowongan', self::ID_LOWONGAN)
                ->delete();
        });

        return redirect()
            ->route('flashsale', ['monitor' => 1])
            ->with([
                'status'      => 'Reset selesai. Kuota kembali ke ' . self::KUOTA_AWAL . ' dan lamaran lowongan #2 dihapus.',
                'status_type' => 'success',
            ]);
    }

    /* ---------------------------------------------------------------
     |  Helper
     --------------------------------------------------------------- */
    private function siapkanKandidat(Request $request): array
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'min:2', 'max:100'],
        ], [
            'nama.required' => 'Nama kandidat wajib diisi sebelum melamar.',
            'nama.min'      => 'Nama minimal 2 karakter.',
        ]);

        $nama = preg_replace('/\s+/', ' ', trim($validated['nama']));

        // Cek apakah nama sudah ada di tabel kandidat
        $existing = DB::table('kandidat')
            ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
            ->first(['id_kandidat', 'nama']);

        if ($existing) {
            return [(int) $existing->id_kandidat, $existing->nama];
        }

        // Buat kandidat baru otomatis lengkap dengan kolom NOT NULL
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

    private function alasanDitolak(?object $lowongan, string $nama): ?string
    {
        if (! $lowongan || strtolower(trim((string) $lowongan->status_lowongan)) !== 'dibuka') {
            return 'lowongan tidak dibuka';
        }

        if ((int) $lowongan->jumlah_posisi <= 0) {
            return 'kuota habis (jumlah_posisi = 0)';
        }

        $sudahMelamar = DB::table('lamaran')
            ->join('kandidat', 'kandidat.id_kandidat', '=', 'lamaran.id_kandidat')
            ->where('lamaran.id_lowongan', self::ID_LOWONGAN)
            ->whereRaw('LOWER(kandidat.nama) = ?', [mb_strtolower($nama)])
            ->exists();

        if ($sudahMelamar) {
            return 'nama ini sudah dipakai melamar';
        }

        return null;
    }

    private function simpanLamaran(int $idKandidat): int
    {
        $idLamaran = random_int(100000000, 999999999); // tabel tanpa auto-increment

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