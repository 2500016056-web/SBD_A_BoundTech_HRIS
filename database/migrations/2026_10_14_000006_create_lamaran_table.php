<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('lamaran', function (Blueprint $table) {
            $table->integer('id_lamaran')->primary();
            $table->integer('id_kandidat')->nullable();
            $table->foreign('id_kandidat')->references('id_kandidat')->on('kandidat');
            $table->integer('id_lowongan')->nullable();
            $table->foreign('id_lowongan')->references('id_lowongan')->on('lowongan');
            $table->integer('id_recruiter')->nullable();
            $table->foreign('id_recruiter')->references('id_pengguna')->on('pengguna');
            $table->string('sumber_lamaran');
            $table->integer('id_tahap_saat_ini')->nullable();
            $table->string('status_lamaran');
            $table->text('alasan_penolakan')->nullable();
            $table->date('tanggal_lamaran');
            $table->date('tanggal_ditolak')->nullable();

        });
    }

    public function down()
    {
        Schema::dropIfExists('lamaran');
    }
};
