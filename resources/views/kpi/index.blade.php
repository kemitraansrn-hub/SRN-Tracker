@extends('layouts.app')

@php
    $namaBulan = \App\Http\Controllers\KpiController::NAMA_BULAN;
    $fmt = fn ($v, $satuan) => \App\Http\Controllers\KpiController::formatNilai($v, $satuan);
    $bulanNama = $namaBulan[$bulan];
@endphp

@section('content')
    <style>
        .kpi-q table { font-size: 12px; }
        .kpi-q th, .kpi-q td { white-space: nowrap; padding: 6px 10px; }
        .kpi-q .grp-start { border-top: 1px solid var(--line); }
        .kpi-q .sub { color: var(--ink-muted); font-size: 11px; }
        .kpi-q .avg { background: var(--surface-alt); }
        .kpi-q .berjalan { color: var(--ink-faint); font-weight: 400; font-size: 10.5px; }
    </style>

    <div class="topbar" style="display:flex; justify-content:space-between; align-items:flex-start; gap:16px; margin-bottom:22px; flex-wrap:wrap;">
        <div>
            <h1 class="display" style="font-size:24px;">KPI</h1>
            <div style="color:var(--ink-muted); font-size:13px; margin-top:4px;">
                Scorecard per kuartal &mdash; Q{{ $kuartal }} {{ $tahun }}
            </div>
        </div>
        <div style="display:flex; align-items:flex-end; gap:10px; flex-wrap:wrap;">
            <form method="GET" action="{{ route('kpi.index') }}" class="field-row" style="align-items:flex-end;">
                <div class="field" style="margin-bottom:0;">
                    <label>Kuartal</label>
                    <select class="select-pill" name="kuartal" onchange="this.form.submit()">
                        @foreach ([1 => 'Q1 (Jan–Mar)', 2 => 'Q2 (Apr–Jun)', 3 => 'Q3 (Jul–Sep)', 4 => 'Q4 (Okt–Des)'] as $q => $label)
                            <option value="{{ $q }}" {{ $kuartal === $q ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field" style="margin-bottom:0;">
                    <label>Tahun</label>
                    <select class="select-pill" name="tahun" onchange="this.form.submit()">
                        @for ($y = now()->year + 1; $y >= now()->year - 3; $y--)
                            <option value="{{ $y }}" {{ $tahun === $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endfor
                    </select>
                </div>
            </form>
            @if (auth()->user()->hasAdminAccess())
                <a href="{{ route('kpi.pengaturan') }}" class="btn btn-primary" style="width:auto; display:inline-flex; align-items:center; gap:6px;">Pengaturan KPI</a>
            @endif
        </div>
    </div>

    <div style="font-size:11.5px; color:var(--ink-muted); margin:-10px 0 18px;">
        KPI = (ACH &divide; Target) &times; Bobot, maks. sebesar bobot dan minimal 0. On-Time Payment Rate makin kecil makin bagus: (Target &divide; ACH) &times; Bobot.
        Rata-rata kuartal: Revenue Achievement = total omset &divide; total target, indikator lain = rata-rata. Bulan berjalan belum ikut rata-rata.
    </div>

    @foreach ($scorecards as $jabatan => $sc)
        <section style="margin-bottom:32px;">
            <div style="display:flex; justify-content:space-between; align-items:flex-end; gap:12px; flex-wrap:wrap; margin-bottom:10px;">
                <h2 style="font-size:17px; font-weight:700; margin:0;">KPI {{ $sc['nama'] }}</h2>
                <a href="{{ route('kpi.export', ['jabatan' => $jabatan, 'kuartal' => $kuartal, 'tahun' => $tahun]) }}" class="btn" style="width:auto; display:inline-flex; align-items:center; gap:6px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v13.5"/><path d="M7 12l5 5 5-5" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 20h16" stroke-linecap="round"/></svg>
                    Download Excel
                </a>
            </div>

            <section class="card table-card kpi-q" style="padding:0;">
                <div class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Indikator</th>
                                <th style="text-align:right;">Bobot</th>
                                <th></th>
                                @foreach ($sc['bulan'] as $b)
                                    <th style="text-align:right;">{{ $namaBulan[$b] }} @if ($sc['berjalan'] === $b)<span class="berjalan">(berjalan)</span>@endif</th>
                                @endforeach
                                <th class="avg" style="text-align:right;">Rata-rata Q{{ $kuartal }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sc['rows'] as $r)
                                @foreach (['target' => 'Target', 'ach' => 'ACH', 'kpi' => 'KPI'] as $field => $judul)
                                    <tr class="{{ $field === 'target' ? 'grp-start' : '' }}">
                                        @if ($field === 'target')
                                            <td rowspan="3" style="vertical-align:top;">
                                                <div style="font-weight:600;">{{ $r['label'] }}</div>
                                                <div class="sub">{{ $r['hint'] }}</div>
                                            </td>
                                            <td rowspan="3" class="tnum" style="text-align:right; vertical-align:top;">{{ rtrim(rtrim(number_format($r['sel']['avg']['bobot'], 2), '0'), '.') }}%</td>
                                        @endif
                                        <td class="sub">{{ $judul }}</td>
                                        @foreach ([...$sc['bulan'], 'avg'] as $b)
                                            @php $c = $r['sel'][$b]; @endphp
                                            <td class="tnum {{ $b === 'avg' ? 'avg' : '' }}" style="text-align:right; {{ $field === 'kpi' ? 'font-weight:600;' : '' }}"
                                                @if ($field === 'ach' && $c['detail']) title="{{ $c['detail'] }}" @endif>
                                                @if ($field === 'kpi')
                                                    {{ $c['ach'] === null ? '—' : number_format($c['kpi'], 2).'%' }}
                                                @elseif ($field === 'ach' && $c['ach'] !== null)
                                                    @php $ok = $c['kpi'] >= $c['bobot'] - 0.001; @endphp
                                                    <span class="chip {{ $ok ? 'chip-good' : 'chip-critical' }}">{{ $fmt($c['ach'], $r['satuan']) }}</span>
                                                @else
                                                    {{ $fmt($c[$field], $r['satuan']) }}
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                            <tr class="grp-start">
                                <td colspan="3" style="text-align:right; font-weight:700;">Total KPI</td>
                                @foreach ([...$sc['bulan'], 'avg'] as $b)
                                    <td class="tnum {{ $b === 'avg' ? 'avg' : '' }}" style="text-align:right; font-weight:800; font-size:13px;">{{ number_format($sc['total'][$b], 2) }}%</td>
                                @endforeach
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </section>
    @endforeach

    {{-- ===================== KPI Partnership Compliance ===================== --}}
    <section style="margin-bottom:36px;">
        <div style="display:flex; justify-content:space-between; align-items:flex-end; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
            <div>
                <h2 style="font-size:17px; font-weight:700; margin:0;">KPI Partnership Compliance</h2>
                <div style="color:var(--ink-muted); font-size:12.5px; margin-top:4px;">
                    Scorecard bulanan tim Compliance &mdash; {{ $bulanNama }} {{ $tahunPc }} ({{ $totalKasus }} kasus tercatat)
                </div>
            </div>
            <div style="display:flex; align-items:flex-end; gap:10px; flex-wrap:wrap;">
            <form method="GET" action="{{ route('kpi.index') }}" class="field-row" style="align-items:flex-end;">
                <input type="hidden" name="kuartal" value="{{ $kuartal }}">
                <input type="hidden" name="tahun" value="{{ $tahun }}">
                <div class="field" style="margin-bottom:0;">
                    <label>Bulan</label>
                    <select class="select-pill" name="bulan" onchange="this.form.submit()">
                        @foreach (array_slice($namaBulan, 1, null, true) as $i => $nama)
                            <option value="{{ $i }}" {{ $bulan === $i ? 'selected' : '' }}>{{ $nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field" style="margin-bottom:0;">
                    <label>Tahun</label>
                    <select class="select-pill" name="tahun_pc" onchange="this.form.submit()">
                        @for ($y = now()->year + 1; $y >= now()->year - 3; $y--)
                            <option value="{{ $y }}" {{ $tahunPc === $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endfor
                    </select>
                </div>
            </form>
            <a href="{{ route('kpi-partnership-compliance.export', ['bulan' => $bulan, 'tahun' => $tahunPc]) }}" class="btn" style="width:auto; display:inline-flex; align-items:center; gap:6px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v13.5"/><path d="M7 12l5 5 5-5" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 20h16" stroke-linecap="round"/></svg>
                Download Excel
            </a>
            </div>
        </div>

        @if ($totalKasus === 0)
            <div class="alert-error" style="background:var(--surface-alt); color:var(--ink-muted);">
                Belum ada kasus Tracking CP yang tercatat di {{ $bulanNama }} {{ $tahunPc }} — Realisasi belum bisa dihitung.
            </div>
        @endif

        <section class="card table-card" style="padding:0;">
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Indikator</th>
                            <th style="text-align:right;">Target</th>
                            <th style="text-align:right;">ACH</th>
                            <th style="text-align:right;">Bobot</th>
                            <th style="text-align:right;">KPI</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($kpis as $kpi)
                            <tr>
                                <td style="white-space:normal; max-width:520px;">
                                    <div style="font-weight:600;">{{ $kpi['nama'] }}</div>
                                    <div style="font-size:11.5px; color:var(--ink-muted);">{{ $kpi['keterangan'] }}</div>
                                </td>
                                <td class="tnum" style="text-align:right;">{{ $kpi['target_label'] }}</td>
                                <td class="tnum" style="text-align:right;">
                                    @if ($kpi['realisasi'] === null)
                                        <span style="color:var(--ink-faint);">—</span>
                                    @else
                                        <span class="chip {{ $kpi['tercapai'] ? 'chip-good' : 'chip-critical' }}">{{ number_format($kpi['realisasi'], 2) }}%</span>
                                    @endif
                                </td>
                                <td class="tnum" style="text-align:right;">{{ number_format($kpi['bobot'], 0) }}%</td>
                                <td class="tnum" style="text-align:right; font-weight:600;">{{ number_format($kpi['kpi'], 2) }}%</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td colspan="4" style="text-align:right; font-weight:700;">Total KPI</td>
                            <td class="tnum" style="text-align:right; font-weight:800; font-size:14px;">{{ number_format(collect($kpis)->sum('kpi'), 2) }}%</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </section>
@endsection
