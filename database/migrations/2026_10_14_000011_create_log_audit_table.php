<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('log_audit', function (Blueprint $table) {
            $table->integer('id_log_audit')->primary();
            $table->string('objek')->nullable();
            $table->integer('id_pelaku')->nullable();
            $table->foreign('id_pelaku')->references('id_pengguna')->on('pengguna');
            $table->string('status_lama')->nullable();
            $table->string('status_baru')->nullable();
            $table->text('alasan')->nullable();
            $table->string('jenis_perubahan')->nullable();

        });
    }

    public function down()
    {
        Schema::dropIfExists('log_audit');
    }
};
