@extends('layouts.app')

@php
    $namaBulan = \App\Http\Controllers\KpiController::NAMA_BULAN;
    $satuanLabel = ['rupiah' => 'Rp', 'angka' => 'mitra', 'persen' => '%', 'skala' => 'skala 1-5'];
@endphp

@section('content')
    <style>
        .kpi-set table { font-size: 12.5px; }
        .kpi-set th, .kpi-set td { white-space: nowrap; padding: 6px 10px; vertical-align: middle; }
        .kpi-set input[type=number] { width: 100%; min-width: 90px; padding: 6px 8px; font-size: 12.5px; text-align: right; }
        .kpi-set input.lebar { min-width: 160px; }
        .kpi-set .sub { color: var(--ink-muted); font-size: 11px; }
    </style>

    <div class="topbar" style="display:flex; justify-content:space-between; align-items:flex-start; gap:16px; margin-bottom:18px; flex-wrap:wrap;">
        <div>
            <a href="{{ route('kpi.index') }}" style="font-size:12.5px; color:var(--ink-muted); text-decoration:none;">&larr; Kembali ke KPI</a>
            <h1 class="display" style="font-size:24px; margin-top:4px;">Pengaturan KPI</h1>
            <div style="color:var(--ink-muted); font-size:13px; margin-top:4px; max-width:720px;">
                Target, bobot, dan isian manual untuk <strong>{{ $namaBulan[$bulan] }} {{ $tahun }}</strong>.
                Bulan yang belum pernah disimpan otomatis memakai angka bulan sebelumnya. Menyimpan bulan ini tidak mengubah bulan-bulan yang sudah lewat.
            </div>
        </div>
        @include('partials.bulan-tahun-filter', ['action' => route('kpi.pengaturan'), 'bulan' => $bulan, 'tahun' => $tahun, 'isBulanIni' => $isBulanIni, 'resetAction' => route('kpi.pengaturan')])
    </div>

    @if (session('status'))
        <div class="alert-success" style="margin-bottom:16px;">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert-error" style="margin-bottom:16px;">Ada isian yang belum benar: {{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('kpi.pengaturan.simpan') }}">
        @csrf
        <input type="hidden" name="bulan" value="{{ $bulan }}">
        <input type="hidden" name="tahun" value="{{ $tahun }}">

        @foreach ($definisi as $jabatan => $d)
            @php $totalBobot = collect($pengaturan[$jabatan])->sum(fn ($p) => $p[1]); @endphp
            <section style="margin-bottom:24px;">
                <div style="display:flex; align-items:baseline; gap:12px; margin-bottom:8px;">
                    <h2 style="font-size:16px; font-weight:700; margin:0;">{{ $d['nama'] }}</h2>
                    <span class="chip {{ abs($totalBobot - 100) < 0.01 ? 'chip-good' : 'chip-critical' }}" data-total-bobot="{{ $jabatan }}">Total bobot {{ rtrim(rtrim(number_format($totalBobot, 2), '0'), '.') }}%</span>
                </div>
                <section class="card table-card kpi-set" style="padding:0;">
                    <div class="table-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Indikator</th>
                                    <th style="text-align:right;">Target</th>
                                    <th style="text-align:right;">Bobot (%)</th>
                                    <th style="text-align:right;">ACH manual {{ $namaBulan[$bulan] }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($d['indikator'] as $key => $ind)
                                    @php [$target, $bobot] = $pengaturan[$jabatan][$key]; @endphp
                                    <tr>
                                        <td>
                                            <div style="font-weight:600;">{{ $ind['label'] }}</div>
                                            <div class="sub">{{ $ind['hint'] }}</div>
                                        </td>
                                        <td style="text-align:right;">
                                            <input type="number" step="any" min="0" class="{{ $ind['satuan'] === 'rupiah' ? 'lebar' : '' }}"
                                                name="target[{{ $jabatan }}][{{ $key }}]" value="{{ old("target.$jabatan.$key", $target + 0) }}" required>
                                            <div class="sub">{{ $satuanLabel[$ind['satuan']] }}</div>
                                        </td>
                                        <td style="text-align:right;">
                                            <input type="number" step="any" min="0" max="100" data-bobot="{{ $jabatan }}"
                                                name="bobot[{{ $jabatan }}][{{ $key }}]" value="{{ old("bobot.$jabatan.$key", $bobot + 0) }}" required>
                                        </td>
                                        <td style="text-align:right;">
                                            @if ($ind['manual'] ?? false)
                                                <input type="number" step="any" min="0" max="1000" placeholder="belum diisi"
                                                    name="manual[{{ $jabatan }}][{{ $key }}]" value="{{ old("manual.$jabatan.$key", isset($manual[$jabatan][$key]) ? $manual[$jabatan][$key] + 0 : '') }}">
                                                <div class="sub">{{ $satuanLabel[$ind['satuan']] }}</div>
                                            @else
                                                <span class="sub">otomatis</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
        @endforeach

        <div style="position:sticky; bottom:0; padding:12px 0; background:var(--bg, #fff); display:flex; gap:12px; align-items:center; border-top:1px solid var(--line); margin-bottom:36px;">
            <button type="submit" class="btn btn-primary" style="width:auto;">Simpan Pengaturan {{ $namaBulan[$bulan] }} {{ $tahun }}</button>
            <span class="sub" style="font-size:12px; color:var(--ink-muted);">Kosongkan ACH manual kalau belum ada angkanya.</span>
        </div>
    </form>

    {{-- ===================== Omset tahun lalu per KAE ===================== --}}
    <section style="margin-bottom:36px;">
        <div style="display:flex; justify-content:space-between; align-items:flex-end; gap:12px; flex-wrap:wrap; margin-bottom:8px;">
            <div>
                <h2 style="font-size:16px; font-weight:700; margin:0;">Omset per KAE (untuk Revenue Growth)</h2>
                <div style="color:var(--ink-muted); font-size:12.5px; margin-top:4px; max-width:720px;">
                    Revenue Growth membandingkan omset dengan bulan yang sama tahun lalu. Isi di sini untuk tahun yang datanya belum ada di sistem (2025).
                    Tahun yang dikosongkan semua akan dihitung otomatis dari data order.
                </div>
            </div>
            <form method="GET" action="{{ route('kpi.pengaturan') }}" class="field-row" style="align-items:flex-end;">
                <input type="hidden" name="bulan" value="{{ $bulan }}">
                <input type="hidden" name="tahun" value="{{ $tahun }}">
                <div class="field" style="margin-bottom:0;">
                    <label>Tahun omset</label>
                    <select class="select-pill" name="tahun_historis" onchange="this.form.submit()">
                        @for ($y = now()->year; $y >= now()->year - 4; $y--)
                            <option value="{{ $y }}" {{ $tahunHistoris === $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endfor
                    </select>
                </div>
            </form>
        </div>

        <form method="POST" action="{{ route('kpi.pengaturan.omset-historis') }}">
            @csrf
            <input type="hidden" name="bulan" value="{{ $bulan }}">
            <input type="hidden" name="tahun" value="{{ $tahun }}">
            <input type="hidden" name="tahun_historis" value="{{ $tahunHistoris }}">
            <section class="card table-card kpi-set" style="padding:0;">
                <div class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Bulan {{ $tahunHistoris }}</th>
                                @foreach ($kaeList as $kode => $nama)
                                    <th style="text-align:right;">{{ $nama }} (Rp)</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @for ($b = 1; $b <= 12; $b++)
                                <tr>
                                    <td>{{ $namaBulan[$b] }}</td>
                                    @foreach ($kaeList as $kode => $nama)
                                        <td style="text-align:right;">
                                            <input type="number" step="any" min="0" class="lebar" placeholder="dari data order"
                                                name="omset[{{ $kode }}][{{ $b }}]" value="{{ isset($historis[$kode.'|'.$b]) ? $historis[$kode.'|'.$b] + 0 : '' }}">
                                        </td>
                                    @endforeach
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                </div>
            </section>
            <div style="margin-top:12px;">
                <button type="submit" class="btn btn-primary" style="width:auto;">Simpan Omset {{ $tahunHistoris }}</button>
            </div>
        </form>
    </section>

    <script>
        // Total bobot per jabatan ikut berubah saat diketik (harus 100%).
        document.querySelectorAll('input[data-bobot]').forEach(function (el) {
            el.addEventListener('input', function () {
                const jab = el.dataset.bobot;
                let total = 0;
                document.querySelectorAll('input[data-bobot="' + jab + '"]').forEach(function (i) { total += parseFloat(i.value) || 0; });
                const chip = document.querySelector('[data-total-bobot="' + jab + '"]');
                chip.textContent = 'Total bobot ' + (Math.round(total * 100) / 100) + '%';
                chip.className = 'chip ' + (Math.abs(total - 100) < 0.01 ? 'chip-good' : 'chip-critical');
            });
        });
    </script>
@endsection
