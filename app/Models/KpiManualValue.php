<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * ACH KPI yang diisi manual per bulan (belum ada datanya di sistem), dalam persen.
 */
#[Fillable(['jabatan', 'indikator', 'tahun', 'bulan', 'nilai', 'updated_by'])]
class KpiManualValue extends Model
{
    protected $table = 'kpi_manual_values';
}
