<?php

namespace Tests\Unit;

use App\Support\DokumenKandidat;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;
use PHPUnit\Framework\TestCase;

class DokumenKandidatTest extends TestCase
{
    public function test_lamaran_disusun_urut_tanggal_dan_diterima_di_terisi(): void
    {
        $dokumen = DokumenKandidat::dariBaris([
            $this->baris(['id_lamaran' => 20, 'tanggal_lamaran' => '2025-10-25', 'status_lamaran' => 'diterima', 'nama_posisi' => 'Admin Penjualan']),
            $this->baris(['id_lamaran' => 10, 'tanggal_lamaran' => '2025-07-21', 'status_lamaran' => 'ditolak', 'tanggal_ditolak' => '2025-07-29', 'alasan_penolakan' => 'Tidak lolos tahap wawancara']),
        ]);

        $this->assertSame(55, $dokumen['_id']);
        $this->assertSame(2, $dokumen['jumlah_lamaran']);
        $this->assertSame([10, 20], array_column($dokumen['lamaran'], 'id_lamaran'));
        $this->assertSame('Tidak lolos tahap wawancara', $dokumen['lamaran'][0]['penolakan']['alasan']);
        $this->assertNull($dokumen['lamaran'][1]['penolakan']);
        $this->assertSame('Admin Penjualan', $dokumen['diterima_di']['posisi']);
        $this->assertInstanceOf(UTCDateTime::class, $dokumen['lamaran'][0]['tanggal_lamaran']);
        $this->assertSame('2025-07-21', $dokumen['lamaran'][0]['tanggal_lamaran']->toDateTime()->format('Y-m-d'));
    }

    public function test_kandidat_tanpa_lamaran_punya_array_kosong(): void
    {
        $dokumen = DokumenKandidat::dariBaris([$this->baris(['id_lamaran' => null])]);

        $this->assertSame(0, $dokumen['jumlah_lamaran']);
        $this->assertSame([], $dokumen['lamaran']);
        $this->assertNull($dokumen['diterima_di']);
    }

    public function test_menolak_baris_dari_kandidat_berbeda(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DokumenKandidat::dariBaris([$this->baris(), $this->baris(['id_kandidat' => 56])]);
    }

    /**
     * @param  array<string, mixed>  $ubah
     * @return array<string, mixed>
     */
    private function baris(array $ubah = []): array
    {
        return $ubah + [
            'id_kandidat' => 55, 'nama' => 'Maria Yuliarti', 'nik' => '3174017012897238',
            'email' => 'maria.yuliarti@example.com', 'telepon' => '089607073879',
            'id_lamaran' => 1, 'tanggal_lamaran' => '2025-10-25', 'sumber_lamaran' => 'website',
            'status_lamaran' => 'dalam_proses', 'tanggal_ditolak' => null, 'alasan_penolakan' => null,
            'id_lowongan' => 812, 'jumlah_posisi' => 2, 'status_lowongan' => 'ditutup',
            'tanggal_buka' => '2025-10-01', 'tanggal_tutup' => '2025-10-26',
            'nama_posisi' => 'Staf Operasional', 'nama_departemen' => 'Penjualan', 'nama_cabang' => 'Cabang Jakarta',
        ];
    }
}
