<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('kandidat', function (Blueprint $table) {
            $table->integer('id_kandidat')->primary();
            $table->string('nama');
            $table->string('nik')->unique();
            $table->string('email')->unique();
            $table->string('telepon');
            $table->timestamp('tanggal_anonimisasi')->nullable();

        });
    }

    public function down()
    {
        Schema::dropIfExists('kandidat');
    }
};
