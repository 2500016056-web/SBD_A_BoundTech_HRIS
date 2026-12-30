<?php

namespace Tests\Unit;

use App\Support\SimulasiRekrutmen;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SimulasiRekrutmenTest extends TestCase
{
    private SimulasiRekrutmen $simulasi;

    protected function setUp(): void
    {
        parent::setUp();

        mt_srand(1);
        $this->simulasi = new SimulasiRekrutmen('2026-12-16');
    }

    public function test_data_yang_dibuat_memenuhi_jumlah_dan_semua_aturan(): void
    {
        $data = $this->buatData();

        $this->assertCount(200, $data['lowongan']);
        $this->assertCount(2_000, $data['kandidat']);
        $this->assertCount(5_000, $data['lamaran']);
        $this->assertSame([], array_filter($this->simulasi->periksa(...$data)));
        $this->assertEqualsCanonicalizing(
            ['baru', 'dalam_proses', 'diterima', 'ditolak'],
            array_values(array_unique(array_column($data['lamaran'], 'status_lamaran'))),
        );
    }

    public function test_pemeriksa_menemukan_lamaran_dobel_dan_tanggal_di_luar_masa_buka(): void
    {
        $data = $this->buatData();
        $data['lamaran'][] = $data['lamaran'][0];
        $data['lamaran'][1]['tanggal_lamaran'] = '2020-01-01';

        $pelanggaran = $this->simulasi->periksa(...$data);

        $this->assertSame(1, $pelanggaran['Melamar lowongan yang sama dua kali']);
        $this->assertSame(1, $pelanggaran['Melamar di luar masa buka lowongan']);
    }

    public function test_pemeriksa_menemukan_penerimaan_melebihi_kursi(): void
    {
        $data = $this->buatData();
        $diterima = array_search('diterima', array_column($data['lamaran'], 'status_lamaran'), true);
        $idLowongan = $data['lamaran'][$diterima]['id_lowongan'];
        $data['lowongan'][$idLowongan - 1]['jumlah_posisi'] = 0;

        $this->assertSame(1, $this->simulasi->periksa(...$data)['Diterima melebihi jumlah kursi']);
    }

    public function test_menolak_jumlah_lamaran_yang_kurang_dari_jumlah_kandidat(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->simulasi->buat([['id_kandidat' => 1, 'nama' => 'Budi Santoso'], ['id_kandidat' => 2, 'nama' => 'Siti Aminah']], 10, 1);
    }

    /**
     * @return array{lowongan: list<array<string, mixed>>, kandidat: list<array<string, mixed>>, lamaran: list<array<string, mixed>>}
     */
    private function buatData(): array
    {
        $orang = array_map(fn (int $id): array => ['id_kandidat' => $id, 'nama' => 'Budi Santoso'], range(1, 2_000));

        return $this->simulasi->buat($orang, 200, 5_000);
    }
}
