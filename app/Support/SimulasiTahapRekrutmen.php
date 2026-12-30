<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Menurunkan pengguna, tahap seleksi, interview, penilaian, offer, dan log audit
 * dari lowongan dan lamaran yang sudah ada.
 *
 * Tahap: 1 seleksi administrasi, 2 tes kemampuan, 3 interview, 4 penawaran, 5 diterima.
 * Lamaran yang belum melewati tahap 1 tidak punya baris di tahap_seleksi.
 */
class SimulasiTahapRekrutmen
{
    private const RECRUITER_PER_CABANG = 10;

    private const INTERVIEWER_PER_BIDANG = 2;

    private const PENGGUNA_NONAKTIF = 15;

    private const DEPARTEMEN_HR = 'Sumber Daya Manusia';

    private const DEPARTEMEN_KEUANGAN = 'Keuangan';

    private const ALASAN_TAHAP = [
        2 => 'Lolos seleksi administrasi',
        3 => 'Lolos tes kemampuan',
        4 => 'Lolos interview',
        5 => 'Kandidat menerima penawaran',
    ];

    private const CATATAN = [
        'direkomendasikan' => ['Komunikasi baik dan pengalaman sesuai kebutuhan', 'Menguasai bidangnya dan menjawab dengan jelas', 'Motivasi kuat dan cocok dengan tim'],
        'dipertimbangkan' => ['Kemampuan cukup, pengalaman masih terbatas', 'Komunikasi baik, kemampuan teknis perlu ditingkatkan', 'Cukup sesuai, tetapi ada kandidat yang lebih kuat'],
        'tidak_direkomendasikan' => ['Jawaban belum menunjukkan pemahaman bidang', 'Pengalaman tidak sesuai dengan kebutuhan posisi', 'Kurang siap saat interview'],
    ];

    /** @var array<string, list<array<string, mixed>>> */
    private array $hasil = [];

    /** @var list<array{0: string, 1: array<string, mixed>}> */
    private array $log = [];

    public function __construct(private string $hariIni) {}

    /**
     * @param  list<array<string, mixed>>  $lowongan  Baris lowongan beserta nama_posisi, nama_departemen, dan lokasi.
     * @param  list<array<string, mixed>>  $lamaran
     * @param  list<string>  $nama  Nama unik untuk pengguna.
     * @return array<string, list<array<string, mixed>>>
     */
    public function buat(array $lowongan, array $lamaran, array $nama): array
    {
        $this->hasil = array_fill_keys(['cabang', 'departemen', 'posisi', 'pengguna', 'lowongan', 'lamaran', 'tahap_seleksi', 'jadwal_interview', 'penilaian_interview', 'offer', 'log_audit'], []);
        $this->log = [];

        [$idCabang, $idDepartemen, $idPosisi] = $this->buatReferensi($lowongan);
        $petugas = $this->buatPengguna($idCabang, $idDepartemen, $nama);
        $konteks = [];

        foreach ($lowongan as $baris) {
            $konteks[$baris['id_lowongan']] = $this->buatLowongan($baris, $idCabang, $idDepartemen, $idPosisi, $petugas);
        }

        $diterimaPada = [];

        foreach ($lamaran as $baris) {
            if ($baris['alasan_penolakan'] === SimulasiRekrutmen::ALASAN_DITERIMA_DI_LAIN) {
                $diterimaPada[$baris['id_kandidat']] = $baris['tanggal_ditolak'];
            }
        }

        foreach ($lamaran as $baris) {
            $this->prosesLamaran($baris, $konteks[$baris['id_lowongan']], $diterimaPada[$baris['id_kandidat']] ?? null);
        }

        usort($this->log, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        foreach ($this->log as $i => [, $baris]) {
            $this->hasil['log_audit'][] = ['id_log_audit' => $i + 1] + $baris;
        }

        return $this->hasil;
    }

    /**
     * @param  list<array<string, mixed>>  $lowongan
     * @return array{array<string, int>, array<string, int>, array<string, int>}
     */
    private function buatReferensi(array $lowongan): array
    {
        $cabang = array_values(array_unique(array_column($lowongan, 'lokasi')));
        $departemen = array_values(array_unique(array_column($lowongan, 'nama_departemen')));
        $posisi = array_column($lowongan, 'nama_departemen', 'nama_posisi');
        sort($cabang);
        sort($departemen);
        uksort($posisi, fn (string $a, string $b): int => [$posisi[$a], $a] <=> [$posisi[$b], $b]);

        foreach ($cabang as $i => $kota) {
            $this->hasil['cabang'][] = ['id_cabang' => $i + 1, 'nama_cabang' => "Cabang {$kota}", 'lokasi' => $kota];
        }

        foreach ($departemen as $i => $namaDepartemen) {
            $this->hasil['departemen'][] = ['id_departemen' => $i + 1, 'nama_departemen' => $namaDepartemen];
        }

        $idDepartemen = array_column($this->hasil['departemen'], 'id_departemen', 'nama_departemen');

        foreach ($posisi as $namaPosisi => $namaDepartemen) {
            $this->hasil['posisi'][] = [
                'id_posisi' => count($this->hasil['posisi']) + 1,
                'nama_posisi' => $namaPosisi,
                'id_departemen' => $idDepartemen[$namaDepartemen],
            ];
        }

        return [
            array_column($this->hasil['cabang'], 'id_cabang', 'lokasi'),
            $idDepartemen,
            array_column($this->hasil['posisi'], 'id_posisi', 'nama_posisi'),
        ];
    }

    /**
     * @param  array<string, int>  $idCabang
     * @param  array<string, int>  $idDepartemen
     * @param  list<string>  $nama
     * @return array{admin: array<int, array<int, int>>, interviewer: array<int, array<int, list<int>>>, recruiter: array<int, list<int>>, keuangan: int}
     */
    private function buatPengguna(array $idCabang, array $idDepartemen, array $nama): array
    {
        $petugas = ['keuangan' => $idDepartemen[self::DEPARTEMEN_KEUANGAN]];
        $tambah = function (string $peran, int $cabang, int $departemen, string $status = 'aktif') use (&$nama): int {
            $orang = array_shift($nama) ?? throw new InvalidArgumentException('Nama pengguna tidak cukup.');
            $akun = trim(preg_replace('/[^a-z]+/', '.', strtolower($orang)), '.');
            $id = count($this->hasil['pengguna']) + 1;
            $this->hasil['pengguna'][] = [
                'id_pengguna' => $id,
                'nama' => $orang,
                'email' => $akun.'@hris.example.com',
                'akun' => $akun,
                'peran' => $peran,
                'status_akun' => $status,
                'id_cabang' => $cabang,
                'id_departemen' => $departemen,
            ];

            return $id;
        };

        foreach ($idCabang as $cabang) {
            foreach ($idDepartemen as $departemen) {
                $petugas['admin'][$cabang][$departemen] = $tambah('admin', $cabang, $departemen);

                for ($i = 0; $i < self::INTERVIEWER_PER_BIDANG; $i++) {
                    $petugas['interviewer'][$cabang][$departemen][] = $tambah('interviewer', $cabang, $departemen);
                }
            }

            for ($i = 0; $i < self::RECRUITER_PER_CABANG; $i++) {
                $petugas['recruiter'][$cabang][] = $tambah('recruiter', $cabang, $idDepartemen[self::DEPARTEMEN_HR]);
            }
        }

        for ($i = 0; $i < self::PENGGUNA_NONAKTIF; $i++) {
            $tambah('interviewer', $idCabang[array_rand($idCabang)], $idDepartemen[array_rand($idDepartemen)], 'nonaktif');
        }

        return $petugas;
    }

    /**
     * @param  array<string, mixed>  $baris
     * @param  array<string, int>  $idCabang
     * @param  array<string, int>  $idDepartemen
     * @param  array<string, int>  $idPosisi
     * @param  array<string, mixed>  $petugas
     * @return array<string, mixed>
     */
    private function buatLowongan(array $baris, array $idCabang, array $idDepartemen, array $idPosisi, array $petugas): array
    {
        $id = $baris['id_lowongan'];
        $cabang = $idCabang[$baris['lokasi']];
        $departemen = $idDepartemen[$baris['nama_departemen']];
        $recruiter = $petugas['recruiter'][$cabang][array_rand($petugas['recruiter'][$cabang])];
        $pengaju = $petugas['admin'][$cabang][$departemen];
        $judul = "{$baris['nama_posisi']} di Cabang {$baris['lokasi']}";

        $this->hasil['lowongan'][] = [
            'id_lowongan' => $id,
            'id_posisi' => $idPosisi[$baris['nama_posisi']],
            'id_departemen' => $departemen,
            'id_cabang' => $cabang,
            'jumlah_posisi' => $baris['jumlah_posisi'],
            'status_lowongan' => $baris['status_lowongan'],
            'tanggal_buka' => $baris['tanggal_buka'],
            'tanggal_tutup' => $baris['tanggal_tutup'],
            'id_pengaju' => $pengaju,
            'id_pembuka' => $baris['status_lowongan'] === 'draft' ? null : $recruiter,
            'version' => $baris['version'],
        ];

        $diajukan = min($this->hariIni, $this->geser($baris['tanggal_buka'], -mt_rand(3, 14)));
        $this->catat($diajukan, 'lowongan', $pengaju, null, 'draft', "Lowongan #{$id} {$judul} diajukan", 'buat');

        if ($baris['status_lowongan'] !== 'draft') {
            $this->catat($baris['tanggal_buka'], 'lowongan', $recruiter, 'draft', 'dibuka', "Lowongan #{$id} {$judul} mulai menerima lamaran", 'ubah');
        }

        if ($baris['status_lowongan'] === 'ditutup') {
            $this->catat($this->geser($baris['tanggal_tutup'], 1), 'lowongan', $recruiter, 'dibuka', 'ditutup', "Masa pendaftaran lowongan #{$id} berakhir", 'ubah');
        }

        return [
            'judul' => $judul,
            'lokasi' => $baris['lokasi'],
            'tanggal_tutup' => $baris['tanggal_tutup'],
            'recruiter' => $recruiter,
            'interviewer' => $petugas['interviewer'][$cabang][$departemen],
            'penyetuju' => $pengaju,
            'pengonfirmasi' => $petugas['admin'][$cabang][$petugas['keuangan']],
        ];
    }

    /**
     * @param  array<string, mixed>  $baris
     * @param  array<string, mixed>  $konteks
     */
    private function prosesLamaran(array $baris, array $konteks, ?string $diterimaPada): void
    {
        $id = $baris['id_lamaran'];
        $mulai = $baris['tanggal_lamaran'];
        $recruiter = $konteks['recruiter'];
        $idTahap = null;

        if ($baris['status_lamaran'] === 'diterima') {
            $akhir = $diterimaPada ?? $this->acakTanggal(
                $this->geser($konteks['tanggal_tutup'], 7),
                min($this->geser($konteks['tanggal_tutup'], 30), $this->hariIni),
            );
            [$tes, $lolosTes, $interview, $susun, $kirim] = $this->hariKerja($mulai, $this->geser($akhir, -1), 5);
            $this->pindahTahap($id, 2, $recruiter, $tes);
            $this->pindahTahap($id, 3, $recruiter, $lolosTes);
            $this->buatInterview($id, $konteks, $interview, 'selesai', mt_rand(75, 96), $lolosTes);
            $this->pindahTahap($id, 4, $recruiter, $susun);
            $idTahap = $this->pindahTahap($id, 5, $recruiter, $akhir);
            $this->buatOffer($id, $konteks, $susun, $kirim, $akhir);
            $this->catat($akhir, 'lamaran', $recruiter, 'dalam_proses', 'diterima', "Lamaran #{$id} diterima untuk {$konteks['judul']}", 'ubah');
        } elseif ($baris['alasan_penolakan'] === 'Tidak lolos tes kemampuan') {
            [$tes] = $this->hariKerja($mulai, $this->geser($baris['tanggal_ditolak'], -1), 1);
            $idTahap = $this->pindahTahap($id, 2, $recruiter, $tes);
        } elseif ($baris['alasan_penolakan'] === 'Tidak lolos tahap wawancara') {
            [$tes, $lolosTes, $interview] = $this->hariKerja($mulai, $baris['tanggal_ditolak'], 3);
            $this->pindahTahap($id, 2, $recruiter, $tes);
            $idTahap = $this->pindahTahap($id, 3, $recruiter, $lolosTes);
            $this->buatInterview($id, $konteks, $interview, 'selesai', mt_rand(42, 72), $lolosTes);
            $this->catat($baris['tanggal_ditolak'], 'lamaran', $recruiter, 'dalam_proses', 'ditolak', "Lamaran #{$id} tidak lolos tahap wawancara", 'ubah');
        } elseif ($baris['status_lamaran'] === 'dalam_proses' && $mulai < $this->geser($this->hariIni, -4)) {
            $idTahap = $this->prosesBerjalan($id, $mulai, $konteks);
        }

        $this->hasil['lamaran'][] = ['id_recruiter' => $recruiter, 'id_tahap_saat_ini' => $idTahap] + $baris;
    }

    /**
     * @param  array<string, mixed>  $konteks
     */
    private function prosesBerjalan(int $id, string $mulai, array $konteks): ?int
    {
        $tahap = mt_rand(1, 3);

        if ($tahap === 1) {
            return null;
        }

        [$tes, $lolosTes, $interview] = $this->hariKerja($mulai, $this->geser($this->hariIni, -1), 3);
        $idTahap = $this->pindahTahap($id, 2, $konteks['recruiter'], $tes);

        if ($tahap === 2) {
            return $idTahap;
        }

        $idTahap = $this->pindahTahap($id, 3, $konteks['recruiter'], $lolosTes);

        if (mt_rand(0, 1) === 0) {
            $this->buatInterview($id, $konteks, $interview, 'selesai', mt_rand(60, 90), $lolosTes);
        } else {
            [$terjadwal] = $this->hariKerja($this->hariIni, $this->geser($this->hariIni, 12), 1);
            $this->buatInterview($id, $konteks, $terjadwal, 'terjadwal', null, $lolosTes);
        }

        return $idTahap;
    }

    private function pindahTahap(int $idLamaran, int $tahap, int $pelaku, string $tanggal): int
    {
        $id = count($this->hasil['tahap_seleksi']) + 1;
        $this->hasil['tahap_seleksi'][] = [
            'id_tahap' => $id,
            'id_lamaran' => $idLamaran,
            'tahap_lama' => $tahap - 1,
            'tahap_baru' => $tahap,
            'id_pelaku' => $pelaku,
            // Jam makin siang di tiap tahap, supaya urutannya benar walau terjadi di hari yang sama.
            'waktu' => sprintf('%s %02d:%02d:00', $tanggal, 6 + $tahap, mt_rand(0, 59)),
            'alasan_perubahan' => self::ALASAN_TAHAP[$tahap],
        ];

        return $id;
    }

    /**
     * @param  array<string, mixed>  $konteks
     */
    private function buatInterview(int $idLamaran, array $konteks, string $tanggal, string $status, ?int $skor, string $palingAwal): void
    {
        $pewawancara = $konteks['interviewer'][array_rand($konteks['interviewer'])];
        $batal = $this->geser($tanggal, -mt_rand(2, 5));

        if (mt_rand(1, 100) <= 4 && $batal >= $palingAwal && $batal < $this->hariIni && ! $this->hariMinggu($batal)) {
            $this->tambahJadwal($idLamaran, $pewawancara, $batal, $konteks, 'dibatalkan');
            $this->catat($batal, 'jadwal_interview', $konteks['recruiter'], 'terjadwal', 'dibatalkan', "Interview lamaran #{$idLamaran} dijadwalkan ulang", 'ubah');
        }

        $idJadwal = $this->tambahJadwal($idLamaran, $pewawancara, $tanggal, $konteks, $status);

        if ($skor === null) {
            return;
        }

        $rekomendasi = self::rekomendasi($skor);
        $this->hasil['penilaian_interview'][] = [
            'id_penilaian_interview' => count($this->hasil['penilaian_interview']) + 1,
            'id_jadwal_interview' => $idJadwal,
            'id_penilai' => $pewawancara,
            'skor' => $skor,
            'rekomendasi' => $rekomendasi,
            'catatan' => self::CATATAN[$rekomendasi][array_rand(self::CATATAN[$rekomendasi])],
        ];
    }

    /**
     * @param  array<string, mixed>  $konteks
     */
    private function tambahJadwal(int $idLamaran, int $pewawancara, string $tanggal, array $konteks, string $status): int
    {
        $id = count($this->hasil['jadwal_interview']) + 1;
        $this->hasil['jadwal_interview'][] = [
            'id_jadwal_interview' => $id,
            'id_lamaran' => $idLamaran,
            'id_pewawancara' => $pewawancara,
            'waktu' => $tanggal,
            'lokasi_tautan' => mt_rand(1, 100) <= 60 ? "Kantor Cabang {$konteks['lokasi']}" : "https://meet.example.com/interview-{$id}",
            'status_jadwal' => $status,
        ];

        return $id;
    }

    /**
     * @param  array<string, mixed>  $konteks
     */
    private function buatOffer(int $idLamaran, array $konteks, string $susun, string $kirim, string $respons): void
    {
        $id = count($this->hasil['offer']) + 1;
        $gaji = number_format(mt_rand(11, 24) * 500_000, 0, ',', '.');
        $this->hasil['offer'][] = [
            'id_offer' => $id,
            'id_lamaran' => $idLamaran,
            'rincian_offer' => "{$konteks['judul']}, gaji Rp{$gaji} per bulan, masa percobaan 3 bulan",
            'id_recruiter' => $konteks['recruiter'],
            'id_pengonfirmasi' => $konteks['pengonfirmasi'],
            'id_penyetuju' => $konteks['penyetuju'],
            'hasil_verifikasi_anggaran' => 'disetujui',
            'tanggal_penyusun' => $susun,
            'tanggal_pengirim' => $kirim,
            'tanggal_respons' => $respons,
        ];
        $this->catat($susun, 'offer', $konteks['recruiter'], null, 'disusun', "Offer #{$id} disusun untuk lamaran #{$idLamaran}", 'buat');
    }

    private function catat(string $tanggal, string $objek, int $pelaku, ?string $lama, string $baru, string $alasan, string $jenis): void
    {
        $this->log[] = [$tanggal, [
            'objek' => $objek,
            'id_pelaku' => $pelaku,
            'status_lama' => $lama,
            'status_baru' => $baru,
            'alasan' => $alasan,
            'jenis_perubahan' => $jenis,
        ]];
    }

    private static function rekomendasi(int $skor): string
    {
        return $skor >= 75 ? 'direkomendasikan' : ($skor >= 60 ? 'dipertimbangkan' : 'tidak_direkomendasikan');
    }

    /**
     * Hitung pelanggaran tiap aturan. Semua nilai harus 0.
     *
     * @param  array<string, list<array<string, mixed>>>  $data
     * @return array<string, int>
     */
    public function periksa(array $data): array
    {
        $salah = array_fill_keys([
            'Petugas lowongan tidak sesuai cabang atau perannya',
            'Recruiter lamaran berbeda dengan recruiter lowongan',
            'Urutan tahap meloncat atau mundur',
            'Waktu tahap di luar masa proses',
            'Tahap terakhir tidak sesuai status lamaran',
            'Interview tanpa lolos tes',
            'Interview di hari Minggu',
            'Status interview tidak sesuai tanggalnya',
            'Pewawancara dari cabang atau departemen lain',
            'Interview selesai tanpa tepat satu penilaian',
            'Skor tidak sesuai rekomendasi',
            'Lamaran diterima tanpa tepat satu offer',
            'Offer untuk lamaran yang tidak diterima',
            'Urutan tanggal offer salah',
        ], 0);
        $pengguna = array_column($data['pengguna'], null, 'id_pengguna');
        $lowongan = array_column($data['lowongan'], null, 'id_lowongan');
        $tahap = [];
        $jadwal = [];
        $offer = [];
        $penilaian = [];

        foreach ($data['tahap_seleksi'] as $baris) {
            $tahap[$baris['id_lamaran']][] = $baris;
        }

        foreach ($data['jadwal_interview'] as $baris) {
            $jadwal[$baris['id_lamaran']][] = $baris;
        }

        foreach ($data['offer'] as $baris) {
            $offer[$baris['id_lamaran']][] = $baris;
        }

        foreach ($data['penilaian_interview'] as $baris) {
            $penilaian[$baris['id_jadwal_interview']][] = $baris;
            $salah['Skor tidak sesuai rekomendasi'] += (int) ($baris['rekomendasi'] !== self::rekomendasi($baris['skor']));
        }

        foreach ($lowongan as $baris) {
            $pengaju = $pengguna[$baris['id_pengaju']] ?? null;
            $pembuka = $pengguna[$baris['id_pembuka']] ?? null;
            $cocok = $pengaju !== null && $pengaju['peran'] === 'admin' && $pengaju['id_cabang'] === $baris['id_cabang'] && $pengaju['id_departemen'] === $baris['id_departemen'];
            $cocok = $cocok && ($baris['status_lowongan'] === 'draft'
                ? $pembuka === null
                : $pembuka !== null && $pembuka['peran'] === 'recruiter' && $pembuka['id_cabang'] === $baris['id_cabang']);
            $salah['Petugas lowongan tidak sesuai cabang atau perannya'] += (int) ! $cocok;
        }

        foreach ($data['lamaran'] as $baris) {
            $id = $baris['id_lamaran'];
            $tujuan = $lowongan[$baris['id_lowongan']];
            $riwayat = $tahap[$id] ?? [];
            $akhir = $baris['tanggal_ditolak'] ?? $this->hariIni;
            $salah['Recruiter lamaran berbeda dengan recruiter lowongan'] += (int) ($baris['id_recruiter'] !== $tujuan['id_pembuka']);
            $sebelum = 1;
            $waktu = $baris['tanggal_lamaran'];

            foreach ($riwayat as $langkah) {
                $salah['Urutan tahap meloncat atau mundur'] += (int) ($langkah['tahap_lama'] !== $sebelum || $langkah['tahap_baru'] !== $sebelum + 1);
                $salah['Waktu tahap di luar masa proses'] += (int) ($langkah['waktu'] < $waktu || substr($langkah['waktu'], 0, 10) > $akhir);
                $sebelum = $langkah['tahap_baru'];
                $waktu = $langkah['waktu'];
            }

            $diterima = $baris['status_lamaran'] === 'diterima';
            $salah['Tahap terakhir tidak sesuai status lamaran'] += (int) (
                ($riwayat === [] ? null : end($riwayat)['id_tahap']) !== $baris['id_tahap_saat_ini']
                || $diterima !== ($sebelum === 5)
                || ($baris['status_lamaran'] === 'baru' && $sebelum !== 1)
            );

            foreach ($jadwal[$id] ?? [] as $interview) {
                $pewawancara = $pengguna[$interview['id_pewawancara']];
                $lolosTes = isset($riwayat[1]) ? substr($riwayat[1]['waktu'], 0, 10) : null;
                $salah['Interview tanpa lolos tes'] += (int) ($lolosTes === null || $interview['waktu'] < $lolosTes || ($interview['status_jadwal'] === 'selesai' && $interview['waktu'] > $akhir));
                $salah['Interview di hari Minggu'] += (int) $this->hariMinggu($interview['waktu']);
                $salah['Status interview tidak sesuai tanggalnya'] += (int) (($interview['status_jadwal'] === 'terjadwal') !== ($interview['waktu'] > $this->hariIni));
                $salah['Pewawancara dari cabang atau departemen lain'] += (int) ($pewawancara['peran'] !== 'interviewer' || $pewawancara['id_cabang'] !== $tujuan['id_cabang'] || $pewawancara['id_departemen'] !== $tujuan['id_departemen']);
                $nilai = $penilaian[$interview['id_jadwal_interview']] ?? [];
                $salah['Interview selesai tanpa tepat satu penilaian'] += (int) (count($nilai) !== (int) ($interview['status_jadwal'] === 'selesai') || ($nilai !== [] && $nilai[0]['id_penilai'] !== $interview['id_pewawancara']));
            }

            $tawaran = $offer[$id] ?? [];
            $salah['Lamaran diterima tanpa tepat satu offer'] += (int) ($diterima && count($tawaran) !== 1);
            $salah['Offer untuk lamaran yang tidak diterima'] += (int) (! $diterima && $tawaran !== []);

            foreach ($tawaran as $surat) {
                $interviewSelesai = max(array_column($jadwal[$id] ?? [], 'waktu') ?: ['9999-12-31']);
                $urut = [$interviewSelesai, $surat['tanggal_penyusun'], $surat['tanggal_pengirim'], $surat['tanggal_respons'], $this->hariIni];
                $terurut = $urut;
                sort($terurut);
                $salah['Urutan tanggal offer salah'] += (int) ($urut !== $terurut);
            }
        }

        return $salah;
    }

    /**
     * Ambil beberapa hari kerja berurutan setelah $mulai sampai $akhir, tanpa hari Minggu.
     * Kalau harinya tidak cukup, beberapa proses terjadi di hari yang sama.
     *
     * @return list<string>
     */
    private function hariKerja(string $mulai, string $akhir, int $banyak): array
    {
        $hari = [];

        for ($tanggal = $this->geser($mulai, 1); $tanggal <= $akhir; $tanggal = $this->geser($tanggal, 1)) {
            if (! $this->hariMinggu($tanggal)) {
                $hari[] = $tanggal;
            }
        }

        if ($hari === []) {
            throw new InvalidArgumentException("Tidak ada hari kerja antara {$mulai} dan {$akhir}.");
        }

        shuffle($hari);
        $pilihan = array_slice($hari, 0, $banyak);

        while (count($pilihan) < $banyak) {
            $pilihan[] = $hari[array_rand($hari)];
        }

        sort($pilihan);

        return $pilihan;
    }

    private function acakTanggal(string $awal, string $akhir): string
    {
        return $this->geser($awal, mt_rand(0, intdiv($this->detik($akhir) - $this->detik($awal), 86_400)));
    }

    private function hariMinggu(string $tanggal): bool
    {
        return gmdate('w', $this->detik($tanggal)) === '0';
    }

    private function geser(string $tanggal, int $hari): string
    {
        return gmdate('Y-m-d', $this->detik($tanggal) + $hari * 86_400);
    }

    private function detik(string $tanggal): int
    {
        static $cache = [];

        return $cache[$tanggal] ??= (new DateTimeImmutable($tanggal, new DateTimeZone('UTC')))->getTimestamp();
    }
}
