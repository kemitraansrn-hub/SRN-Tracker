<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Omset Parsial per KAE (2026-12-05) -- dulu 1 angka per bulan (total
     * perusahaan), sekarang 1 baris per bulan PER KAE, biar bisa ikut
     * dihitung ke KPI Revenue masing-masing KAE. Baris lama (kae_code NULL)
     * tetap ada dan tampil "Belum dibagi ke KAE" sampai admin memecahnya.
     */
    public function up(): void
    {
        Schema::table('omset_parsials', function (Blueprint $table) {
            $table->string('kae_code', 20)->nullable()->after('tahun');
        });

        Schema::table('omset_parsials', function (Blueprint $table) {
            $table->dropUnique(['bulan', 'tahun']);
            $table->unique(['bulan', 'tahun', 'kae_code'], 'omset_parsials_bulan_tahun_kae_unique');
        });
    }

    public function down(): void
    {
        Schema::table('omset_parsials', function (Blueprint $table) {
            $table->dropUnique('omset_parsials_bulan_tahun_kae_unique');
            $table->unique(['bulan', 'tahun']);
        });

        Schema::table('omset_parsials', function (Blueprint $table) {
            $table->dropColumn('kae_code');
        });
    }
};
