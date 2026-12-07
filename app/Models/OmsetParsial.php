<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Angka manual "omset yang belum masuk database karena masih parsial" —
 * diinput/diedit HANYA lewat card Dashboard "MTD vs Bulan Lalu" (total
 * real + parsial), ikut ditampilkan read-only di Forecast > "Best
 * Estimate vs Target Perusahaan" dan API Power BI (total per bulan).
 *
 * Sejak 2026-12-05 dicatat PER KAE (kae_code, unique bulan+tahun+kae_code)
 * biar bisa ikut KPI Revenue masing-masing KAE. Baris lama tanpa KAE
 * (kae_code NULL) tetap dihitung ke total perusahaan, tampil "Belum
 * dibagi ke KAE" sampai admin hapus & masukkan ulang per KAE. Hapus
 * barisnya begitu order aslinya sudah masuk sistem, biar gak dobel.
 */
#[Fillable(['bulan', 'tahun', 'kae_code', 'jumlah', 'keterangan', 'updated_by'])]
class OmsetParsial extends Model
{
    /** @return Collection<int, self> semua baris parsial 1 bulan, urut KAE (yang belum dibagi paling bawah). */
    public static function periode(int $bulan, int $tahun): Collection
    {
        return static::query()->where('bulan', $bulan)->where('tahun', $tahun)
            ->orderByRaw('kae_code IS NULL')->orderBy('kae_code')
            ->get();
    }

    /** Total parsial 1 bulan (semua KAE + yang belum dibagi). */
    public static function totalPeriode(int $bulan, int $tahun): float
    {
        return (float) static::query()->where('bulan', $bulan)->where('tahun', $tahun)->sum('jumlah');
    }

    /** Nama KAE buat tampilan, atau "Belum dibagi ke KAE" untuk baris lama. */
    public function kaeNama(): string
    {
        if (! $this->kae_code) {
            return 'Belum dibagi ke KAE';
        }

        return User::kaeNameMap()[$this->kae_code] ?? $this->kae_code;
    }
}
