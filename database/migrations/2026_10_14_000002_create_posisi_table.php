<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('posisi', function (Blueprint $table) {
            $table->integer('id_posisi')->primary();
            $table->string('nama_posisi');
            $table->integer('id_departemen')->nullable();
            $table->foreign('id_departemen')->references('id_departemen')->on('departemen');

        });
    }

    public function down()
    {
        Schema::dropIfExists('posisi');
    }
};
