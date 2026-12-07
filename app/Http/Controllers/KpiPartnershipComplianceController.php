<?php

namespace App\Http\Controllers;

use App\Models\CpCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * KPI Partnership Compliance — scorecard bulanan buat tim Compliance,
 * dihitung langsung dari data Tracking CP (bukan input manual). 4 KPI,
 * masing-masing bobot 25%, formula & batas SLA sudah disepakati:
 * - Identifikasi Mitra: mitra_id ATAU nama_mitra_manual keisi / total kasus
 *   bulan itu — manual tetap dihitung "teridentifikasi" karena tim sudah
 *   berhasil menemukan nama mitranya, cuma memang belum ada/ketemu di
 *   Data Mitra (lihat CpCase::namaMitraTampil() yang juga fallback ke
 *   nama_mitra_manual).
 * - Penyelesaian Kasus: Case Closed / (Case Closed + beneran Take Down)
 *   — kasus yang masih Progres/Pengajuan Takedown gak ikut jadi pembagi
 *   soalnya belum "selesai".
 * - SLA Follow Up: FU 1 dilakukan maks H+1 dari tanggal_temuan.
 * - Kelengkapan Dokumentasi: bukti_temuan wajib selalu, bukti_case_close
 *   cuma wajib kalau kasusnya udah Case Closed.
 */
class KpiPartnershipComplianceController extends Controller
{
    /**
     * Sejak 2026-12-02 halaman ini pindah ke menu KPI (KpiController,
     * gabung dengan KPI lain) — URL lama cuma redirect, bulan/tahun ikut.
     */
    public function index(Request $request): RedirectResponse
    {
        // Sejak KPI Tahap 2 'tahun' di halaman KPI = tahun kuartal; tahun
        // Partnership Compliance pakai 'tahun_pc'.
        return redirect()->route('kpi.index', array_filter([
            'bulan' => $request->input('bulan'),
            'tahun_pc' => $request->input('tahun'),
        ]));
    }

    /** Format Excel seragam dengan KPI lain di menu KPI (KpiController::downloadExcel()), 2026-12-02. */
    public function export(Request $request): StreamedResponse
    {
        $bulan = max(1, min(12, (int) $request->input('bulan', now()->month)));
        $tahun = max(2000, min(2100, (int) $request->input('tahun', now()->year)));

        [$kpis] = self::computeKpis($bulan, $tahun);

        $rows = array_map(fn ($kpi) => [
            'nama' => $kpi['nama'],
            'keterangan' => $kpi['keterangan'],
            'target' => $kpi['target_label'],
            'ach' => $kpi['realisasi'],
            'bobot' => $kpi['bobot'],
            'kpi' => round($kpi['kpi'], 2),
        ], $kpis);

        return KpiController::downloadExcel('KPI Partnership Compliance', 'kpi-partnership-compliance', $bulan, $tahun, $rows);
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    public static function computeKpis(int $bulan, int $tahun): array
    {
        $baseQuery = fn () => CpCase::whereYear('tanggal_temuan', $tahun)->whereMonth('tanggal_temuan', $bulan);

        $totalKasus = $baseQuery()->count();
        $pct = fn (int $n, int $d) => $d > 0 ? round($n / $d * 100, 1) : null;

        $mitraTeridentifikasi = $baseQuery()
            ->where(fn ($q) => $q->whereNotNull('mitra_id')->orWhereNotNull('nama_mitra_manual'))
            ->count();

        $caseClosedCount = $baseQuery()->where('status_kasus', 'Case Closed')->count();
        $takenDownCount = $baseQuery()->whereHas('takedownBanding')->count();

        $slaOnTimeCount = $baseQuery()
            ->whereNotNull('follow_up_1_tanggal')
            ->whereRaw('DATEDIFF(follow_up_1_tanggal, tanggal_temuan) <= 1')
            ->count();

        $dokumentasiLengkapCount = $baseQuery()
            ->whereNotNull('bukti_temuan')
            ->where(fn ($q) => $q->where('status_kasus', '!=', 'Case Closed')->orWhereNotNull('bukti_case_close'))
            ->count();

        $kpis = [
            [
                'no' => 1,
                'nama' => 'Identifikasi Mitra',
                'bobot' => 25,
                'target_label' => '>90%',
                'target' => 90,
                'target_op' => '>',
                'realisasi' => $pct($mitraTeridentifikasi, $totalKasus),
                'keterangan' => 'Mengukur kemampuan tim menemukan identitas mitra dari link pelanggaran yang ditemukan. Mitra yang diisi manual (gak ketemu di Data Mitra) tetap dihitung teridentifikasi, selama namanya sudah ditemukan.',
                'rumus' => 'Jumlah kasus dengan Mitra teridentifikasi (dari Data Mitra ATAU diisi manual) ÷ Total kasus bulan ini',
                'numerator' => $mitraTeridentifikasi,
                'denominator' => $totalKasus,
                'numerator_label' => 'kasus mitra teridentifikasi',
                'denominator_label' => 'total kasus',
            ],
            [
                'no' => 2,
                'nama' => 'Penyelesaian Kasus',
                'bobot' => 25,
                'target_label' => '>75%',
                'target' => 75,
                'target_op' => '>',
                'realisasi' => $pct($caseClosedCount, $caseClosedCount + $takenDownCount),
                'keterangan' => 'Mengukur efektivitas follow up tim dalam membuat mitra menaikkan harga sesuai SOP tanpa perlu take down.',
                'rumus' => 'Jumlah kasus Case Closed ÷ (Case Closed + Take Down) — kasus yang masih Progres/berjalan gak ikut dihitung',
                'numerator' => $caseClosedCount,
                'denominator' => $caseClosedCount + $takenDownCount,
                'numerator_label' => 'kasus Case Closed',
                'denominator_label' => 'kasus Case Closed + Take Down',
            ],
            [
                'no' => 3,
                'nama' => 'SLA Follow Up',
                'bobot' => 25,
                'target_label' => '>95%',
                'target' => 95,
                'target_op' => '>',
                'realisasi' => $pct($slaOnTimeCount, $totalKasus),
                'keterangan' => 'Mengukur kecepatan tim dalam melakukan follow up terhadap pelanggaran yang ditemukan.',
                'rumus' => 'Jumlah kasus dengan Follow Up 1 dilakukan maks H+1 dari Tanggal Temuan ÷ Total kasus bulan ini',
                'numerator' => $slaOnTimeCount,
                'denominator' => $totalKasus,
                'numerator_label' => 'kasus FU 1 on-time (≤ H+1)',
                'denominator_label' => 'total kasus',
            ],
            [
                'no' => 4,
                'nama' => 'Kelengkapan Dokumentasi',
                'bobot' => 25,
                'target_label' => '100%',
                'target' => 100,
                'target_op' => '>=',
                'realisasi' => $pct($dokumentasiLengkapCount, $totalKasus),
                'keterangan' => 'Mengukur kedisiplinan tim dalam melengkapi dokumentasi before-after setiap kasus.',
                'rumus' => 'Jumlah kasus dengan Bukti Temuan (wajib selalu) & Bukti Case Close (wajib kalau udah Case Closed) lengkap ÷ Total kasus bulan ini',
                'numerator' => $dokumentasiLengkapCount,
                'denominator' => $totalKasus,
                'numerator_label' => 'kasus dokumentasi lengkap',
                'denominator_label' => 'total kasus',
            ],
        ];

        foreach ($kpis as &$kpi) {
            $kpi['tercapai'] = $kpi['realisasi'] !== null
                && ($kpi['target_op'] === '>' ? $kpi['realisasi'] > $kpi['target'] : $kpi['realisasi'] >= $kpi['target']);
            // Nilai KPI tertimbang, rumus sama dengan KPI Kae Development
            // (menu KPI, 2026-12-02): min(Realisasi / Target, 1) x Bobot.
            $kpi['kpi'] = $kpi['realisasi'] !== null && $kpi['target'] > 0
                ? min($kpi['realisasi'] / $kpi['target'], 1) * $kpi['bobot']
                : 0.0;
        }
        unset($kpi);

        return [$kpis, $totalKasus];
    }
}
