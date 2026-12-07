<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Target & bobot KPI per jabatan per indikator per bulan (KPI Tahap 2). Bulan tanpa baris memakai baris terakhir sebelumnya -- lihat AppServicesKpiService.
 */
#[Fillable(['jabatan', 'indikator', 'tahun', 'bulan', 'target', 'bobot', 'updated_by'])]
class KpiSetting extends Model
{
    protected $table = 'kpi_settings';
}
