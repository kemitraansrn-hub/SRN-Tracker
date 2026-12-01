@extends('layouts.app')

@section('content')
    <h1 class="display" style="font-size:24px; margin-bottom:4px;">Stand in Line</h1>
    <div class="card-hint" style="margin-bottom:16px;">Mitra yang LMS-nya sudah Lengkap di minimal satu platform, tapi belum tentu upload laporan Tracking Performance mingguannya. Jumlah kolom minggu mengikuti data yang di-upload (otomatis bertambah kalau ada yang sampai W12, dst). Centang di layar kumulatif (pernah upload minggu itu kapan pun). Download Excel men-snapshot satu KUARTAL PENUH (3 bulan) yang memuat Bulan terpilih — bukan cuma bulan itu sendiri, karena penomoran minggu (W1, W2, dst) reset tiap kuartal.</div>

    <div style="display:flex; gap:4px; margin-bottom:22px; border-bottom:1px solid var(--line);">
        <a href="{{ route('growth-specialist.tracking-performance') }}" style="padding:10px 4px; margin-right:22px; text-decoration:none; border-bottom:2px solid transparent; font-size:14px; font-weight:600; color:var(--ink-muted);">Tracking Performance</a>
        <a href="{{ route('growth-specialist.tracking-performance.stand-in-line') }}" style="padding:10px 4px; margin-right:22px; text-decoration:none; border-bottom:2px solid var(--accent); font-size:14px; font-weight:700; color:var(--ink);">Stand in Line</a>
    </div>

    @if (session('status'))
        <div class="alert-success">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert-error">{{ $errors->first() }}</div>
    @endif

    @if (request()->boolean('belum_upload'))
        <div class="card-hint" style="margin-bottom:16px; background:var(--warn-soft); padding:10px 14px; border-radius:8px;">Menampilkan mitra yang belum pernah upload Tracking Performance sama sekali (tahap funnel Dashboard).</div>
    @endif

    <form method="GET" action="{{ route('growth-specialist.tracking-performance.stand-in-line') }}" class="field-row" style="align-items:flex-end;">
        @if (request()->boolean('belum_upload'))
            <input type="hidden" name="belum_upload" value="1">
        @endif
        <div class="field" style="margin-bottom:0; flex:1; min-width:200px;">
            <label>Cari Mitra</label>
            <input type="text" name="q" value="{{ $q }}" placeholder="Nama atau kode mitra...">
        </div>
        <div class="field" style="margin-bottom:0;">
            <label>Bulan</label>
            <select class="select-pill" name="bulan" onchange="this.form.submit()">
                @foreach (['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'] as $i => $nama)
                    <option value="{{ $i + 1 }}" {{ $bulan == $i + 1 ? 'selected' : '' }}>{{ $nama }}</option>
                @endforeach
            </select>
        </div>
        <div class="field" style="margin-bottom:0;">
            <label>Tahun</label>
            <select class="select-pill" name="tahun" onchange="this.form.submit()">
                @for ($y = now()->year + 1; $y >= now()->year - 2; $y--)
                    <option value="{{ $y }}" {{ $tahun == $y ? 'selected' : '' }}>{{ $y }}</option>
                @endfor
            </select>
        </div>
        @if (auth()->user()->canViewAll())
            <div class="field" style="margin-bottom:0;">
                <label>KAE</label>
                <select class="select-pill" name="kae_code" onchange="this.form.submit()">
                    <option value="">Semua KAE</option>
                    @foreach ($kaeOptions as $kae)
                        <option value="{{ $kae->kae_code }}" {{ request('kae_code') === $kae->kae_code ? 'selected' : '' }}>{{ $kae->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <button type="submit" class="btn" style="width:auto;">Cari</button>
        @if ($q !== '' || request('kae_code'))
            <a href="{{ route('growth-specialist.tracking-performance.stand-in-line', ['bulan' => $bulan, 'tahun' => $tahun]) }}" class="btn" style="width:auto;">Reset</a>
        @endif
    </form>

    <section class="card table-card" style="padding:0; margin-top:16px;">
        <div class="card-head" style="padding:18px 20px 0; margin-bottom:12px; flex-wrap:wrap; gap:12px;">
            <div>
                <div class="card-title">Stand in Line</div>
                <div class="card-hint">{{ $rows->count() }} mitra</div>
            </div>
            @if ($rows->isNotEmpty())
                <a href="{{ route('growth-specialist.tracking-performance.stand-in-line.download', ['bulan' => $bulan, 'tahun' => $tahun, 'q' => $q]) }}" class="btn" style="width:auto;">Download Excel</a>
            @endif
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>ID Mitra</th><th>Nama Mitra</th><th>KAE</th><th>Segmen</th>
                        @foreach ($weeks as $w)
                            <th style="text-align:center;">{{ $w }}</th>
                        @endforeach
                        <th>Follow Up</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td style="font-size:12px;">{{ $r['kode_mitra'] }}</td>
                            <td><a href="{{ route('mitra.show', $r['mitra_id']) }}" style="color:var(--ink); text-decoration:none; font-weight:600;">{{ $r['nama'] }}</a></td>
                            <td>{{ $r['kae'] }}</td>
                            <td>{{ $r['segmen'] }}</td>
                            @foreach ($weeks as $w)
                                <td style="text-align:center;">
                                    @if (in_array($w, $r['weeks'], true))
                                        <span style="color:var(--good); font-weight:700;">&#10003;</span>
                                    @endif
                                </td>
                            @endforeach
                            <td style="max-width:200px;">
                                @if ($r['fuSedangRedZone'])
                                    <span class="chip chip-critical">Red Zone</span>
                                @else
                                    <div style="display:flex; gap:4px; flex-wrap:nowrap; overflow-x:auto; padding-bottom:2px;">
                                        @forelse ($r['fuLogs'] as $log)
                                            <button type="button" class="chip {{ $log->status_followup === 'Red Zone' ? 'chip-critical' : 'chip-neutral' }}" style="cursor:pointer; flex-shrink:0; white-space:nowrap;" title="Lihat kendala" onclick="openSilDetailFu('{{ $log->status_followup }}', '{{ $log->tanggal_fu->format('d/m/Y') }}', @js($log->alasan_kendala ?? ''), @js($log->catatan ?? ''), '{{ route('growth-specialist.followup.destroy', $log) }}')">{{ $log->status_followup }}</button>
                                        @empty
                                            <span class="chip chip-neutral" style="flex-shrink:0; white-space:nowrap;">Belum FU</span>
                                        @endforelse
                                    </div>
                                @endif
                            </td>
                            <td style="white-space:nowrap;">
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    @if ($r['note'])
                                        <button type="button" class="btn" style="width:auto; font-size:11.5px; padding:5px 10px;" onclick="openSilNoteModal('{{ $r['mitra_id'] }}', '{{ addslashes($r['nama']) }}', @js($r['note']->catatan))">Edit Note</button>
                                        <form method="POST" action="{{ route('growth-specialist.tracking-performance.stand-in-line.note.destroy', $r['note']->id) }}" onsubmit="return confirm('Hapus catatan untuk {{ addslashes($r['nama']) }}?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger" style="width:auto; font-size:11.5px; padding:5px 10px;">Hapus</button>
                                        </form>
                                    @else
                                        <button type="button" class="btn" style="width:auto; font-size:11.5px; padding:5px 10px;" onclick="openSilNoteModal('{{ $r['mitra_id'] }}', '{{ addslashes($r['nama']) }}', '')">Note</button>
                                    @endif
                                    @unless ($r['fuSedangRedZone'])
                                        <button type="button" class="btn btn-primary" style="width:auto; font-size:11.5px; padding:5px 10px;" onclick="openSilFuModal('{{ $r['mitra_id'] }}', '{{ addslashes($r['nama']) }}')">Catat Follow Up</button>
                                        <button type="button" class="btn btn-danger" style="width:auto; font-size:11.5px; padding:5px 10px;" onclick="openSilRedZoneModal('{{ $r['mitra_id'] }}', '{{ addslashes($r['nama']) }}')">Red Zone</button>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ 7 + count($weeks) }}" style="color:var(--ink-muted);">Tidak ada mitra yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="modal-overlay" id="modal-sil-note" style="display:none;">
        <div class="modal-box">
            <div class="modal-title" id="sil-note-title">Catatan</div>
            <form method="POST" action="{{ route('growth-specialist.tracking-performance.stand-in-line.note.store') }}">
                @csrf
                <input type="hidden" name="mitra_id" id="sil-note-mitra-id">
                <input type="hidden" name="bulan" value="{{ $bulan }}">
                <input type="hidden" name="tahun" value="{{ $tahun }}">
                <div class="field">
                    <label>Alasan/kendala belum upload laporan</label>
                    <textarea name="catatan" id="sil-note-catatan" rows="4" required></textarea>
                </div>
                <div class="modal-actions" style="margin-top:16px; display:flex; gap:8px; justify-content:flex-end;">
                    <button type="button" class="btn" style="width:auto;" onclick="closeSilNoteModal()">Batal</button>
                    <button type="submit" class="btn btn-primary" style="width:auto;">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal-overlay" id="modal-sil-fu" style="display:none;">
        <div class="modal-box">
            <div class="modal-title" id="sil-fu-title">Catat Follow-up</div>
            <form method="POST" action="{{ route('growth-specialist.followup.store') }}">
                @csrf
                <input type="hidden" name="mitra_id" id="sil-fu-mitra-id">
                <input type="hidden" name="tahap" value="tracking_performance">
                <div class="field">
                    <label>Tanggal Follow-up</label>
                    <input type="date" name="tanggal_fu" value="{{ now()->toDateString() }}" required>
                </div>
                <div class="field">
                    <label>Alasan / Kendala</label>
                    <select name="alasan_kendala">
                        <option value="">— Tidak ada —</option>
                        @foreach (\App\Http\Controllers\DevelopmentFollowupLogController::ALASAN_KENDALA as $alasan)
                            <option value="{{ $alasan }}">{{ $alasan }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label>Catatan / Tindak Lanjut</label>
                    <textarea name="catatan" rows="3" style="resize:vertical;"></textarea>
                </div>
                <div class="modal-actions" style="margin-top:16px; display:flex; gap:8px; justify-content:flex-end;">
                    <button type="button" class="btn" style="width:auto;" onclick="closeSilFuModal()">Batal</button>
                    <button type="submit" class="btn btn-primary" style="width:auto;">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal-overlay" id="modal-sil-red-zone" style="display:none;">
        <div class="modal-box">
            <div class="modal-title" id="sil-red-zone-title">Pindahkan ke Red Zone</div>
            <div class="card-hint" style="margin-bottom:12px;">Mitra ini udah dicoba di-follow-up tapi beneran gak mau upload laporan Tracking Performance? Upload bukti chat-nya dulu (screenshot percakapan) sebelum dipindahkan ke Red Zone.</div>
            <form method="POST" action="{{ route('growth-specialist.followup.red-zone.store') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="mitra_id" id="sil-red-zone-mitra-id">
                <input type="hidden" name="tahap" value="tracking_performance">
                <div class="field">
                    <label>Bukti Chat (wajib) — gambar atau PDF</label>
                    <input type="file" name="bukti_chat" accept=".jpg,.jpeg,.png,.pdf" required>
                </div>
                <div class="field">
                    <label>Catatan (opsional)</label>
                    <textarea name="catatan" rows="3" style="resize:vertical;" placeholder="Alasan singkat kenapa mitra ini di-Red-Zone-kan..."></textarea>
                </div>
                <div class="modal-actions" style="margin-top:16px; display:flex; gap:8px; justify-content:flex-end;">
                    <button type="button" class="btn" style="width:auto;" onclick="closeSilRedZoneModal()">Batal</button>
                    <button type="submit" class="btn btn-danger" style="width:auto;">Pindahkan ke Red Zone</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal-overlay" id="modal-sil-detail-fu" style="display:none;">
        <div class="modal-box">
            <div class="modal-title" id="sil-detail-fu-title">Follow-up</div>
            <div style="margin-bottom:10px;">
                <div class="info-label" style="margin-bottom:4px;">Alasan / Kendala</div>
                <div id="sil-detail-fu-alasan" style="font-size:13px;">—</div>
            </div>
            <div style="margin-bottom:16px;">
                <div class="info-label" style="margin-bottom:4px;">Catatan / Tindak Lanjut</div>
                <div id="sil-detail-fu-catatan" style="font-size:13px; white-space:pre-line;">—</div>
            </div>
            <div style="display:flex; gap:8px; justify-content:flex-end;">
                <button type="button" class="btn" style="width:auto;" onclick="closeSilDetailFu()">Tutup</button>
                <form id="sil-detail-fu-destroy-form" method="POST" action="#" onsubmit="return confirm('Hapus catatan follow-up ini?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger" style="width:auto;">Hapus</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function openSilNoteModal(mitraId, nama, catatan) {
            document.getElementById('sil-note-mitra-id').value = mitraId;
            document.getElementById('sil-note-title').textContent = 'Catatan — ' + nama;
            document.getElementById('sil-note-catatan').value = catatan || '';
            document.getElementById('modal-sil-note').style.display = 'flex';
        }
        function closeSilNoteModal() {
            document.getElementById('modal-sil-note').style.display = 'none';
        }
        function openSilFuModal(mitraId, nama) {
            document.getElementById('sil-fu-mitra-id').value = mitraId;
            document.getElementById('sil-fu-title').textContent = 'Catat Follow-up — ' + nama;
            document.getElementById('modal-sil-fu').style.display = 'flex';
        }
        function closeSilFuModal() {
            document.getElementById('modal-sil-fu').style.display = 'none';
        }
        function openSilRedZoneModal(mitraId, nama) {
            document.getElementById('sil-red-zone-mitra-id').value = mitraId;
            document.getElementById('sil-red-zone-title').textContent = 'Pindahkan ke Red Zone — ' + nama;
            document.getElementById('modal-sil-red-zone').style.display = 'flex';
        }
        function closeSilRedZoneModal() {
            document.getElementById('modal-sil-red-zone').style.display = 'none';
        }
        function openSilDetailFu(status, tanggal, alasan, catatan, destroyUrl) {
            document.getElementById('sil-detail-fu-title').textContent = 'Follow-up ' + tanggal + ' — ' + status;
            document.getElementById('sil-detail-fu-alasan').textContent = alasan || '—';
            document.getElementById('sil-detail-fu-catatan').textContent = catatan || '—';
            document.getElementById('sil-detail-fu-destroy-form').action = destroyUrl;
            document.getElementById('modal-sil-detail-fu').style.display = 'flex';
        }
        function closeSilDetailFu() {
            document.getElementById('modal-sil-detail-fu').style.display = 'none';
        }
    </script>
@endsection
