<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Omset per KAE per bulan untuk tahun yang belum ada di orders (2025), dipakai Revenue Growth YoY.
 */
#[Fillable(['kae_code', 'tahun', 'bulan', 'omset', 'updated_by'])]
class KpiOmsetHistoris extends Model
{
    protected $table = 'kpi_omset_historis';
}
