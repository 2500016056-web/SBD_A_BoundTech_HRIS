<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {

    public function up()
    {
        Schema::create('departemen', function (Blueprint $table) {
            $table->integer('id_departemen')->primary();
            $table->string('nama_departemen');

        });
    }

    public function down()
    {
        Schema::dropIfExists('departemen');
    }
};
