<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('penilaian_interview', function (Blueprint $table) {
            $table->integer('id_penilaian_interview')->primary();
            $table->integer('id_jadwal_interview')->nullable();
            $table->foreign('id_jadwal_interview')->references('id_jadwal_interview')->on('jadwal_interview');
            $table->integer('id_penilai')->nullable();
            $table->foreign('id_penilai')->references('id_pengguna')->on('pengguna');
            $table->integer('skor')->nullable();
            $table->string('rekomendasi')->nullable();
            $table->text('catatan')->nullable();

        });
    }

    public function down()
    {
        Schema::dropIfExists('penilaian_interview');
    }
};
