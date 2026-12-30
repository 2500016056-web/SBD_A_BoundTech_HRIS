<?php

namespace Tests\Unit;

use App\Support\SimulasiRekrutmen;
use App\Support\SimulasiTahapRekrutmen;
use PHPUnit\Framework\TestCase;

class SimulasiTahapRekrutmenTest extends TestCase
{
    private const HARI_INI = '2026-12-16';

    private SimulasiTahapRekrutmen $simulasi;

    protected function setUp(): void
    {
        parent::setUp();

        mt_srand(1);
        $this->simulasi = new SimulasiTahapRekrutmen(self::HARI_INI);
    }

    public function test_tabel_turunan_memenuhi_semua_aturan(): void
    {
        $data = $this->buatData();
        $status = array_count_values(array_column($data['lamaran'], 'status_lamaran'));

        $this->assertSame([], array_filter($this->simulasi->periksa($data)));
        $this->assertCount(5_000, $data['lamaran']);
        $this->assertCount($status['diterima'], $data['offer']);
        $this->assertEqualsCanonicalizing(
            ['selesai', 'terjadwal', 'dibatalkan'],
            array_values(array_unique(array_column($data['jadwal_interview'], 'status_jadwal'))),
        );
    }

    public function test_pemeriksa_menemukan_offer_untuk_lamaran_yang_ditolak(): void
    {
        $data = $this->buatData();
        $ditolak = array_search('ditolak', array_column($data['lamaran'], 'status_lamaran'), true);
        $data['offer'][0]['id_lamaran'] = $data['lamaran'][$ditolak]['id_lamaran'];

        $pelanggaran = $this->simulasi->periksa($data);

        $this->assertSame(1, $pelanggaran['Offer untuk lamaran yang tidak diterima']);
        $this->assertSame(1, $pelanggaran['Lamaran diterima tanpa tepat satu offer']);
    }

    public function test_pemeriksa_menemukan_tahap_yang_meloncat(): void
    {
        $data = $this->buatData();
        $data['tahap_seleksi'][0]['tahap_lama'] = 3;

        $this->assertSame(1, $this->simulasi->periksa($data)['Urutan tahap meloncat atau mundur']);
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function buatData(): array
    {
        $orang = array_map(fn (int $id): array => ['id_kandidat' => $id, 'nama' => 'Budi Santoso'], range(1, 2_000));
        $inti = (new SimulasiRekrutmen(self::HARI_INI))->buat($orang, 200, 5_000);
        $lowongan = array_map(fn (array $baris): array => $baris + ['lokasi' => $baris['kota'], 'version' => 1], $inti['lowongan']);
        $nama = array_map(fn (int $i): string => 'Pegawai '.strtr((string) $i, '0123456789', 'abcdefghij'), range(1, 400));

        return $this->simulasi->buat($lowongan, $inti['lamaran'], $nama);
    }
}
