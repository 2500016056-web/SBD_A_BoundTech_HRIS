<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('pengguna', function (Blueprint $table) {
            $table->integer('id_pengguna')->primary();
            $table->string('nama');
            $table->string('email')->unique();
            $table->string('akun')->unique();
            $table->string('peran');
            $table->string('status_akun');
            $table->integer('id_cabang')->nullable();
            $table->foreign('id_cabang')->references('id_cabang')->on('cabang');
            $table->integer('id_departemen')->nullable();
            $table->foreign('id_departemen')->references('id_departemen')->on('departemen');

        });
    }

    public function down()
    {
        Schema::dropIfExists('pengguna');
    }
};
