<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('jadwal_interview', function (Blueprint $table) {
            $table->integer('id_jadwal_interview')->primary();
            $table->integer('id_lamaran')->nullable();
            $table->foreign('id_lamaran')->references('id_lamaran')->on('lamaran');
            $table->integer('id_pewawancara')->nullable();
            $table->foreign('id_pewawancara')->references('id_pengguna')->on('pengguna');
            $table->date('waktu')->nullable();
            $table->string('lokasi_tautan')->nullable();
            $table->string('status_jadwal')->nullable();

        });
    }

    public function down()
    {
        Schema::dropIfExists('jadwal_interview');
    }
};
