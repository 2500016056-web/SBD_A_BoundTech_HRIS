<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_populates_every_hr_table_to_100000_rows(): void
    {
        $this->seed();

        $hrTables = [
            'cabang',
            'departemen',
            'posisi',
            'pengguna',
            'lowongan',
            'kandidat',
            'lamaran',
            'tahap_seleksi',
            'jadwal_interview',
            'penilaian_interview',
            'offer',
            'log_audit',
        ];

        foreach ($hrTables as $table) {
            $this->assertDatabaseCount($table, 100_000);
        }

        $this->assertDatabaseCount('users', 0);

        $kandidat = DB::table('kandidat')->where('id_kandidat', 1)->first();
        $this->assertNotNull($kandidat);
        $this->assertNotEmpty($kandidat->nama);
        $this->assertNotEmpty($kandidat->nik);
        $this->assertNotEmpty($kandidat->email);
        $this->assertNotEmpty($kandidat->telepon);
        $pengguna = DB::table('pengguna')->where('id_pengguna', 1)->first();
        $this->assertNotNull($pengguna);
        $this->assertNotEmpty($pengguna->nama);
        $this->assertNotEmpty($pengguna->email);
        $this->assertNotEmpty($pengguna->akun);

        DB::table('log_audit')->where('id_log_audit', 1)->delete();
        $this->seed();

        foreach ($hrTables as $table) {
            $this->assertDatabaseCount($table, 100_000);
        }
    }
}
