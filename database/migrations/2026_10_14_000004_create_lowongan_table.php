<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('lowongan', function (Blueprint $table) {
            $table->integer('id_lowongan')->primary();
            $table->integer('id_posisi')->nullable();
            $table->foreign('id_posisi')->references('id_posisi')->on('posisi');
            $table->integer('id_departemen')->nullable();
            $table->foreign('id_departemen')->references('id_departemen')->on('departemen');
            $table->integer('id_cabang')->nullable();
            $table->foreign('id_cabang')->references('id_cabang')->on('cabang');
            $table->integer('jumlah_posisi');
            $table->string('status_lowongan');
            $table->date('tanggal_buka');
            $table->date('tanggal_tutup');
            $table->integer('id_pengaju')->nullable();
            $table->foreign('id_pengaju')->references('id_pengguna')->on('pengguna');
            $table->integer('id_pembuka')->nullable();
            $table->foreign('id_pembuka')->references('id_pengguna')->on('pengguna');

        });
    }

    public function down()
    {
        Schema::dropIfExists('lowongan');
    }
};
