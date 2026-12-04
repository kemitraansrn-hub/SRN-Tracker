<?php

namespace App\Http\Controllers;

use App\Models\DevelopmentFollowupLog;
use App\Models\Mitra;
use App\Models\SpecialDeal;
use App\Models\User;
use App\Services\NotificationCenter;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Follow Up Development (Growth Specialist) — beda dari Follow-up Log
 * Sales (FollowupLogController/followup_logs): mitra-nya dari roster
 * Weekly Plan (WeeklyPlanController::rosterMitraIds()), gak ada Status
 * Belanja/Nominal Belanja, dan Status Follow-up BUKAN dropdown — dihitung
 * otomatis per mitra (FU 1 -> FU 2 -> Red Zone, lihat
 * DevelopmentFollowupLog::statusUntukFollowupBaru()).
 *
 * index() (2026-11-27, update) BUKAN log-list kayak Follow-up Log Sales —
 * satu baris per MITRA dari roster Weekly Plan bulan/tahun terpilih
 * (default bulan berjalan), dengan histori follow-up-nya ditampilin
 * berjejer sebagai chip yang bisa diklik (lihat riwayatnya), bukan numpuk
 * jadi baris-baris baru. Gak ada lagi halaman create() terpisah — nyatat
 * follow-up baru lewat modal langsung dari baris mitranya (lihat
 * development-followup/index.blade.php), store() balik ke index()
 * (bukan ke halaman create yang sudah dihapus).
 *
 * Scoping mitra pakai pola SetUpLmsController::scopedMitra() (cuma dibatasi
 * KAE kalau role 'kae', role growth_specialist/admin lihat semua) — BUKAN
 * canViewAll(), karena role growth_specialist gak masuk canViewAll() sama
 * sekali (lihat catatan di GrowthSpecialistController).
 */
class DevelopmentFollowupLogController extends Controller
{
    public const ALASAN_KENDALA = ['Respon', 'Tidak Respon'];

    public function index(Request $request): View
    {
        $user = $request->user();

        NotificationCenter::dismiss($user, 'development_followup_redzone_resolved');

        $rows = $this->rosterRows($request);

        $perPage = 20;
        $page = (int) $request->input('page', 1);
        $rowsPage = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('development-followup.index', [
            'rowsPage' => $rowsPage,
            'q' => trim((string) $request->input('q')),
            'statusFu' => trim((string) $request->input('status_fu')),
            'alasanOptions' => self::ALASAN_KENDALA,
            'kaeOptions' => $user->role === 'kae' ? collect() : User::where('role', 'kae')->orderBy('name')->get(),
        ]);
    }

    /**
     * Baris roster (1 mitra per baris, bukan 1 follow-up per baris) yang
     * dipakai BARENG oleh index() (dipaginasi) dan export() (semua baris
     * hasil filter, tanpa paginasi) -- satu sumber kebenaran, biar Excel-nya
     * selalu sama persis dengan tabel yang tampil di layar (sebelumnya
     * export() masih pakai query lama yang narik dari tabel log follow-up
     * langsung, jadi mitra "Belum FU" -- belum punya log sama sekali --
     * gak pernah kebawa ke Excel; laporan user 2026-11-30).
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function rosterRows(Request $request): \Illuminate\Support\Collection
    {
        $user = $request->user();
        $q = trim((string) $request->input('q'));
        $statusFu = trim((string) $request->input('status_fu'));

        // Roster = Weekly Plan ALL-TIME (WeeklyPlanController::rosterMitraIds()
        // tanpa argumen, dipanggil dari scopedMitra()) -- SENGAJA bukan bulan
        // berjalan saja, biar basisnya SAMA PERSIS dengan kartu "Profiling —
        // Pencapaian vs Target" di Dashboard (DashboardController::
        // growthSpecialistData()). Sebelumnya pakai roster bulan berjalan
        // doang, bikin angka "belum profiling" di sini lebih kecil dari
        // "Target - Pencapaian" di kartu Dashboard (2026-11-27, laporan user).
        // whereDoesntHave('profilGrowth') -- cuma tampilin mitra yang BELUM
        // masuk Profiling: tujuan menu ini mendorong mitra masuk Profiling,
        // begitu sudah masuk gak perlu di-follow-up lagi lewat sini.
        // whereNotIn Pareto/RTP (2026-12-01) -- mitra segmen itu udah besar,
        // gak perlu didorong profiling lewat sini (segmen TERAKHIR mitra di
        // target_bulanan, lihat mitraIdsParetoAtauRtp()).
        // whereNotIn sedangRedZone(profiling) -- begitu di-Red-Zone-kan
        // (otomatis FU3 ATAU tombol manual), mitra "pindah" dari daftar ini
        // ke menu Red Zone, gak nongol lagi di sini.
        $mitraList = $this->scopedMitra($user)
            ->whereDoesntHave('profilGrowth')
            ->whereNotIn('id', $this->mitraIdsParetoAtauRtp())
            ->whereNotIn('id', DevelopmentFollowupLog::mitraIdsSedangRedZone(DevelopmentFollowupLog::TAHAP_PROFILING))
            ->when($q !== '', fn ($qr) => $qr->where('nama', 'like', "%{$q}%"))
            ->when($user->role !== 'kae' && $request->filled('kae_code'), fn ($qr) => $qr->where('kae_code', $request->input('kae_code')))
            ->orderBy('nama')
            ->get();

        $segmenMap = SpecialDeal::segmenByMitraId(now());
        $kaeMap = User::kaeNameMap();

        // Histori follow-up per mitra tahap Profiling, urut kronologis --
        // ditampilin berjejer sebagai chip yang bisa diklik (bukan satu
        // baris per follow-up kayak Follow-up Log Sales).
        $logsByMitra = DevelopmentFollowupLog::whereIn('mitra_id', $mitraList->pluck('id'))
            ->where('tahap', DevelopmentFollowupLog::TAHAP_PROFILING)
            ->orderBy('tanggal_fu')->orderBy('id')
            ->get()
            ->groupBy('mitra_id');

        $rows = $mitraList->map(function (Mitra $m) use ($kaeMap, $segmenMap, $logsByMitra) {
            $logs = $logsByMitra->get($m->id, collect());

            return (object) [
                'mitra' => $m,
                'kae' => $m->kae_code ? ($kaeMap[$m->kae_code] ?? $m->kae_code) : null,
                'segmen' => $segmenMap[$m->id] ?? null,
                'logs' => $logs,
                // Habis "Pulihkan" dari Red Zone (log terakhir = Reset) =
                // mulai dari nol lagi, jadi ikut filter "Belum FU".
                'statusTerakhir' => match ($status = $logs->last()?->status_followup) {
                    null, DevelopmentFollowupLog::STATUS_RESET_MANUAL => 'Belum FU',
                    default => $status,
                },
                // Selalu false di sini -- mitra yang sedang Red Zone udah
                // di-exclude total dari $mitraList di atas (2026-12-01,
                // "pindah" ke menu Red Zone), field ini dipertahankan cuma
                // biar export()/view gak perlu diubah strukturnya.
                'sedangRedZone' => false,
            ];
        });

        // Filter by Status FU, diterapkan sesudah $rows dirakit karena
        // status-nya hasil hitungan dari histori log, bukan kolom di
        // tabel mitra. "Red Zone" gak ada lagi di pilihan filter ini
        // (2026-12-01) -- mitra Red Zone udah gak pernah nongol di tabel
        // ini sama sekali, jadi gak ada yang perlu difilter ke situ.
        if ($statusFu !== '') {
            $rows = $rows->where('statusTerakhir', $statusFu)->values();
        }

        return $rows;
    }

    /**
     * Mitra_id yang segmen TERAKHIR-nya (baris target_bulanan paling baru,
     * bukan harus bulan berjalan -- biar gak kosong kalau Target Bulanan
     * bulan ini belum diupload) adalah PARETO atau RTP (ROAD TO PARETO) --
     * dikecualikan dari Follow Up Development, 2026-12-01. Public static
     * sejak 2026-12-02 -- dipakai juga DashboardController::
     * growthSpecialistData() buat funnel + KPI Growth Specialist.
     */
    public static function mitraIdsParetoAtauRtp(): \Illuminate\Support\Collection
    {
        $periodeTerakhir = DB::table('target_bulanan')
            ->selectRaw('mitra_id, MAX(tahun * 12 + bulan) as periode')
            ->groupBy('mitra_id');

        return DB::table('target_bulanan as tb')
            ->joinSub($periodeTerakhir, 'terakhir', function ($join) {
                $join->on('tb.mitra_id', '=', 'terakhir.mitra_id')
                    ->whereRaw('(tb.tahun * 12 + tb.bulan) = terakhir.periode');
            })
            ->whereIn('tb.segmen', ['PARETO', 'RTP (ROAD TO PARETO)'])
            ->pluck('tb.mitra_id');
    }

    /**
     * Generik buat ketiga tahap (2026-12-01, Tahap B) -- dipanggil dari
     * modal "Catat Follow Up" di development-followup/index.blade.php
     * (tahap=profiling), set-up-lms/index.blade.php (tahap=set_up_lms), dan
     * stand-in-line/index.blade.php (tahap=tracking_performance), hidden
     * input `tahap` di tiap modal yang nentuin. Sebelumnya di-hardcode
     * tahap=profiling di sini -- sekarang ambil dari request & divalidasi.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'mitra_id' => ['required', 'exists:mitra,id'],
            'tahap' => ['required', 'in:'.implode(',', array_keys(DevelopmentFollowupLog::TAHAP_LABEL))],
            'tanggal_fu' => ['required', 'date'],
            'alasan_kendala' => ['nullable', 'string'],
            'catatan' => ['nullable', 'string'],
            'jam_mulai' => ['nullable', 'date_format:H:i'],
            'jam_selesai' => ['nullable', 'date_format:H:i', 'after:jam_mulai'],
        ], [
            'mitra_id.required' => 'Mitra tidak ditemukan, coba muat ulang halaman lalu buka lagi modal Catat Follow-up-nya.',
            'mitra_id.exists' => 'Mitra tidak valid, coba muat ulang halaman lalu buka lagi modal Catat Follow-up-nya.',
        ]);

        $tahap = $data['tahap'];

        // scopedMitraBisaDifollowup() (BUKAN scopedMitra() biasa) -- mitra
        // yang masih Red Zone DI TAHAP INI gak boleh di-follow-up lagi
        // sampai belanja, baik dari UI (gak muncul di daftar) maupun kalau
        // ada yang coba kirim mitra_id-nya langsung.
        $mitra = $this->scopedMitraBisaDifollowup($user, $tahap)->findOrFail($data['mitra_id']);

        $tanggal = Carbon::parse($data['tanggal_fu']);

        DevelopmentFollowupLog::create([
            ...$data,
            'user_id' => $user->id,
            'minggu' => \App\Models\WeekPeriod::resolveWeek($tanggal),
            'status_followup' => DevelopmentFollowupLog::statusUntukFollowupBaru($mitra->id, $tahap),
            'total_menit' => $this->hitungTotalMenit($data),
        ]);

        // Modal Catat Follow Up dipanggil langsung dari tabel index halaman
        // masing-masing -- balik ke situ (back(), bukan redirect ke 1 route
        // tetap), biar GS tetap di halaman yang lagi dia kerjakan.
        return back()->with('status', 'Follow-up untuk '.$mitra->nama.' berhasil dicatat.');
    }

    /**
     * Tombol "Red Zone" manual (2026-12-01) — GS udah yakin duluan mitra
     * gak mau diprofiling/lanjut, gak perlu nunggu FU3 otomatis. Wajib
     * upload bukti chat dulu (divalidasi di sini) sebelum beneran
     * ke-apply — begitu tersimpan, mitra ini "pindah" dari daftar
     * index() ke menu Red Zone (lihat DevelopmentFollowupLog::
     * mitraIdsSedangRedZone(), sekarang ngenalin status_followup literal
     * "Red Zone" juga, bukan cuma "FU 3").
     */
    public function storeRedZone(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'mitra_id' => ['required', 'exists:mitra,id'],
            'tahap' => ['required', 'in:'.implode(',', array_keys(DevelopmentFollowupLog::TAHAP_LABEL))],
            'bukti_chat' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'catatan' => ['nullable', 'string'],
        ], [
            'bukti_chat.required' => 'Bukti chat wajib diupload dulu sebelum mitra ini di-Red-Zone-kan.',
        ]);

        // Profiling pakai scopedMitra() yang sudah ada (roster Weekly Plan);
        // Set Up LMS/Tracking Performance (Tahap B) belum punya scoping
        // sendiri di controller ini, jadi sementara cuma validasi mitra-nya
        // ada & aktif lewat scopedMitra() juga (roster-nya emang superset).
        $mitra = $this->scopedMitra($user)->findOrFail($data['mitra_id']);

        $buktiChatPath = $request->file('bukti_chat')->store('redzone-bukti-chat', 'public');

        DevelopmentFollowupLog::buatRedZoneManual(
            $mitra->id,
            $data['tahap'],
            $user->id,
            $buktiChatPath,
            $data['catatan'] ?? null,
        );

        return back()->with('status', $mitra->nama.' dipindahkan ke Red Zone.');
    }

    /**
     * Tombol "Reset FU" (2026-12-02, khusus Set Up LMS) — jatah follow-up
     * itu PER LANGKAH LMS (3x), begitu mitra pindah ke langkah berikutnya,
     * GS klik ini biar hitungan FU-nya mulai dari 1 lagi (histori
     * follow-up sebelumnya TETAP tersimpan, lihat
     * DevelopmentFollowupLog::buatResetManual()). Efek samping yang
     * disengaja: kalau mitra ini lagi Red Zone otomatis, reset ini
     * sekalian ngeluarin dia dari Red Zone (lihat catatan di
     * STATUS_RESET_MANUAL).
     */
    public function storeReset(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'mitra_id' => ['required', 'exists:mitra,id'],
            'tahap' => ['required', 'in:'.implode(',', array_keys(DevelopmentFollowupLog::TAHAP_LABEL))],
            'catatan' => ['nullable', 'string'],
        ]);

        // Sama kayak storeRedZone() -- scopedMitra() cuma superset check
        // (mitra ada & aktif), belum ada roster presisi per tahap di sini.
        $mitra = $this->scopedMitra($user)->findOrFail($data['mitra_id']);

        DevelopmentFollowupLog::buatResetManual($mitra->id, $data['tahap'], $user->id, $data['catatan'] ?? null);

        return back()->with('status', 'Hitungan Follow Up '.$mitra->nama.' direset ke FU 1.');
    }

    /**
     * Tombol "Pulihkan" di menu Red Zone (2026-12-04) — mitra keluar dari
     * Red Zone tahap itu dan balik bisa di-follow-up mulai FU 1. Histori +
     * bukti chat lama TETAP tersimpan (cuma nambah baris penanda Reset).
     * Scope-nya SAMA dengan daftar di RedZoneController::baris() (bukan
     * scopedMitra()), biar semua baris yang tampil di situ bisa dipulihkan.
     */
    public function storePulihkan(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'mitra_id' => ['required', 'exists:mitra,id'],
            'tahap' => ['required', 'in:'.implode(',', array_keys(DevelopmentFollowupLog::TAHAP_LABEL))],
        ]);
        $tahap = $data['tahap'];

        $mitra = Mitra::when($user->role === 'kae', fn ($q) => $q->where('kae_code', $user->kae_code))
            ->findOrFail($data['mitra_id']);

        // Klik dobel / halaman basi -- jangan bikin penanda kedua.
        if (! DevelopmentFollowupLog::mitraIdsSedangRedZone($tahap)->contains($mitra->id)) {
            return back()->with('status', $mitra->nama.' sudah tidak ada di Red Zone.');
        }

        DevelopmentFollowupLog::buatResetManual($mitra->id, $tahap, $user->id, 'Dipulihkan dari Red Zone');

        if (! $this->scopedMitraBisaDifollowup($user, $tahap)->whereKey($mitra->id)->exists()) {
            return back()->with('status', $mitra->nama.' dikeluarkan dari Red Zone, tapi tidak tampil di menu follow up karena sudah Profiling, segmen Pareto/RTP, tidak aktif, atau tidak ada di Weekly Plan.');
        }

        $menu = match ($tahap) {
            DevelopmentFollowupLog::TAHAP_SET_UP_LMS => 'Set Up LMS',
            DevelopmentFollowupLog::TAHAP_TRACKING_PERFORMANCE => 'Tracking Performance (Stand in Line)',
            default => 'Follow Up Development',
        };

        return back()->with('status', $mitra->nama.' dipulihkan, bisa di-follow up lagi mulai FU 1 di menu '.$menu.'.');
    }

    public function edit(Request $request, DevelopmentFollowupLog $followupLog): View
    {
        return view('development-followup.form', [
            'log' => $followupLog,
            'mitraOptions' => $this->scopedMitra($request->user())->orderBy('nama')->get(['id', 'nama', 'kode_mitra']),
            'selectedMitraId' => $followupLog->mitra_id,
            'alasanOptions' => self::ALASAN_KENDALA,
        ]);
    }

    public function update(Request $request, DevelopmentFollowupLog $followupLog): RedirectResponse
    {
        $data = $this->validated($request);
        $mitra = $this->scopedMitra($request->user())->findOrFail($data['mitra_id']);

        $tanggal = Carbon::parse($data['tanggal_fu']);

        // status_followup SENGAJA gak diubah di sini — itu snapshot urutan
        // follow-up ke-berapa PAS dicatat pertama kali, edit cuma betulin
        // field lain (tanggal/catatan/dst), bukan ngulang hitungan eskalasi.
        $followupLog->update([
            ...$data,
            'minggu' => \App\Models\WeekPeriod::resolveWeek($tanggal),
            'total_menit' => $this->hitungTotalMenit($data),
        ]);

        return redirect()->route('growth-specialist.followup.index')->with('status', 'Follow-up berhasil diperbarui.');
    }

    public function destroy(Request $request, DevelopmentFollowupLog $followupLog): RedirectResponse
    {
        $user = $request->user();

        // Cek KAE scope langsung ke mitra-nya (BUKAN scopedMitra() yang
        // roster-nya Profiling-only) -- log ini bisa dari tahap manapun.
        if ($user->role === 'kae') {
            Mitra::where('id', $followupLog->mitra_id)->where('kae_code', $user->kae_code)->firstOrFail();
        }

        $tahap = $followupLog->tahap;
        $followupLog->delete();

        return redirect()->route($this->indexRouteFor($tahap))->with('status', 'Follow-up berhasil dihapus.');
    }

    /** Dipakai destroy() -- balik ke halaman yang sesuai tahap log yang dihapus, bukan selalu ke Follow Up Development (Profiling). */
    private function indexRouteFor(string $tahap): string
    {
        return match ($tahap) {
            DevelopmentFollowupLog::TAHAP_SET_UP_LMS => 'growth-specialist.set-up-lms',
            DevelopmentFollowupLog::TAHAP_TRACKING_PERFORMANCE => 'growth-specialist.tracking-performance.stand-in-line',
            default => 'growth-specialist.followup.index',
        };
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'mitra_id' => ['required', 'exists:mitra,id'],
            'tanggal_fu' => ['required', 'date'],
            'alasan_kendala' => ['nullable', 'string'],
            'catatan' => ['nullable', 'string'],
            'jam_mulai' => ['nullable', 'date_format:H:i'],
            'jam_selesai' => ['nullable', 'date_format:H:i', 'after:jam_mulai'],
        ], [
            'mitra_id.required' => 'Mitra tidak ditemukan, coba muat ulang halaman lalu buka lagi modal Catat Follow-up-nya.',
            'mitra_id.exists' => 'Mitra tidak valid, coba muat ulang halaman lalu buka lagi modal Catat Follow-up-nya.',
        ]);
    }

    private function hitungTotalMenit(array $data): ?int
    {
        if (empty($data['jam_mulai']) || empty($data['jam_selesai'])) {
            return null;
        }

        return Carbon::createFromFormat('H:i', $data['jam_mulai'])
            ->diffInMinutes(Carbon::createFromFormat('H:i', $data['jam_selesai']));
    }

    /**
     * Mitra dari roster Weekly Plan (all-time) + aktif — discope KAE cuma
     * kalau role 'kae', konsisten sama pola GS controller lain. Dipakai
     * buat edit()/update()/destroy() -- ubah/hapus catatan LAMA tetap
     * boleh walau mitra-nya sekarang lagi Red Zone (gak ada hubungannya
     * sama larangan follow-up BARU di bawah).
     */
    private function scopedMitra(User $user)
    {
        return Mitra::where('status', 'aktif')
            ->whereIn('id', WeeklyPlanController::rosterMitraIds())
            ->when($user->role === 'kae', fn ($q) => $q->where('kae_code', $user->kae_code));
    }

    /**
     * Mitra yang boleh di-follow-up BARU di tahap ini -- SELALU ngecualikan
     * mitra yang masih Red Zone DI TAHAP ITU (belum belanja lagi, lihat
     * DevelopmentFollowupLog::mitraIdsSedangRedZone()). Khusus Profiling,
     * ngecualikan juga mitra yang SUDAH masuk Profiling + Pareto/RTP (sama
     * seperti index(), tujuan follow-up ini mendorong mitra masuk
     * Profiling) -- rosternya roster Weekly Plan (scopedMitra()).
     *
     * Set Up LMS/Tracking Performance (Tahap B, 2026-12-01) BELUM punya
     * roster presisi sendiri di controller ini (itu ada di
     * SetUpLmsController/StandInLineController masing-masing) -- cukup cek
     * mitra aktif + scope KAE (superset dari roster tahap manapun), karena
     * tombolnya sendiri cuma muncul di baris yang memang sudah tampil di
     * tabel tahap itu.
     */
    private function scopedMitraBisaDifollowup(User $user, string $tahap)
    {
        if ($tahap === DevelopmentFollowupLog::TAHAP_PROFILING) {
            return $this->scopedMitra($user)
                ->whereDoesntHave('profilGrowth')
                ->whereNotIn('id', $this->mitraIdsParetoAtauRtp())
                ->whereNotIn('id', DevelopmentFollowupLog::mitraIdsSedangRedZone($tahap));
        }

        return Mitra::where('status', 'aktif')
            ->when($user->role === 'kae', fn ($q) => $q->where('kae_code', $user->kae_code))
            ->whereNotIn('id', DevelopmentFollowupLog::mitraIdsSedangRedZone($tahap));
    }

    /**
     * Excel-nya sekarang 1 baris per MITRA (sama kayak tabel di layar),
     * BUKAN 1 baris per follow-up lagi -- biar mitra "Belum FU" (belum
     * punya catatan follow-up sama sekali) tetap kebawa ke Excel, bukan
     * cuma yang udah pernah dicatat, 2026-11-30.
     */
    public function export(Request $request): StreamedResponse
    {
        $rows = $this->rosterRows($request);

        $headers = ['Kode Mitra', 'Nama Mitra', 'Alamat', 'Segmen', 'No. WA', 'KAE', 'Status FU Terakhir', 'Red Zone?', 'Total Follow-up', 'Tanggal FU Terakhir', 'Alasan/Kendala Terakhir', 'Catatan Terakhir'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Follow Up Development');
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:L1')->getFont()->setBold(true);
        $sheet->getStyle('A1:L1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EBE5EF');
        foreach ([14, 24, 28, 12, 16, 10, 16, 10, 12, 16, 24, 40] as $col => $width) {
            $sheet->getColumnDimensionByColumn($col + 1)->setWidth($width);
        }

        $row = 2;
        foreach ($rows as $r) {
            $m = $r->mitra;
            // Penanda Reset/Pulihkan bukan follow-up beneran, gak ikut dihitung.
            $logsFu = $r->logs->where('status_followup', '!=', DevelopmentFollowupLog::STATUS_RESET_MANUAL);
            $lastLog = $logsFu->last();

            $sheet->fromArray([
                $m->kode_mitra,
                $m->nama,
                $m->alamat,
                $r->segmen,
                $m->no_wa,
                $r->kae,
                $r->statusTerakhir,
                $r->sedangRedZone ? 'Ya' : '-',
                $logsFu->count(),
                $lastLog?->tanggal_fu?->format('d/m/Y'),
                $lastLog?->alasan_kendala,
                $lastLog?->catatan,
            ], null, 'A'.$row);
            $row++;
        }

        $filename = 'followup_development_'.now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
