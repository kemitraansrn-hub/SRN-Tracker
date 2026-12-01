@extends('layouts.app')

@php
    $statusColor = ['Lengkap' => 'good', 'Proses' => 'warn', 'Awal' => 'critical'];
    $platformLabel = $tab === 'semua' ? 'Semua Platform' : $platforms[$tab];
@endphp

@section('content')
    <h1 class="display" style="font-size:24px; margin-bottom:4px;">Set Up LMS</h1>
    <div class="card-hint" style="margin-bottom:16px;">Tracking mitra yang sudah diprofiling dan mengerjakan LMS per platform. Tiap video wajib dicentang dengan link GDrive sebagai bukti.</div>

    @if (session('status'))
        <div class="alert-success">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert-error">{{ $errors->first() }}</div>
    @endif

    <div style="display:flex; gap:4px; margin-bottom:22px; border-bottom:1px solid var(--line);">
        @foreach ($platforms as $key => $label)
            <a href="{{ route('growth-specialist.set-up-lms', ['tab' => $key]) }}" style="padding:10px 4px; margin-right:22px; text-decoration:none; border-bottom:2px solid {{ $tab === $key ? 'var(--accent)' : 'transparent' }}; font-size:14px; font-weight:{{ $tab === $key ? '700' : '600' }}; color:var(--{{ $tab === $key ? 'ink' : 'ink-muted' }});">{{ $label }}</a>
        @endforeach
        <a href="{{ route('growth-specialist.set-up-lms', ['tab' => 'semua']) }}" style="padding:10px 4px; margin-right:22px; text-decoration:none; border-bottom:2px solid {{ $tab === 'semua' ? 'var(--accent)' : 'transparent' }}; font-size:14px; font-weight:{{ $tab === 'semua' ? '700' : '600' }}; color:var(--{{ $tab === 'semua' ? 'ink' : 'ink-muted' }});">Semua Platform</a>
    </div>

    @if ($tab === 'semua')
        <section class="card table-card" style="padding:0;">
            <div class="card-head" style="padding:18px 20px 0; margin-bottom:12px; flex-wrap:wrap; gap:12px;">
                <div>
                    <div class="card-title">Progres LMS &mdash; Semua Platform</div>
                    <div class="card-hint">{{ $rowsPage->total() }} mitra{{ $q !== '' || $status !== '' || request('kae_code') ? ' (hasil filter)' : '' }} — status Lengkap kalau Lengkap di platform manapun</div>
                </div>
                <form method="GET" action="{{ route('growth-specialist.set-up-lms') }}" class="field-row" style="margin-bottom:0; align-items:flex-end;">
                    <input type="hidden" name="tab" value="semua">
                    <div class="field" style="margin-bottom:0;">
                        <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama atau kode mitra...">
                    </div>
                    <div class="field" style="margin-bottom:0;">
                        <select name="status" class="select-pill" onchange="this.form.submit()">
                            <option value="">Semua Status</option>
                            <option value="Lengkap" {{ $status === 'Lengkap' ? 'selected' : '' }}>Lengkap</option>
                            <option value="belum-lengkap" {{ $status === 'belum-lengkap' ? 'selected' : '' }}>Belum Lengkap (Proses/Awal)</option>
                            <option value="belum-masuk" {{ $status === 'belum-masuk' ? 'selected' : '' }}>Belum Masuk LMS</option>
                        </select>
                    </div>
                    @if (auth()->user()->canViewAll())
                        <div class="field" style="margin-bottom:0;">
                            <select name="kae_code" class="select-pill" onchange="this.form.submit()">
                                <option value="">Semua KAE</option>
                                @foreach ($kaeOptions as $kae)
                                    <option value="{{ $kae->kae_code }}" {{ request('kae_code') === $kae->kae_code ? 'selected' : '' }}>{{ $kae->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <button type="submit" class="btn" style="width:auto;">Cari</button>
                    @if ($q !== '' || $status !== '' || request('kae_code'))
                        <a href="{{ route('growth-specialist.set-up-lms', ['tab' => 'semua']) }}" class="btn" style="width:auto;">Reset</a>
                    @endif
                </form>
            </div>
            <div class="table-scroll" style="max-height:none; overflow-y:visible;">
                <table>
                    <thead>
                        <tr><th>ID Mitra</th><th>Nama Mitra</th><th>KAE</th><th>Segmen</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($rowsPage as $r)
                            <tr>
                                <td style="font-size:12px;">{{ $r->mitra->kode_mitra }}</td>
                                <td><a href="{{ route('growth-specialist.set-up-lms', ['tab' => 'shopee', 'mitra_id' => $r->mitra->id]) }}#input" style="color:var(--ink); text-decoration:none; font-weight:600;">{{ $r->mitra->nama }}</a></td>
                                <td>{{ $r->kae ?? '—' }}</td>
                                <td>{{ $r->segmen ?? '—' }}</td>
                                <td><span class="chip chip-{{ $statusColor[$r->status] ?? 'neutral' }}">{{ $r->status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" style="color:var(--ink-muted);">Gak ada mitra yang cocok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <div style="margin-top:16px;">{{ $rowsPage->links() }}</div>
    @elseif ($steps->isEmpty())
        <div class="card" style="max-width:560px; color:var(--ink-muted);">
            Belum ada video LMS {{ $platformLabel }} yang diatur.
        </div>
    @else
        <section class="card" id="input" style="max-width:820px; margin-bottom:20px;">
            <div class="card-title" style="margin-bottom:12px;">Input Progres LMS {{ $platformLabel }}</div>

            <div class="field">
                <label>Pilih Mitra</label>
                @include('partials.searchable-select', [
                    'id' => 'pilihMitraLms',
                    'name' => '_picker',
                    'options' => $mitraOptions,
                    'selectedId' => $selectedMitra?->id,
                    'placeholder' => 'Ketik buat cari mitra...',
                    'extraAttr' => 'url',
                    'onchangeJs' => 'gotoPilihanMitraLms',
                ])
            </div>
            <script>
                function gotoPilihanMitraLms(id, url) {
                    if (url) window.location.href = url;
                }
            </script>

            @if ($selectedMitra)
                <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin:16px 0 12px;">
                    <div>
                        <div style="font-weight:700; font-size:15px;">{{ $selectedMitra->nama }}</div>
                        <div style="font-size:11.5px; color:var(--ink-muted);">{{ $selectedMitra->kode_mitra }}</div>
                    </div>
                    <div style="text-align:right;">
                        <span class="chip chip-{{ $statusColor[$selectedStatus] }}">{{ $selectedStatus }}</span>
                        <span class="tnum" style="font-weight:700; margin-left:6px;">{{ $selectedPct }}%</span>
                        <div style="font-size:11.5px; color:var(--ink-muted);">{{ $selectedCompletions->count() }} dari {{ $steps->count() }} video selesai</div>
                    </div>
                </div>
                <div style="height:6px; border-radius:4px; background:var(--line); overflow:hidden; margin-bottom:16px;">
                    <div style="height:100%; border-radius:4px; background:var(--accent); width:{{ $selectedPct }}%;"></div>
                </div>

                @unless ($isEnrolled)
                    <form method="POST" action="{{ route('growth-specialist.set-up-lms.enroll') }}" style="margin-bottom:14px;">
                        @csrf
                        <input type="hidden" name="mitra_id" value="{{ $selectedMitra->id }}">
                        <input type="hidden" name="platform" value="{{ $tab }}">
                        <div class="card-hint" style="margin-bottom:8px;">Mitra ini belum terdaftar di LMS {{ $platformLabel }} (belum masuk tabel di bawah). Otomatis terdaftar begitu ada video yang dicentang, atau daftarkan dulu sekarang.</div>
                        <button type="submit" class="btn" style="width:auto;">Daftarkan ke LMS {{ $platformLabel }}</button>
                    </form>
                @endunless

                <div>
                    @foreach ($steps as $step)
                        @php $c = $selectedCompletions->get($step->id); @endphp
                        <div style="padding:11px 0; border-top:1px solid var(--line);">
                            <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                                <span class="chip {{ $c ? 'chip-good' : '' }}" style="min-width:28px; text-align:center;">{{ $step->urutan }}</span>
                                <div style="flex:1; min-width:180px; font-weight:600; font-size:13.5px;">{{ $step->judul }}</div>
                                @if ($c)
                                    <a href="{{ $c->link_gdrive }}" target="_blank" rel="noopener" style="font-size:12.5px; color:var(--accent-ink); font-weight:600; text-decoration:none;">&#10003; Lihat bukti</a>
                                    <button type="button" class="btn" style="width:auto; font-size:12px; padding:5px 10px;" onclick="toggleLmsForm({{ $step->id }})">Ubah link</button>
                                    <form method="POST" action="{{ route('growth-specialist.set-up-lms.step.destroy') }}" onsubmit="return confirm('Batalkan centang video {{ $step->urutan }}? Link GDrive-nya ikut terhapus.');">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="mitra_id" value="{{ $selectedMitra->id }}">
                                        <input type="hidden" name="lms_step_id" value="{{ $step->id }}">
                                        <button type="submit" class="btn btn-danger" style="width:auto; font-size:12px; padding:5px 10px;">Batalkan</button>
                                    </form>
                                @else
                                    <button type="button" class="btn btn-primary" style="width:auto; font-size:12.5px; padding:6px 14px;" onclick="toggleLmsForm({{ $step->id }})">&#10003; Centang</button>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('growth-specialist.set-up-lms.step.store') }}" id="lmsForm{{ $step->id }}" style="display:none; margin-top:10px; gap:8px; align-items:flex-end; flex-wrap:wrap;">
                                @csrf
                                <input type="hidden" name="mitra_id" value="{{ $selectedMitra->id }}">
                                <input type="hidden" name="lms_step_id" value="{{ $step->id }}">
                                <div class="field" style="margin-bottom:0; flex:1; min-width:240px;">
                                    <label>Link GDrive bukti (wajib)</label>
                                    <input type="url" name="link_gdrive" value="{{ $c->link_gdrive ?? '' }}" placeholder="https://drive.google.com/..." required>
                                </div>
                                <button type="submit" class="btn btn-primary" style="width:auto;">Simpan</button>
                                <button type="button" class="btn" style="width:auto;" onclick="toggleLmsForm({{ $step->id }})">Batal</button>
                            </form>
                        </div>
                    @endforeach
                </div>
                <script>
                    function toggleLmsForm(id) {
                        const f = document.getElementById('lmsForm' + id);
                        f.style.display = f.style.display === 'none' ? 'flex' : 'none';
                        if (f.style.display === 'flex') f.querySelector('input[name=link_gdrive]').focus();
                    }
                </script>
            @endif
        </section>

        <section class="card table-card" style="padding:0;">
            <div class="card-head" style="padding:18px 20px 0; margin-bottom:12px; flex-wrap:wrap; gap:12px;">
                <div>
                    <div class="card-title">Progres LMS {{ $platformLabel }}</div>
                    <div class="card-hint">{{ $rowsPage->total() }} mitra{{ $q !== '' || $status !== '' || request('kae_code') ? ' (hasil filter)' : '' }}</div>
                </div>
                <form method="GET" action="{{ route('growth-specialist.set-up-lms') }}" class="field-row" style="margin-bottom:0; align-items:flex-end;">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="field" style="margin-bottom:0;">
                        <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama atau kode mitra...">
                    </div>
                    <div class="field" style="margin-bottom:0;">
                        <select name="status" class="select-pill" onchange="this.form.submit()">
                            <option value="">Semua Status</option>
                            @foreach (['Lengkap', 'Proses', 'Awal'] as $s)
                                <option value="{{ $s }}" {{ $status === $s ? 'selected' : '' }}>{{ $s }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if (auth()->user()->canViewAll())
                        <div class="field" style="margin-bottom:0;">
                            <select name="kae_code" class="select-pill" onchange="this.form.submit()">
                                <option value="">Semua KAE</option>
                                @foreach ($kaeOptions as $kae)
                                    <option value="{{ $kae->kae_code }}" {{ request('kae_code') === $kae->kae_code ? 'selected' : '' }}>{{ $kae->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <button type="submit" class="btn" style="width:auto;">Cari</button>
                    @if ($q !== '' || $status !== '' || request('kae_code'))
                        <a href="{{ route('growth-specialist.set-up-lms', ['tab' => $tab]) }}" class="btn" style="width:auto;">Reset</a>
                    @endif
                    <a href="{{ route('growth-specialist.set-up-lms.export', array_merge(['tab' => $tab], request()->only(['q', 'status', 'kae_code']))) }}" class="btn" style="width:auto;">Download Excel</a>
                </form>
            </div>
            <div class="table-scroll" style="max-height:none; overflow-y:visible;">
                <table>
                    <thead>
                        <tr>
                            <th>ID Mitra</th><th>Nama Mitra</th><th>KAE</th><th>Segmen</th>
                            @foreach ($steps as $step)
                                <th style="min-width:86px; font-size:10.5px; white-space:normal; text-align:center;" title="{{ $step->judul }}">{{ $step->urutan }}. {{ $step->judul }}</th>
                            @endforeach
                            <th>% Selesai</th><th>Status</th><th>Follow Up</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rowsPage as $r)
                            <tr>
                                <td style="font-size:12px;">{{ $r->mitra->kode_mitra }}</td>
                                <td><a href="{{ route('growth-specialist.set-up-lms', ['tab' => $tab, 'mitra_id' => $r->mitra->id]) }}#input" style="color:var(--ink); text-decoration:none; font-weight:600;">{{ $r->mitra->nama }}</a></td>
                                <td>{{ $r->kae ?? '—' }}</td>
                                <td>{{ $r->segmen ?? '—' }}</td>
                                @foreach ($steps as $step)
                                    @php $c = $r->completions->get($step->id); @endphp
                                    <td style="text-align:center;">
                                        @if ($c)
                                            <a href="{{ $c->link_gdrive }}" target="_blank" rel="noopener" title="Buka bukti GDrive" style="color:var(--good); font-weight:700; text-decoration:none;">&#10003;</a>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="tnum" style="font-weight:700;">{{ $r->pct }}%</td>
                                <td><span class="chip chip-{{ $statusColor[$r->status] }}">{{ $r->status }}</span></td>
                                <td style="max-width:200px;">
                                    @if ($r->fuSedangRedZone)
                                        <span class="chip chip-critical">Red Zone</span>
                                    @else
                                        <div style="display:flex; gap:4px; flex-wrap:nowrap; overflow-x:auto; padding-bottom:2px;">
                                            @forelse ($r->fuLogs as $log)
                                                <button type="button" class="chip {{ $log->status_followup === 'Red Zone' ? 'chip-critical' : 'chip-neutral' }}" style="cursor:pointer; flex-shrink:0; white-space:nowrap;" title="Lihat kendala" onclick="openLmsDetailFu('{{ $log->status_followup }}', '{{ $log->tanggal_fu->format('d/m/Y') }}', @js($log->alasan_kendala ?? ''), @js($log->catatan ?? ''), '{{ route('growth-specialist.followup.destroy', $log) }}')">{{ $log->status_followup }}</button>
                                            @empty
                                                <span class="chip chip-neutral" style="flex-shrink:0; white-space:nowrap;">Belum FU</span>
                                            @endforelse
                                        </div>
                                    @endif
                                </td>
                                <td style="white-space:nowrap;">
                                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <button type="button" class="btn" style="width:auto; font-size:11.5px; padding:5px 10px; {{ $r->note ? 'border-color:var(--warn);' : '' }}" onclick="openLmsNoteModal('{{ $r->mitra->id }}', '{{ addslashes($r->mitra->nama) }}', @js($r->note->catatan ?? ''))" title="{{ $r->note ? 'Sudah ada catatan' : 'Belum ada catatan' }}">{{ $r->note ? 'Note ✎' : 'Note' }}</button>
                                        <form method="POST" action="{{ route('growth-specialist.set-up-lms.enroll.destroy') }}" onsubmit="return confirm('Hapus {{ addslashes($r->mitra->nama) }} dari LMS {{ $platformLabel }}? Semua centang dan link GDrive-nya ikut terhapus.');">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="mitra_id" value="{{ $r->mitra->id }}">
                                            <input type="hidden" name="platform" value="{{ $tab }}">
                                            <button type="submit" class="btn btn-danger" style="width:auto; font-size:11.5px; padding:5px 10px;">Hapus</button>
                                        </form>
                                        @unless ($r->fuSedangRedZone)
                                            <button type="button" class="btn btn-primary" style="width:auto; font-size:11.5px; padding:5px 10px;" onclick="openLmsFuModal({{ $r->mitra->id }}, @js($r->mitra->nama))">Catat Follow Up</button>
                                            <button type="button" class="btn btn-danger" style="width:auto; font-size:11.5px; padding:5px 10px;" onclick="openLmsRedZoneModal({{ $r->mitra->id }}, @js($r->mitra->nama))">Red Zone</button>
                                        @endunless
                                        <form method="POST" action="{{ route('growth-specialist.followup.reset.store') }}" onsubmit="return confirm('Reset hitungan Follow Up {{ addslashes($r->mitra->nama) }} ke FU 1 lagi (misal karena pindah langkah LMS)? Histori follow-up sebelumnya tetap tersimpan.');">
                                            @csrf
                                            <input type="hidden" name="mitra_id" value="{{ $r->mitra->id }}">
                                            <input type="hidden" name="tahap" value="set_up_lms">
                                            <button type="submit" class="btn" style="width:auto; font-size:11.5px; padding:5px 10px;" title="Jatah follow-up itu per langkah LMS (3x) -- klik ini begitu mitra pindah langkah">Reset FU</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ 8 + $steps->count() }}" style="color:var(--ink-muted);">{{ $q !== '' ? 'Tidak ada mitra yang cocok.' : 'Belum ada mitra yang terdaftar di LMS '.$platformLabel.'. Pilih mitra di atas untuk mulai.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <div style="margin-top:16px;">{{ $rowsPage->links() }}</div>

        <div class="modal-overlay" id="modal-lms-note" style="display:none;">
            <div class="modal-box">
                <div class="modal-title" id="lms-note-title">Catatan LMS</div>
                <form method="POST" action="{{ route('growth-specialist.set-up-lms.note.store') }}">
                    @csrf
                    <input type="hidden" name="mitra_id" id="lms-note-mitra-id">
                    <input type="hidden" name="platform" value="{{ $tab }}">
                    <div class="field">
                        <label>Alasan/kendala belum menyelesaikan LMS</label>
                        <textarea name="catatan" id="lms-note-catatan" rows="4" required></textarea>
                    </div>
                    <div class="modal-actions" style="margin-top:16px; display:flex; gap:8px; justify-content:flex-end;">
                        <button type="button" class="btn" style="width:auto;" onclick="closeLmsNoteModal()">Batal</button>
                        <button type="submit" class="btn btn-primary" style="width:auto;">Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal-overlay" id="modal-lms-fu" style="display:none;">
            <div class="modal-box">
                <div class="modal-title" id="lms-fu-title">Catat Follow-up</div>
                <form method="POST" action="{{ route('growth-specialist.followup.store') }}">
                    @csrf
                    <input type="hidden" name="mitra_id" id="lms-fu-mitra-id">
                    <input type="hidden" name="tahap" value="set_up_lms">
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
                        <button type="button" class="btn" style="width:auto;" onclick="closeLmsFuModal()">Batal</button>
                        <button type="submit" class="btn btn-primary" style="width:auto;">Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal-overlay" id="modal-lms-red-zone" style="display:none;">
            <div class="modal-box">
                <div class="modal-title" id="lms-red-zone-title">Pindahkan ke Red Zone</div>
                <div class="card-hint" style="margin-bottom:12px;">Mitra ini udah dicoba di-follow-up tapi beneran gak mau lanjut Set Up LMS? Upload bukti chat-nya dulu (screenshot percakapan) sebelum dipindahkan ke Red Zone.</div>
                <form method="POST" action="{{ route('growth-specialist.followup.red-zone.store') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="mitra_id" id="lms-red-zone-mitra-id">
                    <input type="hidden" name="tahap" value="set_up_lms">
                    <div class="field">
                        <label>Bukti Chat (wajib) — gambar atau PDF</label>
                        <input type="file" name="bukti_chat" accept=".jpg,.jpeg,.png,.pdf" required>
                    </div>
                    <div class="field">
                        <label>Catatan (opsional)</label>
                        <textarea name="catatan" rows="3" style="resize:vertical;" placeholder="Alasan singkat kenapa mitra ini di-Red-Zone-kan..."></textarea>
                    </div>
                    <div class="modal-actions" style="margin-top:16px; display:flex; gap:8px; justify-content:flex-end;">
                        <button type="button" class="btn" style="width:auto;" onclick="closeLmsRedZoneModal()">Batal</button>
                        <button type="submit" class="btn btn-danger" style="width:auto;">Pindahkan ke Red Zone</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal-overlay" id="modal-lms-detail-fu" style="display:none;">
            <div class="modal-box">
                <div class="modal-title" id="lms-detail-fu-title">Follow-up</div>
                <div style="margin-bottom:10px;">
                    <div class="info-label" style="margin-bottom:4px;">Alasan / Kendala</div>
                    <div id="lms-detail-fu-alasan" style="font-size:13px;">—</div>
                </div>
                <div style="margin-bottom:16px;">
                    <div class="info-label" style="margin-bottom:4px;">Catatan / Tindak Lanjut</div>
                    <div id="lms-detail-fu-catatan" style="font-size:13px; white-space:pre-line;">—</div>
                </div>
                <div style="display:flex; gap:8px; justify-content:flex-end;">
                    <button type="button" class="btn" style="width:auto;" onclick="closeLmsDetailFu()">Tutup</button>
                    <form id="lms-detail-fu-destroy-form" method="POST" action="#" onsubmit="return confirm('Hapus catatan follow-up ini?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger" style="width:auto;">Hapus</button>
                    </form>
                </div>
            </div>
        </div>

        <script>
            function openLmsNoteModal(mitraId, nama, catatan) {
                document.getElementById('lms-note-mitra-id').value = mitraId;
                document.getElementById('lms-note-title').textContent = 'Catatan LMS — ' + nama;
                document.getElementById('lms-note-catatan').value = catatan || '';
                document.getElementById('modal-lms-note').style.display = 'flex';
            }
            function closeLmsNoteModal() {
                document.getElementById('modal-lms-note').style.display = 'none';
            }
            function openLmsFuModal(mitraId, nama) {
                document.getElementById('lms-fu-mitra-id').value = mitraId;
                document.getElementById('lms-fu-title').textContent = 'Catat Follow-up — ' + nama;
                document.getElementById('modal-lms-fu').style.display = 'flex';
            }
            function closeLmsFuModal() {
                document.getElementById('modal-lms-fu').style.display = 'none';
            }
            function openLmsRedZoneModal(mitraId, nama) {
                document.getElementById('lms-red-zone-mitra-id').value = mitraId;
                document.getElementById('lms-red-zone-title').textContent = 'Pindahkan ke Red Zone — ' + nama;
                document.getElementById('modal-lms-red-zone').style.display = 'flex';
            }
            function closeLmsRedZoneModal() {
                document.getElementById('modal-lms-red-zone').style.display = 'none';
            }
            function openLmsDetailFu(status, tanggal, alasan, catatan, destroyUrl) {
                document.getElementById('lms-detail-fu-title').textContent = 'Follow-up ' + tanggal + ' — ' + status;
                document.getElementById('lms-detail-fu-alasan').textContent = alasan || '—';
                document.getElementById('lms-detail-fu-catatan').textContent = catatan || '—';
                document.getElementById('lms-detail-fu-destroy-form').action = destroyUrl;
                document.getElementById('modal-lms-detail-fu').style.display = 'flex';
            }
            function closeLmsDetailFu() {
                document.getElementById('modal-lms-detail-fu').style.display = 'none';
            }
        </script>
    @endif
@endsection
