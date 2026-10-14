<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('offer', function (Blueprint $table) {
            $table->integer('id_offer')->primary();
            $table->integer('id_lamaran')->nullable();
            $table->foreign('id_lamaran')->references('id_lamaran')->on('lamaran');
            $table->string('rincian_offer')->nullable();
            $table->integer('id_recruiter')->nullable();
            $table->foreign('id_recruiter')->references('id_pengguna')->on('pengguna');
            $table->integer('id_pengonfirmasi')->nullable();
            $table->foreign('id_pengonfirmasi')->references('id_pengguna')->on('pengguna');
            $table->integer('id_penyetuju')->nullable();
            $table->foreign('id_penyetuju')->references('id_pengguna')->on('pengguna');
            $table->string('hasil_verifikasi_anggaran')->nullable();
            $table->date('tanggal_penyusun')->nullable();
            $table->date('tanggal_pengirim')->nullable();
            $table->date('tanggal_respons')->nullable();

        });
    }

    public function down()
    {
        Schema::dropIfExists('offer');
    }
};
