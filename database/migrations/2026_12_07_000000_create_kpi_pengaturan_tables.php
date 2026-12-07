<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * KPI Tahap 2 (2026-12-07) -- menu "Pengaturan KPI":
     * - kpi_settings: target & bobot per jabatan per indikator PER BULAN.
     *   Bulan tanpa baris memakai baris terakhir sebelumnya (lihat
     *   App\Services\KpiService), jadi cukup diisi saat angkanya berubah.
     * - kpi_manual_values: ACH yang belum ada datanya di sistem (On-Time
     *   Payment Rate, Visit Effectiveness), diisi admin per bulan.
     * - kpi_omset_historis: omset per KAE per bulan untuk tahun yang belum
     *   ada di tabel orders (2025, dari screenshot user) -- dipakai Revenue
     *   Growth YoY. Tahun yang tidak ada di sini dihitung dari orders.
     *
     * Angka awal = Excel "SRN Tracker KPI SMT II 2026_Reseller.xlsx".
     */
    public function up(): void
    {
        Schema::create('kpi_settings', function (Blueprint $table) {
            $table->id();
            $table->string('jabatan', 40);
            $table->string('indikator', 40);
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');
            $table->decimal('target', 18, 2);
            $table->decimal('bobot', 6, 2);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['jabatan', 'indikator', 'tahun', 'bulan'], 'kpi_settings_unik');
        });

        Schema::create('kpi_manual_values', function (Blueprint $table) {
            $table->id();
            $table->string('jabatan', 40);
            $table->string('indikator', 40);
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');
            $table->decimal('nilai', 10, 2);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['jabatan', 'indikator', 'tahun', 'bulan'], 'kpi_manual_values_unik');
        });

        Schema::create('kpi_omset_historis', function (Blueprint $table) {
            $table->id();
            $table->string('kae_code', 20);
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');
            $table->decimal('omset', 18, 2);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['kae_code', 'tahun', 'bulan'], 'kpi_omset_historis_unik');
        });

        $now = now();

        // --- Target & bobot awal (Juli 2026), sesuai Excel ---
        $awal = [
            'manager' => [['revenue_achievement', 5800000000, 35], ['revenue_growth', 5, 5], ['running_agent', 200, 35], ['on_time_payment', 15, 25]],
            'sales_lead' => [['revenue_achievement', 5800000000, 35], ['revenue_growth', 5, 5], ['running_agent', 200, 35], ['on_time_payment', 20, 15], ['visit_effectiveness', 100, 10]],
            'kae_C' => [['revenue_achievement', 2958000000, 35], ['revenue_growth', 5, 5], ['running_agent', 90, 35], ['on_time_payment', 20, 15], ['response_rate', 100, 10]],
            'kae_B' => [['revenue_achievement', 2842000000, 35], ['revenue_growth', 5, 5], ['running_agent', 110, 35], ['on_time_payment', 20, 15], ['response_rate', 100, 10]],
            'partnership_lead' => [['lms_setup', 75, 20], ['ppm_rate', 75, 20], ['revenue_success', 100, 30], ['event_activation', 100, 20], ['pricing_compliance', 85, 10]],
            'kae_development' => [['lms_setup', 75, 25], ['profiling', 75, 25], ['ppm_rate', 75, 25], ['revenue_success', 85, 25]],
        ];
        $rows = [];
        foreach ($awal as $jabatan => $items) {
            foreach ($items as [$indikator, $target, $bobot]) {
                $rows[] = ['jabatan' => $jabatan, 'indikator' => $indikator, 'tahun' => 2026, 'bulan' => 7, 'target' => $target, 'bobot' => $bobot];
            }
        }
        // Perubahan target omset: KAE Agustus 2,9 M; semua November 6 M / 3 M.
        foreach ([['kae_C', 8, 2900000000, 35], ['kae_B', 8, 2900000000, 35],
            ['manager', 11, 6000000000, 35], ['sales_lead', 11, 6000000000, 35],
            ['kae_C', 11, 3000000000, 35], ['kae_B', 11, 3000000000, 35]] as [$jabatan, $bulan, $target, $bobot]) {
            $rows[] = ['jabatan' => $jabatan, 'indikator' => 'revenue_achievement', 'tahun' => 2026, 'bulan' => $bulan, 'target' => $target, 'bobot' => $bobot];
        }
        DB::table('kpi_settings')->insert(array_map(fn ($r) => $r + ['created_at' => $now, 'updated_at' => $now], $rows));

        // --- Isian manual Juli-November 2026 dari Excel (persen) ---
        $manual = [
            ['manager', 'on_time_payment', [10, 11, 11, 10, 9]],
            ['sales_lead', 'on_time_payment', [10, 11, 11, 11, 9]],
            ['sales_lead', 'visit_effectiveness', [100, 100, 100, 100, 100]],
            ['kae_C', 'on_time_payment', [10, 12, 12, 10, 5]],
            ['kae_B', 'on_time_payment', [11, 10, 11, 10, 5]],
            ['partnership_lead', 'event_activation', [75, 75, 75, 100, 100]], // Juli-November (Nov diisi user 2026-12-07)
        ];
        $rows = [];
        foreach ($manual as [$jabatan, $indikator, $nilai]) {
            foreach ($nilai as $i => $n) {
                $rows[] = ['jabatan' => $jabatan, 'indikator' => $indikator, 'tahun' => 2026, 'bulan' => 7 + $i, 'nilai' => $n, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('kpi_manual_values')->insert($rows);

        // --- Omset 2025 per KAE (screenshot user 2026-12-05) ---
        $omset2025 = [
            'B' => [1368550890, 2089579940, 1810391150, 2696285360, 2080493950, 2463609220, 1901761580, 2562759630, 1874704330, 2704600160, 2248307840, 2582440040],
            'C' => [3085142140, 2975036810, 2152388630, 3479592700, 4061256710, 2510523190, 2428354260, 2981292790, 2280503150, 3315922960, 2874546750, 3062402030],
        ];
        $rows = [];
        foreach ($omset2025 as $kae => $nilai) {
            foreach ($nilai as $i => $n) {
                $rows[] = ['kae_code' => $kae, 'tahun' => 2025, 'bulan' => $i + 1, 'omset' => $n, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('kpi_omset_historis')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_omset_historis');
        Schema::dropIfExists('kpi_manual_values');
        Schema::dropIfExists('kpi_settings');
    }
};
