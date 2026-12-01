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
        Schema::table('development_followup_logs', function (Blueprint $table) {
            // Default 'profiling' -- semua baris lama memang dari tahap itu
            // (tabel ini sebelumnya cuma dipakai buat Profiling).
            $table->string('tahap')->default('profiling')->after('mitra_id');
            $table->string('bukti_chat')->nullable()->after('catatan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('development_followup_logs', function (Blueprint $table) {
            $table->dropColumn(['tahap', 'bukti_chat']);
        });
    }
};
