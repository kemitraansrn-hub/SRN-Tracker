<?php

namespace App\Http\Controllers;

use App\Models\DevelopmentFollowupLog;
use App\Models\LmsEnrollment;
use App\Models\LmsStep;
use App\Models\Mitra;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Menu "Red Zone" (Development > Growth Specialist, 2026-12-01) — nampung
 * mitra yang di-Red-Zone-kan (otomatis FU3 ATAU tombol manual, lihat
 * DevelopmentFollowupLog::mitraIdsSedangRedZone()) dari 3 tahap funnel:
 * Profiling, Set Up LMS, Tracking Performance. Tab Set Up LMS & Tracking
 * Performance buat sekarang masih kosong (Tahap B belum dibangun -- belum
 * ada tombol Catat Follow Up/Red Zone di 2 halaman itu), tapi strukturnya
 * sudah siap begitu Tahap B jalan.
 */
class RedZoneController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $profiling = $this->baris(DevelopmentFollowupLog::TAHAP_PROFILING, $user);
        $setUpLms = $this->baris(DevelopmentFollowupLog::TAHAP_SET_UP_LMS, $user)
            ->map(function ($row) {
                $row->langkahBerhenti = $this->langkahBerhentiUntuk($row->mitra->id);

                return $row;
            });
        $trackingPerformance = $this->baris(DevelopmentFollowupLog::TAHAP_TRACKING_PERFORMANCE, $user);

        return view('red-zone.index', [
            'profiling' => $profiling,
            'setUpLms' => $setUpLms,
            'trackingPerformance' => $trackingPerformance,
        ]);
    }

    /**
     * Baris mitra yang sedang Red Zone di 1 tahap -- mitra + KAE + log
     * TERAKHIR (buat kotak teks "Follow Up Terakhir" + bukti chat kalau
     * ada), discope KAE kalau role 'kae' (konsisten pola GS lain).
     *
     * @return Collection<int, object>
     */
    private function baris(string $tahap, User $user): Collection
    {
        $mitraIds = DevelopmentFollowupLog::mitraIdsSedangRedZone($tahap);

        $mitraList = Mitra::whereIn('id', $mitraIds)
            ->when($user->role === 'kae', fn ($q) => $q->where('kae_code', $user->kae_code))
            ->orderBy('nama')
            ->get();

        $logsByMitra = DevelopmentFollowupLog::whereIn('mitra_id', $mitraList->pluck('id'))
            ->where('tahap', $tahap)
            ->orderBy('tanggal_fu')->orderBy('id')
            ->get()
            ->groupBy('mitra_id');

        $kaeMap = User::kaeNameMap();

        return $mitraList->map(fn (Mitra $m) => (object) [
            'mitra' => $m,
            'kae' => $m->kae_code ? ($kaeMap[$m->kae_code] ?? $m->kae_code) : null,
            'lastLog' => $logsByMitra->get($m->id, collect())->last(),
        ]);
    }

    /**
     * Khusus tab Set Up LMS -- "berhenti di langkah X dari Y" per platform
     * yang mitra itu di-enroll (bisa lebih dari satu platform sekaligus).
     *
     * @return array<int, array{platform: string, selesai: int, total: int}>
     */
    private function langkahBerhentiUntuk(int $mitraId): array
    {
        $platformEnrolled = LmsEnrollment::where('mitra_id', $mitraId)->pluck('platform');

        if ($platformEnrolled->isEmpty()) {
            return [];
        }

        $totalPerPlatform = LmsStep::where('aktif', true)
            ->select('platform', DB::raw('count(*) as total'))
            ->groupBy('platform')
            ->pluck('total', 'platform');

        $selesaiPerPlatform = DB::table('lms_step_completions')
            ->join('lms_steps', 'lms_steps.id', '=', 'lms_step_completions.lms_step_id')
            ->where('lms_step_completions.mitra_id', $mitraId)
            ->where('lms_steps.aktif', true)
            ->select('lms_steps.platform', DB::raw('count(*) as selesai'))
            ->groupBy('lms_steps.platform')
            ->pluck('selesai', 'platform');

        return $platformEnrolled->map(fn ($platform) => [
            'platform' => LmsStep::PLATFORMS[$platform] ?? $platform,
            'selesai' => $selesaiPerPlatform[$platform] ?? 0,
            'total' => $totalPerPlatform[$platform] ?? 0,
        ])->values()->all();
    }
}
