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
        Schema::table('ar_receivables', function (Blueprint $table) {
            $table->unsignedTinyInteger('tambahan_tempo_hari')->nullable()->after('jatuh_tempo_hari');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ar_receivables', function (Blueprint $table) {
            $table->dropColumn('tambahan_tempo_hari');
        });
    }
};
