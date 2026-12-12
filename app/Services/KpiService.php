<?php

namespace App\Services;

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DevelopmentFollowupLogController;
use App\Http\Controllers\KpiPartnershipComplianceController;
use App\Models\KpiManualValue;
use App\Models\KpiOmsetHistoris;
use App\Models\KpiSetting;
use App\Models\LmsStep;
use App\Models\Mitra;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * KPI Tahap 2 (2026-12-07) -- scorecard per KUARTAL (3 bulan + rata-rata)
 * untuk Manager, Sales Lead, tiap KAE, Partnership & Engagement Lead dan
 * KAE Development.
 *
 * - Target & bobot: tabel kpi_settings, diisi lewat menu Pengaturan KPI.
 *   Bulan tanpa baris memakai baris TERAKHIR sebelumnya (jadi bulan baru
 *   otomatis ikut bulan lalu; mengubah satu bulan tidak mengubah bulan
 *   yang sudah lewat). Belum ada baris sama sekali -> default di
 *   definisi() di bawah.
 * - ACH dihitung otomatis di kode (rumus tetap), kecuali indikator
 *   'manual' => true yang diambil dari kpi_manual_values.
 * - Skor = min(ACH/Target, 1) x Bobot, minimal 0 (Revenue Growth tidak
 *   boleh minus). 'lebih_kecil' => true (On-Time Payment Rate, overdue):
 *   min(Target/ACH, 1) x Bobot.
 * - Kolom rata-rata kuartal ikut Excel user: Revenue Achievement = total
 *   omset / total target; indikator lain = rata-rata ACH dan target dari
 *   bulan yang sudah ada angkanya. Bulan berjalan tetap tampil tapi belum
 *   ikut rata-rata sampai bulannya selesai.
 *
 * Satuan target/ACH: 'rupiah', 'angka' (jumlah mitra), 'persen' (5 = 5%).
 */
class KpiService
{
    /**
     * Daftar jabatan + indikatornya, urut tampil. KAE dibuat otomatis dari
     * user role kae yang punya kae_code (jabatan 'kae_{kode}').
     *
     * @return array<string, array{nama: string, kae_code: ?string, user_id: ?int, indikator: array<string, array<string, mixed>>}>
     */
    public static function definisi(): array
    {
        $revenue = fn (string $lingkup) => [
            'revenue_achievement' => ['label' => 'Revenue Achievement', 'satuan' => 'rupiah', 'default' => [0, 35],
                'hint' => "Omset {$lingkup} (order + omset parsial) ÷ target omset bulan itu"],
            'revenue_growth' => ['label' => 'Revenue Growth', 'satuan' => 'persen', 'default' => [5, 5],
                'hint' => 'Pertumbuhan omset vs bulan yang sama tahun lalu; skor minimal 0'],
        ];
        $otp = fn (float $target, float $bobot) => ['on_time_payment' => ['label' => 'On-Time Payment Rate', 'satuan' => 'persen',
            'default' => [$target, $bobot], 'manual' => true, 'lebih_kecil' => true,
            'hint' => 'Persentase omset yang overdue (isi manual); makin kecil makin bagus']];

        $jabatan = [
            'manager' => ['nama' => 'Sales & Development Manager', 'kae_code' => null, 'user_id' => null, 'indikator' => $revenue('semua KAE') + [
                'running_agent' => ['label' => 'Running Agent Active', 'satuan' => 'angka', 'default' => [200, 35], 'hint' => 'Jumlah mitra yang belanja dalam 1 bulan (semua KAE)'],
            ] + $otp(15, 25)],
            'sales_lead' => ['nama' => 'Sales Lead', 'kae_code' => null, 'user_id' => null, 'indikator' => $revenue('semua KAE') + [
                'running_agent' => ['label' => 'Running Agent Active', 'satuan' => 'angka', 'default' => [200, 35], 'hint' => 'Jumlah mitra yang belanja dalam 1 bulan (semua KAE)'],
            ] + $otp(20, 15) + [
                'visit_effectiveness' => ['label' => 'Visit Effectiveness', 'satuan' => 'persen', 'default' => [100, 10], 'manual' => true,
                    'hint' => 'Visit yang menyelesaikan problem ÷ total visit (isi manual)'],
            ]],
        ];

        foreach (User::where('role', 'kae')->whereNotNull('kae_code')->orderByDesc('name')->get(['id', 'name', 'kae_code']) as $kae) {
            $jabatan['kae_'.$kae->kae_code] = ['nama' => 'KAE '.$kae->name, 'kae_code' => $kae->kae_code, 'user_id' => $kae->id, 'indikator' => $revenue($kae->name) + [
                'running_agent' => ['label' => 'Running Agent Active', 'satuan' => 'angka', 'default' => [0, 35], 'hint' => "Jumlah mitra {$kae->name} yang belanja dalam 1 bulan"],
            ] + $otp(20, 15) + [
                'response_rate' => ['label' => 'Response Rate', 'satuan' => 'persen', 'default' => [100, 10],
                    'hint' => 'Follow up "Terhubung" ÷ total follow up bulan itu'],
            ]];
        }

        // Partnership & Engagement Lead (2026-12-07): LMS, PPM & Revenue
        // Success = angka yang sama dengan KAE Development; Pricing
        // Compliance = "Penyelesaian Kasus" Partnership Compliance; Event
        // Activation manual. Bobot Event Activation 20 (Excel salah kali
        // bobot 10 -- dikonfirmasi user pakai 20 biar total 100).
        $jabatan['partnership_lead'] = ['nama' => 'Partnership & Engagement Lead', 'kae_code' => null, 'user_id' => null, 'indikator' => [
            'lms_setup' => ['label' => 'LMS Set Up', 'satuan' => 'persen', 'default' => [75, 20], 'hint' => 'LMS Lengkap ÷ mitra Profiling, posisi akhir bulan'],
            'ppm_rate' => ['label' => 'Partner Performance Monitoring Rate', 'satuan' => 'persen', 'default' => [75, 20], 'hint' => 'Mitra upload Tracking Performance ÷ LMS Lengkap, posisi akhir bulan'],
            'revenue_success' => ['label' => 'Revenue Success Rate', 'satuan' => 'persen', 'default' => [100, 30], 'hint' => 'Pencapaian Komit Tracker (Total Ach ÷ Total Target Komit)'],
            'event_activation' => ['label' => 'Event Activation', 'satuan' => 'persen', 'default' => [100, 20], 'manual' => true,
                'hint' => 'Event yang menghasilkan insight/action plan ÷ total event (isi manual)'],
            'pricing_compliance' => ['label' => 'Pricing Compliance Rate', 'satuan' => 'persen', 'default' => [85, 10],
                'hint' => 'Kasus Case Closed ÷ (Case Closed + Take Down) di Tracking CP'],
        ]];

        $jabatan['kae_development'] = ['nama' => 'KAE Development', 'kae_code' => null, 'user_id' => null, 'indikator' => [
            'lms_setup' => ['label' => 'LMS Set Up', 'satuan' => 'persen', 'default' => [75, 25], 'hint' => 'LMS Lengkap ÷ mitra Profiling, posisi akhir bulan'],
            'profiling' => ['label' => 'Profiling Mitra', 'satuan' => 'persen', 'default' => [75, 25], 'hint' => 'Mitra Profiling ÷ Jumlah Mitra, posisi akhir bulan'],
            'ppm_rate' => ['label' => 'Partner Performance Monitoring Rate', 'satuan' => 'persen', 'default' => [75, 25], 'hint' => 'Mitra upload Tracking Performance ÷ LMS Lengkap, posisi akhir bulan'],
            'revenue_success' => ['label' => 'Revenue Success Rate', 'satuan' => 'persen', 'default' => [85, 25], 'hint' => 'Pencapaian Komit Tracker (Total Ach ÷ Total Target Komit)'],
        ]];

        // Admin Sales (KPI Tahap 3, 2026-12-07): 3 indikator, SEMUA isi
        // manual (tidak ada datanya di sistem). Kepuasan tim Sales pakai
        // skala 1-5 (target 5), sesuai Excel KPI SMT II 2026.
        $jabatan['admin_sales'] = ['nama' => 'Admin Sales', 'kae_code' => null, 'user_id' => null, 'indikator' => [
            'invoice_terinput' => ['label' => 'Jumlah Invoice Terinput', 'satuan' => 'persen', 'default' => [100, 50], 'manual' => true,
                'hint' => 'Invoice yang diinput setiap hari sesuai deadline (isi manual)'],
            'documentation_accuracy' => ['label' => 'Documentation Accuracy', 'satuan' => 'persen', 'default' => [100, 25], 'manual' => true,
                'hint' => 'Dokumen sesuai SOP dari Reseller Management Lead (isi manual)'],
            'kepuasan_sales' => ['label' => 'Kepuasan Tim Sales', 'satuan' => 'skala', 'default' => [5, 25], 'manual' => true,
                'hint' => 'Rata-rata penilaian tim Sales terhadap kinerja Admin Sales, skala 1-5 (isi manual)'],
        ]];

        return $jabatan;
    }

    /** @return array<int, int> 3 bulan dalam kuartal. */
    public static function bulanKuartal(int $kuartal): array
    {
        return [$kuartal * 3 - 2, $kuartal * 3 - 1, $kuartal * 3];
    }

    /**
     * Target & bobot efektif 1 bulan: [jabatan][indikator] => [target, bobot].
     *
     * @return array<string, array<string, array{0: float, 1: float}>>
     */
    public static function pengaturanBulan(int $bulan, int $tahun, ?array $definisi = null): array
    {
        $definisi ??= self::definisi();
        $periode = $tahun * 12 + $bulan;

        // Baris terakhir <= bulan ini per jabatan+indikator.
        $rows = KpiSetting::whereRaw('tahun * 12 + bulan <= ?', [$periode])
            ->orderBy('tahun')->orderBy('bulan')->get()
            ->keyBy(fn ($r) => $r->jabatan.'|'.$r->indikator);

        $hasil = [];
        foreach ($definisi as $jabatan => $d) {
            foreach ($d['indikator'] as $key => $ind) {
                $row = $rows->get($jabatan.'|'.$key);
                $hasil[$jabatan][$key] = $row ? [(float) $row->target, (float) $row->bobot] : [(float) $ind['default'][0], (float) $ind['default'][1]];
            }
        }

        return $hasil;
    }

    /** @return array<string, array<string, float>> [jabatan][indikator] => nilai manual bulan itu. */
    public static function manualBulan(int $bulan, int $tahun): array
    {
        $hasil = [];
        foreach (KpiManualValue::where('tahun', $tahun)->where('bulan', $bulan)->get() as $r) {
            $hasil[$r->jabatan][$r->indikator] = (float) $r->nilai;
        }

        return $hasil;
    }

    /**
     * Semua scorecard 1 kuartal.
     *
     * @return array<string, array{nama: string, bulan: array<int, int>, rows: array, total: array<int|string, float>}>
     */
    public static function kuartal(int $kuartal, int $tahun): array
    {
        $definisi = self::definisi();
        $bulanList = self::bulanKuartal($kuartal);
        $sekarang = now('Asia/Jakarta')->year * 12 + now('Asia/Jakarta')->month;

        // ACH per bulan per jabatan per indikator (null = belum ada angka).
        $achBulan = [];
        $pengaturan = [];
        foreach ($bulanList as $b) {
            $pengaturan[$b] = self::pengaturanBulan($b, $tahun, $definisi);
            $achBulan[$b] = ($tahun * 12 + $b) <= $sekarang ? self::achBulan($b, $tahun, $definisi) : [];
        }

        $hasil = [];
        foreach ($definisi as $jabatan => $d) {
            $rows = [];
            $total = array_fill_keys([...$bulanList, 'avg'], 0.0);
            foreach ($d['indikator'] as $key => $ind) {
                $sel = [];
                $sumAch = 0.0;
                $sumTarget = 0.0;
                $achList = [];
                $targetList = [];
                foreach ($bulanList as $b) {
                    [$target, $bobot] = $pengaturan[$b][$jabatan][$key];
                    $a = $achBulan[$b][$jabatan][$key] ?? ['ach' => null, 'detail' => null];
                    $sel[$b] = ['target' => $target, 'bobot' => $bobot, 'ach' => $a['ach'], 'detail' => $a['detail'],
                        'kpi' => self::skor($a['ach'], $target, $bobot, $ind['lebih_kecil'] ?? false)];
                    $total[$b] += $sel[$b]['kpi'];
                    // Bulan berjalan belum ikut rata-rata kuartal (angkanya
                    // masih separuh bulan, bikin rata-rata jatuh).
                    if ($a['ach'] !== null && ($tahun * 12 + $b) < $sekarang) {
                        $sumAch += $a['ach'];
                        $sumTarget += $target;
                        $achList[] = $a['ach'];
                        $targetList[] = $target;
                    }
                }

                // Rata-rata kuartal: Revenue Achievement = total/total, lainnya rata-rata.
                $bobotAkhir = $pengaturan[end($bulanList)][$jabatan][$key][1];
                if ($key === 'revenue_achievement') {
                    $avgTarget = $achList ? $sumTarget : $pengaturan[end($bulanList)][$jabatan][$key][0];
                    $avgAch = $achList ? $sumAch : null;
                } else {
                    $avgTarget = $targetList ? array_sum($targetList) / count($targetList) : $pengaturan[end($bulanList)][$jabatan][$key][0];
                    $avgAch = $achList ? array_sum($achList) / count($achList) : null;
                }
                $sel['avg'] = ['target' => $avgTarget, 'bobot' => $bobotAkhir, 'ach' => $avgAch, 'detail' => null,
                    'kpi' => self::skor($avgAch, $avgTarget, $bobotAkhir, $ind['lebih_kecil'] ?? false)];
                $total['avg'] += $sel['avg']['kpi'];

                $rows[$key] = $ind + ['sel' => $sel];
            }

            $hasil[$jabatan] = ['nama' => $d['nama'], 'bulan' => $bulanList, 'rows' => $rows, 'total' => $total,
                'berjalan' => collect($bulanList)->first(fn ($b) => ($tahun * 12 + $b) === $sekarang)];
        }

        return $hasil;
    }

    public static function skor(?float $ach, float $target, float $bobot, bool $lebihKecil = false): float
    {
        if ($ach === null) {
            return 0.0;
        }
        if ($lebihKecil) {
            return $ach <= 0 ? $bobot : max(0, min($target / $ach, 1)) * $bobot;
        }

        return $target > 0 ? max(0, min($ach / $target, 1)) * $bobot : 0.0;
    }

    /**
     * ACH semua jabatan 1 bulan: [jabatan][indikator] => ['ach' => ?float, 'detail' => ?string].
     */
    public static function achBulan(int $bulan, int $tahun, ?array $definisi = null): array
    {
        $definisi ??= self::definisi();
        $manual = self::manualBulan($bulan, $tahun);
        $kaeCodes = collect($definisi)->pluck('kae_code')->filter()->values()->all();

        $omset = self::omsetPerKae($bulan, $tahun, $kaeCodes);
        $omsetLalu = self::omsetPerKae($bulan, $tahun - 1, $kaeCodes);
        $agen = DB::table('orders')->whereYear('tanggal_order', $tahun)->whereMonth('tanggal_order', $bulan)
            ->whereIn('kae_code', $kaeCodes)
            ->groupBy('kae_code')->selectRaw('kae_code, COUNT(DISTINCT mitra_id) as jml')->pluck('jml', 'kae_code');
        // Tim (Manager/Sales Lead) = SEMUA order bulan itu, termasuk yang
        // kae_code-nya kosong/KAE lama (sama dengan total omset Dashboard).
        $agenSemua = DB::table('orders')->whereYear('tanggal_order', $tahun)->whereMonth('tanggal_order', $bulan)
            ->distinct()->count('mitra_id');

        $hasil = [];
        $kaeDev = null;
        foreach ($definisi as $jabatan => $d) {
            if ($jabatan === 'kae_development' || $jabatan === 'partnership_lead') {
                $kaeDev ??= self::kaeDevelopmentBulan($bulan, $tahun);
                $hasil[$jabatan] = $kaeDev;
            }
            if ($jabatan === 'kae_development') {
                continue;
            }
            if ($jabatan === 'partnership_lead') {
                [$cp] = KpiPartnershipComplianceController::computeKpis($bulan, $tahun);
                $kasus = collect($cp)->firstWhere('nama', 'Penyelesaian Kasus');
                $hasil[$jabatan]['pricing_compliance'] = ['ach' => $kasus['realisasi'] ?? null,
                    'detail' => ($kasus['numerator'] ?? 0).' Case Closed dari '.($kasus['denominator'] ?? 0).' kasus selesai'];
                $hasil[$jabatan]['event_activation'] = ['ach' => $manual[$jabatan]['event_activation'] ?? null,
                    'detail' => isset($manual[$jabatan]['event_activation']) ? null : 'Belum diisi di Pengaturan KPI'];

                continue;
            }

            if ($d['kae_code']) {
                $o = $omset['kae'][$d['kae_code']] ?? 0.0;
                $oLalu = $omsetLalu['kae'][$d['kae_code']] ?? 0.0;
                $jmlAgen = (int) ($agen[$d['kae_code']] ?? 0);
            } else {
                $o = $omset['total'];
                $oLalu = $omsetLalu['total'];
                $jmlAgen = $agenSemua;
            }

            $baris = [
                'revenue_achievement' => ['ach' => $o, 'detail' => null],
                'revenue_growth' => ['ach' => $oLalu > 0 ? ($o / $oLalu - 1) * 100 : null,
                    'detail' => 'Rp '.number_format($o, 0, ',', '.').' vs Rp '.number_format($oLalu, 0, ',', '.').' ('.($tahun - 1).')'],
                'running_agent' => ['ach' => (float) $jmlAgen, 'detail' => null],
            ];

            if ($d['user_id']) {
                $fu = DB::table('followup_logs')->where('kae_user_id', $d['user_id'])
                    ->whereYear('tanggal_fu', $tahun)->whereMonth('tanggal_fu', $bulan)
                    ->selectRaw("COUNT(*) as total, COALESCE(SUM(status_followup = 'Terhubung'), 0) as terhubung")->first();
                $baris['response_rate'] = ['ach' => $fu->total > 0 ? $fu->terhubung / $fu->total * 100 : null,
                    'detail' => "{$fu->terhubung} terhubung dari {$fu->total} follow up"];
            }

            foreach ($d['indikator'] as $key => $ind) {
                if ($ind['manual'] ?? false) {
                    $baris[$key] = ['ach' => $manual[$jabatan][$key] ?? null, 'detail' => isset($manual[$jabatan][$key]) ? null : 'Belum diisi di Pengaturan KPI'];
                }
            }

            $hasil[$jabatan] = $baris;
        }

        return $hasil;
    }

    /**
     * Omset 1 bulan per KAE = order (orders.kae_code) + omset parsial KAE
     * itu. Tahun yang ada di kpi_omset_historis (2025) diambil dari sana.
     * 'total' = semua order + semua parsial bulan itu (tidak dibatasi KAE aktif).
     *
     * @return array{kae: array<string, float>, total: float}
     */
    public static function omsetPerKae(int $bulan, int $tahun, array $kaeCodes): array
    {
        $historis = KpiOmsetHistoris::where('tahun', $tahun)->where('bulan', $bulan)->whereIn('kae_code', $kaeCodes)->pluck('omset', 'kae_code');
        if ($historis->isNotEmpty()) {
            $kae = collect($kaeCodes)->mapWithKeys(fn ($k) => [$k => (float) ($historis[$k] ?? 0)])->all();

            return ['kae' => $kae, 'total' => array_sum($kae)];
        }

        $order = DB::table('orders')->whereYear('tanggal_order', $tahun)->whereMonth('tanggal_order', $bulan)
            ->groupBy('kae_code')
            ->selectRaw('kae_code, SUM(total_transaksi) as total')->pluck('total', 'kae_code');
        $parsial = DB::table('omset_parsials')->where('tahun', $tahun)->where('bulan', $bulan)
            ->groupBy('kae_code')->selectRaw('kae_code, SUM(jumlah) as total')->pluck('total', 'kae_code');

        $kae = collect($kaeCodes)->mapWithKeys(fn ($k) => [$k => (float) ($order[$k] ?? 0) + (float) ($parsial[$k] ?? 0)])->all();

        // Total tim = semua order + semua parsial (termasuk tanpa KAE/KAE lama).
        return ['kae' => $kae, 'total' => (float) $order->sum() + (float) $parsial->sum()];
    }

    /**
     * KPI KAE Development 1 bulan -- POSISI PER AKHIR BULAN (keputusan user
     * 2026-12-05): roster, Profiling, LMS & Tracking Performance hanya
     * menghitung data yang tercatat sampai akhir bulan itu (bulan berjalan =
     * sampai sekarang). Mitra di luar Pareto/RTP dan berstatus aktif, sama
     * dengan funnel Dashboard (DashboardController::growthSpecialistData()).
     * Revenue Success Rate = Komit Tracker bulan itu, diambil langsung dari
     * growthSpecialistData() biar sama persis dengan halaman Komit Tracker.
     */
    public static function kaeDevelopmentBulan(int $bulan, int $tahun): array
    {
        $sampai = Carbon::create($tahun, $bulan, 1, 0, 0, 0, 'Asia/Jakarta')->endOfMonth();
        if ($sampai->isFuture()) {
            $sampai = now('Asia/Jakarta');
        }
        $sampaiUtc = $sampai->copy()->utc(); // created_at disimpan UTC
        $periode = $tahun * 12 + $bulan;

        $mitraAktifIds = Mitra::where('status', 'aktif')
            ->whereNotIn('id', DevelopmentFollowupLogController::mitraIdsParetoAtauRtp())
            ->pluck('id');

        // Roster Weekly Plan sampai bulan ini (sama dengan
        // WeeklyPlanController::rosterMitraIds(), tapi dibatasi tanggal).
        $roster = DB::table('target_bulanan')->whereRaw('tahun * 12 + bulan <= ?', [$periode])->pluck('mitra_id')
            ->merge(DB::table('orders')->where('tanggal_order', '<=', $sampai->toDateString())->pluck('mitra_id'))
            ->unique()->intersect($mitraAktifIds)->values();

        $profiling = DB::table('mitra_profil_growth')->whereIn('mitra_id', $roster)
            ->where('created_at', '<=', $sampaiUtc)->count();
        $lmsLengkap = LmsStep::statusByMitra($sampaiUtc)->only($mitraAktifIds->all())
            ->filter(fn ($s) => $s === 'Lengkap')->count();
        $tp = DB::table('tracking_performances')->whereIn('mitra_id', $mitraAktifIds)
            ->where('created_at', '<=', $sampaiUtc)->distinct()->count('mitra_id');

        $gs = DashboardController::growthSpecialistData(true, null, $bulan, $tahun);

        $rasio = fn ($a, $b) => $b > 0 ? $a / $b * 100 : null;

        return [
            'lms_setup' => ['ach' => $rasio($lmsLengkap, $profiling), 'detail' => "{$lmsLengkap} LMS Lengkap dari {$profiling} Profiling"],
            'profiling' => ['ach' => $rasio($profiling, $roster->count()), 'detail' => "{$profiling} Profiling dari {$roster->count()} mitra"],
            'ppm_rate' => ['ach' => $rasio($tp, $lmsLengkap), 'detail' => "{$tp} upload Tracking Performance dari {$lmsLengkap} LMS Lengkap"],
            'revenue_success' => ['ach' => $rasio($gs['totalAchGs'], $gs['totalKomitGs']),
                'detail' => 'Rp '.number_format($gs['totalAchGs'], 0, ',', '.').' dari komit Rp '.number_format($gs['totalKomitGs'], 0, ',', '.')],
        ];
    }
}
