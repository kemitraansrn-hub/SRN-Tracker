@extends('layouts.app')

@php
    $bulanNama = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'][$bulan];
@endphp

@section('content')
    <div class="topbar" style="display:flex; justify-content:space-between; align-items:flex-start; gap:16px; margin-bottom:22px; flex-wrap:wrap;">
        <div>
            <h1 class="display" style="font-size:24px;">KPI</h1>
            <div style="color:var(--ink-muted); font-size:13px; margin-top:4px;">
                Scorecard bulanan tiap tim &mdash; {{ $bulanNama }} {{ $tahun }}
            </div>
        </div>
        @include('partials.bulan-tahun-filter', ['action' => route('kpi.index'), 'bulan' => $bulan, 'tahun' => $tahun, 'isBulanIni' => $isBulanIni, 'resetAction' => route('kpi.index')])
    </div>

    {{-- ===================== KPI Kae Development ===================== --}}
    <section style="margin-bottom:36px;">
        <div style="display:flex; justify-content:space-between; align-items:flex-end; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
            <div>
                <h2 style="font-size:17px; font-weight:700; margin:0;">KPI Kae Development</h2>
                <div style="color:var(--ink-muted); font-size:12.5px; margin-top:4px;">
                    Dari funnel Growth Specialist (mitra di luar Pareto &amp; RTP). LMS, Profiling &amp; Tracking Performance = kondisi terkini; Revenue = Komit Tracker {{ $bulanNama }} {{ $tahun }}.
                </div>
            </div>
            <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap;">
                <div style="font-size:11.5px; color:var(--ink-muted);">KPI = (ACH &divide; Target) &times; Bobot, maks. sebesar bobot</div>
                <a href="{{ route('kpi.kae-development.export', ['bulan' => $bulan, 'tahun' => $tahun]) }}" class="btn" style="width:auto; display:inline-flex; align-items:center; gap:6px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v13.5"/><path d="M7 12l5 5 5-5" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 20h16" stroke-linecap="round"/></svg>
                    Download Excel
                </a>
            </div>
        </div>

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
                        @foreach ($kpiKaeDev as $k)
                            <tr>
                                <td style="white-space:normal;">
                                    <div style="font-weight:600;">{{ $k['label'] }}</div>
                                    <div style="font-size:11.5px; color:var(--ink-muted);">{{ $k['hint'] }}</div>
                                </td>
                                <td class="tnum" style="text-align:right;">{{ number_format($k['target'], 0) }}%</td>
                                <td class="tnum" style="text-align:right;">
                                    <span class="chip {{ $k['ach'] >= $k['target'] ? 'chip-good' : 'chip-critical' }}">{{ number_format($k['ach'], 2) }}%</span>
                                </td>
                                <td class="tnum" style="text-align:right;">{{ number_format($k['bobot'], 0) }}%</td>
                                <td class="tnum" style="text-align:right; font-weight:600;">{{ number_format($k['kpi'], 2) }}%</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td colspan="4" style="text-align:right; font-weight:700;">Total KPI</td>
                            <td class="tnum" style="text-align:right; font-weight:800; font-size:14px;">{{ number_format($kpiKaeDevTotal, 2) }}%</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </section>

    {{-- ===================== KPI Partnership Compliance ===================== --}}
    <section style="margin-bottom:36px;">
        <div style="display:flex; justify-content:space-between; align-items:flex-end; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
            <div>
                <h2 style="font-size:17px; font-weight:700; margin:0;">KPI Partnership Compliance</h2>
                <div style="color:var(--ink-muted); font-size:12.5px; margin-top:4px;">
                    Scorecard tim Compliance &mdash; {{ $bulanNama }} {{ $tahun }} ({{ $totalKasus }} kasus tercatat)
                </div>
            </div>
            <a href="{{ route('kpi-partnership-compliance.export', ['bulan' => $bulan, 'tahun' => $tahun]) }}" class="btn" style="width:auto; display:inline-flex; align-items:center; gap:6px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v13.5"/><path d="M7 12l5 5 5-5" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 20h16" stroke-linecap="round"/></svg>
                Download Excel
            </a>
        </div>

        @if ($totalKasus === 0)
            <div class="alert-error" style="background:var(--surface-alt); color:var(--ink-muted);">
                Belum ada kasus Tracking CP yang tercatat di {{ $bulanNama }} {{ $tahun }} — Realisasi belum bisa dihitung.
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
