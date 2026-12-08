<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transaction_logs', function (Blueprint $table) {
            $table->id();
            $table->string('nama_pelamar');
            $table->enum('mode', ['2PL', 'OCC']);
            $table->dateTime('waktu_mulai', 3);
            $table->dateTime('waktu_validasi', 3)->nullable();
            $table->dateTime('waktu_selesai', 3)->nullable();
            $table->enum('status', ['Waiting', 'Committed', 'Rolled Back'])->default('Waiting');
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_logs');
    }
};