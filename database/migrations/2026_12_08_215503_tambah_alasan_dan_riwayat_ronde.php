<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Penyebab rollback sebagai kode (bukan diparse dari teks keterangan)
        Schema::table('transaction_logs', function (Blueprint $table) {
            $table->string('alasan', 32)->nullable()->after('status');
        });

        // Presisi milidetik. Tanpa ini MySQL membulatkan ke detik dan selisih
        // waktu antar fase tidak bisa dipercaya.
        DB::statement('
            ALTER TABLE transaction_logs
                MODIFY waktu_mulai    DATETIME(3) NULL,
                MODIFY waktu_validasi DATETIME(3) NULL,
                MODIFY waktu_selesai  DATETIME(3) NULL
        ');

        // Ringkasan tiap ronde, disimpan sebelum log di-truncate saat reset
        Schema::create('simulation_runs', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 8);
            $table->unsignedSmallInteger('kuota_awal');
            $table->unsignedSmallInteger('n_request');
            $table->dateTime('started_at', 3)->nullable();
            $table->dateTime('ended_at', 3)->nullable();
            $table->json('ringkasan');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulation_runs');

        Schema::table('transaction_logs', function (Blueprint $table) {
            $table->dropColumn('alasan');
        });
    }
};