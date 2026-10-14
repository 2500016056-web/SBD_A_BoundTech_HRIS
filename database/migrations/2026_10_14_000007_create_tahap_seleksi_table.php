<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('tahap_seleksi', function (Blueprint $table) {
            $table->integer('id_tahap')->primary();
            $table->integer('id_lamaran')->nullable();
            $table->foreign('id_lamaran')->references('id_lamaran')->on('lamaran');
            $table->integer('tahap_lama')->nullable();
            $table->integer('tahap_baru')->nullable();
            $table->integer('id_pelaku')->nullable();
            $table->foreign('id_pelaku')->references('id_pengguna')->on('pengguna');
            $table->timestamp('waktu')->nullable();
            $table->text('alasan_perubahan')->nullable();

        });

        Schema::table('lamaran', function (Blueprint $table) {
            $table->foreign('id_tahap_saat_ini')->references('id_tahap')->on('tahap_seleksi');
        });
    }

    public function down()
    {
        Schema::table('lamaran', function (Blueprint $table) {
            $table->dropForeign(['id_tahap_saat_ini']);
        });

        Schema::dropIfExists('tahap_seleksi');
    }
};
