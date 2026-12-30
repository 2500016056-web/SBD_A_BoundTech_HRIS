<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;

/**
 * Menyusun satu dokumen MongoDB per kandidat dari baris hasil JOIN
 * kandidat, lamaran, dan lowongan di MySQL.
 */
class DokumenKandidat
{
    /**
     * Satu baris per lamaran, diurutkan per kandidat. Kandidat tanpa lamaran tetap muncul satu kali.
     */
    public static function queryMysql(): Builder
    {
        return DB::table('kandidat as k')
            ->leftJoin('lamaran as l', 'l.id_kandidat', '=', 'k.id_kandidat')
            ->leftJoin('lowongan as w', 'w.id_lowongan', '=', 'l.id_lowongan')
            ->leftJoin('posisi as p', 'p.id_posisi', '=', 'w.id_posisi')
            ->leftJoin('departemen as d', 'd.id_departemen', '=', 'w.id_departemen')
            ->leftJoin('cabang as c', 'c.id_cabang', '=', 'w.id_cabang')
            ->orderBy('k.id_kandidat')
            ->orderBy('l.id_lamaran')
            ->select([
                'k.id_kandidat', 'k.nama', 'k.nik', 'k.email', 'k.telepon',
                'l.id_lamaran', 'l.tanggal_lamaran', 'l.sumber_lamaran', 'l.status_lamaran',
                'l.tanggal_ditolak', 'l.alasan_penolakan',
                'w.id_lowongan', 'w.jumlah_posisi', 'w.status_lowongan', 'w.tanggal_buka', 'w.tanggal_tutup',
                'p.nama_posisi', 'd.nama_departemen', 'c.nama_cabang',
            ]);
    }

    /**
     * Jalankan JOIN di MySQL dan susun hasilnya menjadi dokumen kandidat satu per satu, urut id_kandidat.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public static function semuaDariMysql(): Generator
    {
        $milikKandidat = [];

        foreach (self::queryMysql()->cursor() as $baris) {
            $baris = (array) $baris;

            if ($milikKandidat !== [] && $milikKandidat[0]['id_kandidat'] !== $baris['id_kandidat']) {
                yield self::dariBaris($milikKandidat);
                $milikKandidat = [];
            }

            $milikKandidat[] = $baris;
        }

        if ($milikKandidat !== []) {
            yield self::dariBaris($milikKandidat);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $baris  Baris JOIN milik satu kandidat, satu baris per lamaran.
     *                                             Kandidat tanpa lamaran punya satu baris dengan id_lamaran null.
     * @return array<string, mixed>
     */
    public static function dariBaris(array $baris): array
    {
        if ($baris === []) {
            throw new InvalidArgumentException('Butuh minimal satu baris untuk menyusun dokumen kandidat.');
        }

        $orang = $baris[0];
        $lamaran = [];

        foreach ($baris as $data) {
            if ((int) $data['id_kandidat'] !== (int) $orang['id_kandidat']) {
                throw new InvalidArgumentException('Semua baris harus milik kandidat yang sama.');
            }

            if ($data['id_lamaran'] !== null) {
                $lamaran[] = self::lamaran($data);
            }
        }

        usort($lamaran, fn (array $a, array $b): int => [$a['tanggal_lamaran'], $a['id_lamaran']] <=> [$b['tanggal_lamaran'], $b['id_lamaran']]);

        $lamaran = array_map(self::keTanggal(...), $lamaran);
        $diterima = array_values(array_filter($lamaran, fn (array $data): bool => $data['status'] === 'diterima'));

        return [
            '_id' => (int) $orang['id_kandidat'],
            'nama' => $orang['nama'],
            'nik' => $orang['nik'],
            'email' => $orang['email'],
            'telepon' => $orang['telepon'],
            'jumlah_lamaran' => count($lamaran),
            'diterima_di' => $diterima === [] ? null : [
                'id_lamaran' => $diterima[0]['id_lamaran'],
                'posisi' => $diterima[0]['lowongan']['posisi'],
                'cabang' => $diterima[0]['lowongan']['cabang'],
                'tanggal_lamaran' => $diterima[0]['tanggal_lamaran'],
            ],
            'lamaran' => $lamaran,
        ];
    }

    /**
     * Ubah tanggal Y-m-d menjadi tipe tanggal MongoDB (tengah malam UTC).
     */
    public static function tanggal(?string $tanggal): ?UTCDateTime
    {
        if ($tanggal === null) {
            return null;
        }

        return new UTCDateTime(new DateTimeImmutable($tanggal, new DateTimeZone('UTC')));
    }

    /**
     * Tanggal sengaja masih berupa string di sini supaya bisa diurutkan, lalu diubah di akhir.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function lamaran(array $data): array
    {
        return [
            'id_lamaran' => (int) $data['id_lamaran'],
            'tanggal_lamaran' => $data['tanggal_lamaran'],
            'sumber' => $data['sumber_lamaran'],
            'status' => $data['status_lamaran'],
            'penolakan' => $data['status_lamaran'] === 'ditolak' ? [
                'tanggal' => $data['tanggal_ditolak'],
                'alasan' => $data['alasan_penolakan'],
            ] : null,
            'lowongan' => [
                'id' => (int) $data['id_lowongan'],
                'posisi' => $data['nama_posisi'],
                'departemen' => $data['nama_departemen'],
                'cabang' => $data['nama_cabang'],
                'jumlah_kursi' => (int) $data['jumlah_posisi'],
                'status' => $data['status_lowongan'],
                'tanggal_buka' => $data['tanggal_buka'],
                'tanggal_tutup' => $data['tanggal_tutup'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $lamaran
     * @return array<string, mixed>
     */
    private static function keTanggal(array $lamaran): array
    {
        $lamaran['tanggal_lamaran'] = self::tanggal($lamaran['tanggal_lamaran']);
        $lamaran['lowongan']['tanggal_buka'] = self::tanggal($lamaran['lowongan']['tanggal_buka']);
        $lamaran['lowongan']['tanggal_tutup'] = self::tanggal($lamaran['lowongan']['tanggal_tutup']);

        if ($lamaran['penolakan'] !== null) {
            $lamaran['penolakan']['tanggal'] = self::tanggal($lamaran['penolakan']['tanggal']);
        }

        return $lamaran;
    }
}
