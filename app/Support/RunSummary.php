<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Ringkasan metrik per protokol (2PL / OCC) dari tabel transaction_logs.
 * Satu-satunya tempat rumus dihitung: dipakai dashboard (live) dan
 * penyimpanan riwayat ronde saat reset.
 */
class RunSummary
{
    public static function dariLogs(Collection $logs, int $kuotaAwal): array
    {
        // Waktu selesai semua transaksi Committed (lintas mode): untuk menilai
        // apakah kuota masih ada saat sebuah transaksi kena konflik.
        $selesaiCommit = $logs
            ->where('status', 'Committed')
            ->map(fn ($r) => self::ms($r->waktu_selesai))
            ->filter(fn ($v) => $v !== null)
            ->values()
            ->all();

        return [
            '2PL' => self::hitungMode($logs, '2PL', $kuotaAwal, $selesaiCommit),
            'OCC' => self::hitungMode($logs, 'OCC', $kuotaAwal, $selesaiCommit),
        ];
    }

    private static function hitungMode(
        Collection $semua,
        string $mode,
        int $kuotaAwal,
        array $selesaiCommit
    ): array {
        $baris = $semua->where('mode', $mode)->values();

        $committed = $baris->where('status', 'Committed')->count();
        $rollback  = $baris->where('status', 'Rolled Back')->count();
        $waiting   = $baris->where('status', 'Waiting')->count();

        $gagal  = $baris->where('status', 'Rolled Back');
        $hitung = fn (string $kode) => $gagal->where('alasan', $kode)->count();

        $kuotaHabis  = $hitung('kuota_habis');
        $konflik     = $hitung('konflik_versi');
        $lockTimeout = $hitung('lock_timeout');
        $deadlock    = $hitung('deadlock');
        $lainnya     = $rollback - $kuotaHabis - $konflik - $lockTimeout - $deadlock;

        $durasi = [];
        $fase1  = [];
        $fase2  = [];
        $terbuang = 0;
        $konflikPadahalKuota = 0;
        $mulaiPertama = null;
        $selesaiTerakhir = null;

        foreach ($baris as $r) {
            $m = self::ms($r->waktu_mulai);
            $v = self::ms($r->waktu_validasi);
            $s = self::ms($r->waktu_selesai);
            $adalahKonflik = $r->status === 'Rolled Back' && ($r->alasan ?? null) === 'konflik_versi';

            if ($m !== null) {
                $mulaiPertama = $mulaiPertama === null ? $m : min($mulaiPertama, $m);
            }
            if ($s !== null) {
                $selesaiTerakhir = $selesaiTerakhir === null ? $s : max($selesaiTerakhir, $s);
            }

            if ($m !== null && $s !== null && $s >= $m) {
                $d = $s - $m;
                $durasi[] = $d;
                if ($adalahKonflik) {
                    $terbuang += $d;
                }
            }
            if ($m !== null && $v !== null && $v >= $m) {
                $fase1[] = $v - $m;
            }
            if ($v !== null && $s !== null && $s >= $v) {
                $fase2[] = $s - $v;
            }

            // Konflik versi padahal kuota belum habis saat transaksi ini selesai
            if ($adalahKonflik && $s !== null) {
                $sudahCommit = count(array_filter($selesaiCommit, fn ($t) => $t <= $s));
                if ($sudahCommit < $kuotaAwal) {
                    $konflikPadahalKuota++;
                }
            }
        }

        sort($durasi);

        $makespan = ($mulaiPertama !== null && $selesaiTerakhir !== null)
            ? $selesaiTerakhir - $mulaiPertama
            : null;

        $selesaiCount = $committed + $rollback;

        return [
            'n_request'                   => $baris->count(),
            'committed'                   => $committed,
            'rolled_back'                 => $rollback,
            'waiting'                     => $waiting,
            'tingkat_sukses'              => $selesaiCount > 0 ? round($committed / $selesaiCount * 100, 1) : null,

            'gagal_kuota_habis'           => $kuotaHabis,
            'gagal_konflik_versi'         => $konflik,
            'gagal_lock_timeout'          => $lockTimeout,
            'gagal_deadlock'              => $deadlock,
            'gagal_lainnya'               => $lainnya,
            'konflik_padahal_kuota_ada'   => $konflikPadahalKuota,

            'durasi_avg_ms'               => self::rata($durasi),
            'durasi_p50_ms'               => self::persentil($durasi, 50),
            'durasi_p95_ms'               => self::persentil($durasi, 95),
            'durasi_max_ms'               => $durasi ? end($durasi) : null,

            'fase1_avg_ms'                => self::rata($fase1),
            'fase2_avg_ms'                => self::rata($fase2),
            'waktu_terbuang_ms'           => $terbuang,

            'makespan_ms'                 => $makespan,
            'throughput_per_detik'        => ($makespan !== null && $makespan > 0)
                ? round($committed / ($makespan / 1000), 2)
                : null,

            'mulai_pertama'               => self::formatMs($mulaiPertama),
            'selesai_terakhir'            => self::formatMs($selesaiTerakhir),
        ];
    }

    private static function ms(?string $ts): ?int
    {
        if (! $ts) {
            return null;
        }

        try {
            return (int) round(Carbon::parse($ts)->getPreciseTimestamp(3));
        } catch (\Throwable) {
            return null;
        }
    }

    private static function formatMs(?int $ms): ?string
{
    return $ms === null
        ? null
        : Carbon::createFromTimestampMs($ms)
            ->setTimezone(date_default_timezone_get())
            ->format('Y-m-d H:i:s.v');
}

    private static function rata(array $nilai): ?int
    {
        return $nilai ? (int) round(array_sum($nilai) / count($nilai)) : null;
    }

    /** Nearest-rank. $terurut harus sudah diurutkan naik. */
    private static function persentil(array $terurut, float $p): ?int
    {
        $n = count($terurut);
        if ($n === 0) {
            return null;
        }

        $rank = (int) ceil($p / 100 * $n);

        return $terurut[max(0, $rank - 1)];
    }
}