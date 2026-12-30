<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Membuat data lowongan, kandidat, dan lamaran yang saling konsisten.
 * Semua tanggal berupa string Y-m-d supaya bisa dibandingkan langsung.
 */
class SimulasiRekrutmen
{
    public const MAKS_LAMARAN_PER_KANDIDAT = 8;

    public const ALASAN_DITERIMA_DI_LAIN = 'Sudah diterima di lowongan lain';

    private const BIDANG = [
        'Teknologi Informasi' => ['Web Developer', 'Mobile Developer', 'Data Analyst', 'IT Support', 'QA Engineer', 'UI/UX Designer', 'Network Engineer'],
        'Keuangan' => ['Staf Akuntansi', 'Staf Pajak', 'Staf Keuangan', 'Analis Anggaran', 'Auditor Internal'],
        'Pemasaran' => ['Digital Marketing', 'Content Creator', 'Staf Promosi', 'Analis Riset Pasar', 'Desainer Grafis'],
        'Penjualan' => ['Sales Executive', 'Account Executive', 'Admin Penjualan', 'Sales Retail'],
        'Sumber Daya Manusia' => ['Staf Rekrutmen', 'Staf Penggajian', 'Staf Pelatihan', 'Admin Personalia'],
        'Operasional' => ['Staf Operasional', 'Staf Pengadaan', 'Staf Gudang', 'Admin Logistik', 'Quality Control'],
        'Layanan Pelanggan' => ['Customer Service', 'Staf Call Center', 'Resepsionis', 'Customer Success'],
    ];

    private const BOBOT_BIDANG = [
        'Teknologi Informasi' => 20, 'Keuangan' => 14, 'Pemasaran' => 14, 'Penjualan' => 18,
        'Sumber Daya Manusia' => 8, 'Operasional' => 16, 'Layanan Pelanggan' => 10,
    ];

    private const BOBOT_KOTA = [
        'Jakarta' => 28, 'Surabaya' => 14, 'Bandung' => 13, 'Yogyakarta' => 10, 'Semarang' => 9,
        'Medan' => 8, 'Makassar' => 7, 'Palembang' => 6, 'Denpasar' => 5,
    ];

    private const KODE_WILAYAH = ['317401', '357801', '327301', '347101', '337401', '127101', '737101', '167101', '517101'];

    private const ALASAN_PENOLAKAN = [
        'Kualifikasi tidak sesuai dengan kebutuhan posisi' => 30,
        'Pengalaman kerja belum mencukupi' => 25,
        'Dokumen lamaran tidak lengkap' => 15,
        'Tidak lolos tes kemampuan' => 15,
        'Tidak lolos tahap wawancara' => 15,
    ];

    public function __construct(private string $hariIni) {}

    /**
     * @param  array<int|string, array{id_kandidat: int, nama: string}>  $orang
     * @return array{lowongan: list<array<string, mixed>>, kandidat: list<array<string, mixed>>, lamaran: list<array<string, mixed>>}
     */
    public function buat(array $orang, int $jumlahLowongan, int $jumlahLamaran): array
    {
        $jumlahKandidat = count($orang);

        if ($jumlahKandidat === 0 || $jumlahLamaran < $jumlahKandidat || $jumlahLamaran > $jumlahKandidat * self::MAKS_LAMARAN_PER_KANDIDAT) {
            throw new InvalidArgumentException('Jumlah lamaran tidak sebanding dengan jumlah kandidat.');
        }

        $lowongan = $this->buatLowongan($jumlahLowongan);
        $lamaran = $this->pasangkan($lowongan, array_column($orang, 'id_kandidat'), $jumlahLamaran);

        return [
            'lowongan' => $lowongan,
            'kandidat' => $this->buatKandidat($orang),
            'lamaran' => $this->tentukanStatus($lowongan, $lamaran),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buatLowongan(int $jumlah): array
    {
        $jumlahDraft = intdiv($jumlah, 20);
        $baris = [];

        for ($i = 0; $i < $jumlah; $i++) {
            $draft = $i < $jumlahDraft;
            $buka = $this->geser($this->hariIni, $draft ? mt_rand(3, 45) : -mt_rand(3, 540));
            $tutup = $this->geser($buka, mt_rand(21, 60));
            $departemen = $this->pilihBerbobot(self::BOBOT_BIDANG);

            $baris[] = [
                'nama_posisi' => self::BIDANG[$departemen][array_rand(self::BIDANG[$departemen])],
                'nama_departemen' => $departemen,
                'kota' => $this->pilihBerbobot(self::BOBOT_KOTA),
                'jumlah_posisi' => (int) $this->pilihBerbobot([1 => 35, 2 => 28, 3 => 18, 4 => 9, 5 => 6, 8 => 3, 10 => 1]),
                'status_lowongan' => $draft ? 'draft' : ($tutup < $this->hariIni ? 'ditutup' : 'dibuka'),
                'tanggal_buka' => $buka,
                'tanggal_tutup' => $tutup,
            ];
        }

        usort($baris, fn (array $a, array $b): int => $a['tanggal_buka'] <=> $b['tanggal_buka']);

        return array_map(fn (array $data, int $i): array => ['id_lowongan' => $i + 1] + $data, $baris, array_keys($baris));
    }

    /**
     * @param  array<int|string, array{id_kandidat: int, nama: string}>  $orang
     * @return list<array<string, mixed>>
     */
    private function buatKandidat(array $orang): array
    {
        $terpakai = [];
        $unik = function (callable $buat) use (&$terpakai): string {
            do {
                $nilai = $buat();
            } while (isset($terpakai[$nilai]));

            $terpakai[$nilai] = true;

            return $nilai;
        };

        return array_values(array_map(function (array $data) use ($unik): array {
            $akun = trim(preg_replace('/[^a-z]+/', '.', strtolower($data['nama'])), '.');
            $percobaan = 0;

            return [
                'id_kandidat' => (int) $data['id_kandidat'],
                'nama' => $data['nama'],
                'nik' => $unik($this->buatNik(...)),
                'email' => $unik(function () use ($akun, &$percobaan): string {
                    $percobaan++;

                    return $akun.($percobaan === 1 ? '' : $percobaan).'@example.com';
                }),
                'telepon' => $unik(fn (): string => ['0812', '0813', '0821', '0852', '0857', '0878', '0896'][mt_rand(0, 6)].sprintf('%08d', mt_rand(0, 99_999_999))),
            ];
        }, $orang));
    }

    /**
     * Format NIK: kode wilayah, tanggal lahir (ditambah 40 untuk perempuan), lalu nomor urut.
     */
    private function buatNik(): string
    {
        $lahir = new DateTimeImmutable($this->geser($this->hariIni, -mt_rand(20 * 366, 40 * 365)));
        $tanggal = (int) $lahir->format('d') + (mt_rand(0, 1) * 40);

        return self::KODE_WILAYAH[array_rand(self::KODE_WILAYAH)].sprintf('%02d', $tanggal).$lahir->format('my').sprintf('%04d', mt_rand(1, 9999));
    }

    /**
     * @param  list<array<string, mixed>>  $lowongan
     * @param  list<int>  $idKandidat
     * @return list<array{id_kandidat: int, id_lowongan: int, tanggal_lamaran: string}>
     */
    private function pasangkan(array $lowongan, array $idKandidat, int $jumlahLamaran): array
    {
        $kuota = $this->bagiPelamar($lowongan, $jumlahLamaran);
        $slotBidang = [];

        foreach ($lowongan as $data) {
            for ($i = $kuota[$data['id_lowongan']] ?? 0; $i > 0; $i--) {
                $slotBidang[$data['nama_departemen']][] = $data['id_lowongan'];
            }
        }

        $slot = [];
        $batasBidang = [];

        foreach ($slotBidang as $isi) {
            shuffle($isi);
            $awal = count($slot);
            array_push($slot, ...$isi);
            $batasBidang[] = [$awal, count($slot) - 1];
        }

        $pemilik = [];
        shuffle($idKandidat);

        foreach ($this->bagiJumlahLamaran(count($idKandidat), $jumlahLamaran) as $i => $banyak) {
            array_push($pemilik, ...array_fill(0, $banyak, $idKandidat[$i]));
        }

        $slot = $this->hilangkanDobel($pemilik, $slot, $batasBidang);
        $perId = array_column($lowongan, null, 'id_lowongan');
        $lamaran = [];

        foreach ($pemilik as $i => $id) {
            $data = $perId[$slot[$i]];
            $rentang = $this->selisihHari($data['tanggal_buka'], min($data['tanggal_tutup'], $this->hariIni));

            $lamaran[] = [
                'id_kandidat' => $id,
                'id_lowongan' => $slot[$i],
                'tanggal_lamaran' => $this->geser($data['tanggal_buka'], (int) floor($rentang * (mt_rand() / mt_getrandmax()) ** 1.4)),
            ];
        }

        usort($lamaran, fn (array $a, array $b): int => $a['tanggal_lamaran'] <=> $b['tanggal_lamaran']);

        return $lamaran;
    }

    /**
     * Lowongan populer mendapat lebih banyak pelamar, yang baru dibuka lebih sedikit.
     *
     * @param  list<array<string, mixed>>  $lowongan
     * @return array<int, int>
     */
    private function bagiPelamar(array $lowongan, int $jumlahLamaran): array
    {
        $bobot = [];

        foreach ($lowongan as $data) {
            if ($data['status_lowongan'] === 'draft') {
                continue;
            }

            $lama = $this->selisihHari($data['tanggal_buka'], $data['tanggal_tutup']);
            $berjalan = min($lama, $this->selisihHari($data['tanggal_buka'], $this->hariIni));
            $normal = sqrt(-2 * log(mt_rand(1, 1_000_000) / 1_000_000)) * cos(2 * M_PI * mt_rand() / mt_getrandmax());
            $bobot[$data['id_lowongan']] = min(4, exp(0.6 * $normal)) * $berjalan / $lama;
        }

        $minimal = min(5, intdiv($jumlahLamaran, count($bobot)));
        $sisa = $jumlahLamaran - $minimal * count($bobot);
        $total = array_sum($bobot);
        $kuota = array_map(fn (float $nilai): int => $minimal + (int) floor($sisa * $nilai / $total), $bobot);

        for ($kurang = $jumlahLamaran - array_sum($kuota); $kurang > 0; $kurang--) {
            $kuota[array_rand($kuota)]++;
        }

        return $kuota;
    }

    /**
     * @return list<int>
     */
    private function bagiJumlahLamaran(int $jumlahKandidat, int $jumlahLamaran): array
    {
        $jumlah = [];

        for ($i = 0; $i < $jumlahKandidat; $i++) {
            $jumlah[] = (int) $this->pilihBerbobot([1 => 32, 2 => 28, 3 => 18, 4 => 10, 5 => 6, 6 => 4, 7 => 2]);
        }

        $selisih = $jumlahLamaran - array_sum($jumlah);
        $arah = $selisih <=> 0;

        while ($selisih !== 0) {
            $i = mt_rand(0, $jumlahKandidat - 1);
            $baru = $jumlah[$i] + $arah;

            if ($baru >= 1 && $baru <= self::MAKS_LAMARAN_PER_KANDIDAT) {
                $jumlah[$i] = $baru;
                $selisih -= $arah;
            }
        }

        return $jumlah;
    }

    /**
     * Tukar slot di dalam bidang yang sama sampai tidak ada orang yang melamar lowongan yang sama dua kali.
     *
     * @param  list<int>  $pemilik
     * @param  list<int>  $slot
     * @param  list<array{int, int}>  $batasBidang
     * @return list<int>
     */
    private function hilangkanDobel(array $pemilik, array $slot, array $batasBidang): array
    {
        $jumlah = [];

        foreach ($pemilik as $i => $id) {
            $jumlah[$id][$slot[$i]] = ($jumlah[$id][$slot[$i]] ?? 0) + 1;
        }

        foreach ($batasBidang as [$awal, $akhir]) {
            for ($i = $awal; $i <= $akhir; $i++) {
                for ($coba = 0; $jumlah[$pemilik[$i]][$slot[$i]] > 1; $coba++) {
                    if ($coba > 10_000) {
                        throw new InvalidArgumentException('Lowongan terlalu sedikit untuk jumlah lamaran ini.');
                    }

                    $j = mt_rand($awal, $akhir);
                    [$a, $b] = [$pemilik[$i], $pemilik[$j]];

                    if (($jumlah[$a][$slot[$j]] ?? 0) > 0 || ($jumlah[$b][$slot[$i]] ?? 0) > 0) {
                        continue;
                    }

                    $jumlah[$a][$slot[$i]]--;
                    $jumlah[$b][$slot[$j]]--;
                    [$slot[$i], $slot[$j]] = [$slot[$j], $slot[$i]];
                    $jumlah[$a][$slot[$i]] = 1;
                    $jumlah[$b][$slot[$j]] = 1;
                }
            }
        }

        return $slot;
    }

    /**
     * Seseorang hanya bisa diterima lewat lamaran terakhirnya, jadi ia tidak melamar lagi setelah diterima.
     *
     * @param  list<array<string, mixed>>  $lowongan
     * @param  list<array<string, mixed>>  $lamaran
     * @return list<array<string, mixed>>
     */
    private function tentukanStatus(array $lowongan, array $lamaran): array
    {
        $perLowongan = [];
        $terakhir = [];

        foreach ($lamaran as $i => $data) {
            $perLowongan[$data['id_lowongan']][] = $i;
            $terakhir[$data['id_kandidat']] = $i;
        }

        $keputusan = [];
        $diterimaPada = [];
        $diterima = [];

        foreach ($lowongan as $data) {
            $id = $data['id_lowongan'];
            $keputusan[$id] = $this->geser($data['tanggal_tutup'], mt_rand(7, 30));

            if ($data['status_lowongan'] !== 'ditutup' || $keputusan[$id] > $this->hariIni) {
                continue;
            }

            $calon = array_values(array_filter($perLowongan[$id] ?? [], fn (int $i): bool => $terakhir[$lamaran[$i]['id_kandidat']] === $i));
            shuffle($calon);
            $terisi = mt_rand(1, 100) <= 80 ? $data['jumlah_posisi'] : mt_rand(0, $data['jumlah_posisi']);

            foreach (array_slice($calon, 0, $terisi) as $i) {
                $diterima[$i] = true;
                $diterimaPada[$lamaran[$i]['id_kandidat']] = $keputusan[$id];
            }
        }

        $perId = array_column($lowongan, null, 'id_lowongan');
        $hasil = [];

        foreach ($lamaran as $i => $data) {
            $idLowongan = $data['id_lowongan'];
            $batas = $keputusan[$idLowongan];
            $umur = $this->selisihHari($data['tanggal_lamaran'], $this->hariIni);
            $alasan = null;
            $ditolak = null;

            if (isset($diterima[$i])) {
                $status = 'diterima';
            } elseif ($batas <= $this->hariIni || ($umur >= 7 && mt_rand(1, 100) <= 35)) {
                $status = 'ditolak';
                $alasan = $this->pilihBerbobot(self::ALASAN_PENOLAKAN);
                $ditolak = $this->geser($data['tanggal_lamaran'], mt_rand(3, $this->selisihHari($data['tanggal_lamaran'], min($batas, $this->hariIni))));
            } else {
                $status = $umur >= 7 || $perId[$idLowongan]['status_lowongan'] === 'ditutup' ? 'dalam_proses' : 'baru';
            }

            $mulaiKerja = $diterimaPada[$data['id_kandidat']] ?? null;

            if ($status !== 'diterima' && $mulaiKerja !== null && ($ditolak === null || $ditolak > $mulaiKerja)) {
                $status = 'ditolak';
                $alasan = self::ALASAN_DITERIMA_DI_LAIN;
                $ditolak = $mulaiKerja;
            }

            $hasil[] = [
                'id_lamaran' => $i + 1,
                'id_kandidat' => $data['id_kandidat'],
                'id_lowongan' => $idLowongan,
                'sumber_lamaran' => $this->pilihBerbobot(['job_portal' => 50, 'website' => 35, 'referensi' => 15]),
                'status_lamaran' => $status,
                'tanggal_lamaran' => $data['tanggal_lamaran'],
                'tanggal_ditolak' => $ditolak,
                'alasan_penolakan' => $alasan,
            ];
        }

        return $hasil;
    }

    /**
     * Hitung pelanggaran tiap aturan. Semua nilai harus 0.
     *
     * @param  iterable<array<string, mixed>>  $lowongan
     * @param  iterable<array<string, mixed>>  $kandidat
     * @param  iterable<array<string, mixed>>  $lamaran
     * @return array<string, int>
     */
    public function periksa(iterable $lowongan, iterable $kandidat, iterable $lamaran): array
    {
        $salah = array_fill_keys([
            'Status lowongan tidak sesuai tanggalnya',
            'NIK, email, atau telepon kandidat dobel',
            'Lamaran tanpa kandidat atau lowongan',
            'Melamar di luar masa buka lowongan',
            'Melamar ke lowongan draft',
            'Melamar lowongan yang sama dua kali',
            'Tanggal lamaran atau penolakan di masa depan',
            'Data penolakan tidak sesuai status',
            'Ditolak sebelum melamar',
            'Lowongan ditutup masih punya lamaran baru',
            'Diterima melebihi jumlah kursi',
            'Diterima padahal lowongan belum ditutup',
            'Satu orang diterima lebih dari sekali',
            'Masih melamar setelah lamaran yang diterima',
            'Kandidat tanpa lamaran',
        ], 0);
        $perId = [];
        $lamaranTerakhir = [];
        $unik = [];

        foreach ($lowongan as $data) {
            $perId[$data['id_lowongan']] = $data;
            $seharusnya = $data['tanggal_buka'] > $this->hariIni ? 'draft' : ($data['tanggal_tutup'] < $this->hariIni ? 'ditutup' : 'dibuka');
            $salah['Status lowongan tidak sesuai tanggalnya'] += (int) ($data['status_lowongan'] !== $seharusnya || $data['tanggal_tutup'] <= $data['tanggal_buka']);
        }

        foreach ($kandidat as $data) {
            $lamaranTerakhir[$data['id_kandidat']] = '';

            foreach (['nik', 'email', 'telepon'] as $kolom) {
                $salah['NIK, email, atau telepon kandidat dobel'] += (int) isset($unik[$kolom][$data[$kolom]]);
                $unik[$kolom][$data[$kolom]] = true;
            }
        }

        unset($unik);
        $pasangan = [];
        $diterimaOrang = [];
        $diterimaLowongan = [];

        foreach ($lamaran as $data) {
            $orang = $data['id_kandidat'];
            $tujuan = $perId[$data['id_lowongan']] ?? null;

            if ($tujuan === null || ! isset($lamaranTerakhir[$orang])) {
                $salah['Lamaran tanpa kandidat atau lowongan']++;

                continue;
            }

            $melamar = $data['tanggal_lamaran'];
            $ditolak = $data['tanggal_ditolak'];
            $status = $data['status_lamaran'];
            $kunci = $orang.'-'.$data['id_lowongan'];

            $salah['Melamar di luar masa buka lowongan'] += (int) ($melamar < $tujuan['tanggal_buka'] || $melamar > $tujuan['tanggal_tutup']);
            $salah['Melamar ke lowongan draft'] += (int) ($tujuan['status_lowongan'] === 'draft');
            $salah['Melamar lowongan yang sama dua kali'] += (int) isset($pasangan[$kunci]);
            $salah['Tanggal lamaran atau penolakan di masa depan'] += (int) ($melamar > $this->hariIni || ($ditolak !== null && $ditolak > $this->hariIni));
            $salah['Data penolakan tidak sesuai status'] += (int) (($status === 'ditolak') !== ($ditolak !== null) || ($status === 'ditolak') !== ($data['alasan_penolakan'] !== null));
            $salah['Ditolak sebelum melamar'] += (int) ($ditolak !== null && $ditolak < $melamar);
            $salah['Lowongan ditutup masih punya lamaran baru'] += (int) ($status === 'baru' && $tujuan['status_lowongan'] === 'ditutup');

            $pasangan[$kunci] = true;
            $lamaranTerakhir[$orang] = max($lamaranTerakhir[$orang], $melamar);

            if ($status === 'diterima') {
                $salah['Diterima padahal lowongan belum ditutup'] += (int) ($tujuan['status_lowongan'] !== 'ditutup');
                $salah['Satu orang diterima lebih dari sekali'] += (int) isset($diterimaOrang[$orang]);
                $diterimaOrang[$orang] = $melamar;
                $diterimaLowongan[$data['id_lowongan']] = ($diterimaLowongan[$data['id_lowongan']] ?? 0) + 1;
            }
        }

        foreach ($diterimaLowongan as $id => $banyak) {
            $salah['Diterima melebihi jumlah kursi'] += (int) ($banyak > $perId[$id]['jumlah_posisi']);
        }

        foreach ($diterimaOrang as $orang => $tanggal) {
            $salah['Masih melamar setelah lamaran yang diterima'] += (int) ($lamaranTerakhir[$orang] > $tanggal);
        }

        $salah['Kandidat tanpa lamaran'] = count(array_keys($lamaranTerakhir, '', true));

        return $salah;
    }

    /**
     * @param  array<int|string, int>  $bobot
     */
    private function pilihBerbobot(array $bobot): string
    {
        $angka = mt_rand(1, array_sum($bobot));

        foreach ($bobot as $nilai => $berat) {
            $angka -= $berat;

            if ($angka <= 0) {
                break;
            }
        }

        return (string) $nilai;
    }

    private function geser(string $tanggal, int $hari): string
    {
        return gmdate('Y-m-d', $this->detik($tanggal) + $hari * 86_400);
    }

    private function selisihHari(string $awal, string $akhir): int
    {
        return intdiv($this->detik($akhir) - $this->detik($awal), 86_400);
    }

    private function detik(string $tanggal): int
    {
        static $cache = [];

        return $cache[$tanggal] ??= (new DateTimeImmutable($tanggal, new DateTimeZone('UTC')))->getTimestamp();
    }
}
