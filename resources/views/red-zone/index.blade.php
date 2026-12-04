@extends('layouts.app')

@php
    $kotakFu = function ($lastLog) {
        if (! $lastLog) {
            return '<span style="color:var(--ink-faint);">—</span>';
        }
        $tanggal = $lastLog->tanggal_fu->format('d/m/Y');
        $alasan = $lastLog->alasan_kendala ? e($lastLog->alasan_kendala).' — ' : '';
        $catatan = $lastLog->catatan ? nl2br(e($lastLog->catatan)) : '<span style="color:var(--ink-faint);">(gak ada catatan)</span>';
        $bukti = $lastLog->bukti_chat
            ? ' &middot; <a href="'.e($lastLog->buktiChatUrl()).'" target="_blank" rel="noopener" style="font-size:11.5px; font-weight:600; color:var(--accent-ink); text-decoration:none; white-space:nowrap;">&#128206; Lihat bukti chat</a>'
            : '';

        return '<div style="font-size:12.5px; max-width:360px; line-height:1.4;">'
            .'<span style="color:var(--ink-muted); font-size:11px;">'.$tanggal.'</span> — '
            .$alasan.$catatan.$bukti.'</div>';
    };
@endphp

@section('content')
    <h1 class="display" style="font-size:24px; margin-bottom:4px;">Red Zone</h1>
    <div class="card-hint" style="margin-bottom:20px;">Mitra yang dipindahkan ke Red Zone (otomatis setelah FU 3, atau manual lewat tombol) dari tiap tahap funnel Growth Specialist.</div>

    @if (session('status'))
        <div class="alert-success">{{ session('status') }}</div>
    @endif

    <section class="card table-card" style="padding:0; margin-bottom:20px;">
        <div class="card-head" style="padding:18px 20px 0; margin-bottom:12px;">
            <div class="card-title">Profiling</div>
            <div class="card-hint">{{ $profiling->count() }} mitra</div>
        </div>
        <div class="table-scroll" style="max-height:none; overflow-y:visible;">
            <table>
                <thead>
                    <tr><th>Kode Mitra</th><th>Nama Mitra</th><th>KAE</th><th>Follow Up Terakhir</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($profiling as $r)
                        <tr>
                            <td style="font-size:12px;">{{ $r->mitra->kode_mitra }}</td>
                            <td style="font-weight:600;"><a href="{{ route('mitra.show', $r->mitra) }}" style="color:var(--ink); text-decoration:none;">{{ $r->mitra->nama }}</a></td>
                            <td>{{ $r->kae ?? '—' }}</td>
                            <td>{!! $kotakFu($r->lastLog) !!}</td>
                            <td style="white-space:nowrap;">@include('red-zone._pulihkan', ['mitra' => $r->mitra, 'tahap' => 'profiling'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="color:var(--ink-muted);">Belum ada mitra Red Zone di tahap Profiling.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card table-card" style="padding:0; margin-bottom:20px;">
        <div class="card-head" style="padding:18px 20px 0; margin-bottom:12px;">
            <div class="card-title">Set Up LMS</div>
            <div class="card-hint">{{ $setUpLms->count() }} mitra</div>
        </div>
        <div class="table-scroll" style="max-height:none; overflow-y:visible;">
            <table>
                <thead>
                    <tr><th>Kode Mitra</th><th>Nama Mitra</th><th>KAE</th><th>Berhenti di Langkah</th><th>Follow Up Terakhir</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($setUpLms as $r)
                        <tr>
                            <td style="font-size:12px;">{{ $r->mitra->kode_mitra }}</td>
                            <td style="font-weight:600;"><a href="{{ route('mitra.show', $r->mitra) }}" style="color:var(--ink); text-decoration:none;">{{ $r->mitra->nama }}</a></td>
                            <td>{{ $r->kae ?? '—' }}</td>
                            <td>
                                @forelse ($r->langkahBerhenti as $lb)
                                    <div><span class="chip chip-neutral" style="margin-bottom:2px;">{{ $lb['platform'] }}: langkah {{ $lb['selesai'] }} dari {{ $lb['total'] }}</span></div>
                                @empty
                                    <span style="color:var(--ink-faint);">—</span>
                                @endforelse
                            </td>
                            <td>{!! $kotakFu($r->lastLog) !!}</td>
                            <td style="white-space:nowrap;">@include('red-zone._pulihkan', ['mitra' => $r->mitra, 'tahap' => 'set_up_lms'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="color:var(--ink-muted);">Belum ada mitra Red Zone di tahap Set Up LMS.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card table-card" style="padding:0; margin-bottom:20px;">
        <div class="card-head" style="padding:18px 20px 0; margin-bottom:12px;">
            <div class="card-title">Tracking Performance</div>
            <div class="card-hint">{{ $trackingPerformance->count() }} mitra</div>
        </div>
        <div class="table-scroll" style="max-height:none; overflow-y:visible;">
            <table>
                <thead>
                    <tr><th>Kode Mitra</th><th>Nama Mitra</th><th>KAE</th><th>Follow Up Terakhir</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($trackingPerformance as $r)
                        <tr>
                            <td style="font-size:12px;">{{ $r->mitra->kode_mitra }}</td>
                            <td style="font-weight:600;"><a href="{{ route('mitra.show', $r->mitra) }}" style="color:var(--ink); text-decoration:none;">{{ $r->mitra->nama }}</a></td>
                            <td>{{ $r->kae ?? '—' }}</td>
                            <td>{!! $kotakFu($r->lastLog) !!}</td>
                            <td style="white-space:nowrap;">@include('red-zone._pulihkan', ['mitra' => $r->mitra, 'tahap' => 'tracking_performance'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="color:var(--ink-muted);">Belum ada mitra Red Zone di tahap Tracking Performance.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
