<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('cabang', function (Blueprint $table) {
            $table->integer('id_cabang')->primary();
            $table->string('nama_cabang');
            $table->string('lokasi');

        });
    }

    public function down()
    {
        Schema::dropIfExists('cabang');
    }
};
