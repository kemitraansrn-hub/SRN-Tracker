<?php

namespace App\Http\Controllers;

use App\Models\OmsetParsial;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Omset Parsial per KAE (sejak 2026-12-05) — 1 baris per bulan per KAE.
 * Simpan = update kalau KAE itu sudah punya angka bulan ini, kalau belum
 * bikin baru. Hapus per baris (id), termasuk baris lama tanpa KAE.
 */
class OmsetParsialController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kae_code' => ['required', Rule::in(array_keys(User::kaeNameMap()))],
            'jumlah' => ['required', 'numeric', 'min:0'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'bulan' => ['required', 'integer', 'min:1', 'max:12'],
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
        ], [
            'kae_code.required' => 'Pilih KAE pemilik omset parsial ini.',
        ]);

        OmsetParsial::updateOrCreate(
            ['bulan' => $data['bulan'], 'tahun' => $data['tahun'], 'kae_code' => $data['kae_code']],
            ['jumlah' => $data['jumlah'], 'keterangan' => $data['keterangan'] ?? null, 'updated_by' => $request->user()->id],
        );

        return redirect()->route('dashboard', $request->only(['bulan', 'tahun']))
            ->with('status', 'Omset Parsial '.(User::kaeNameMap()[$data['kae_code']] ?? $data['kae_code']).' berhasil disimpan.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id' => ['required', 'integer', 'exists:omset_parsials,id'],
        ]);

        $parsial = OmsetParsial::findOrFail($data['id']);
        $nama = $parsial->kaeNama();
        $parsial->delete();

        return redirect()->route('dashboard', $request->only(['bulan', 'tahun']))->with('status', 'Omset Parsial '.$nama.' berhasil dihapus.');
    }
}
