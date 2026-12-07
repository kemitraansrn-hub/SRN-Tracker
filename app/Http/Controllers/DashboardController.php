<?php

namespace App\Http\Controllers;

use App\Models\AkuisisiChannelPerformance;
use App\Models\AkuisisiChannelPerformanceChannel;
use App\Models\CpCase;
use App\Models\LmsStep;
use App\Models\Mitra;
use App\Models\NewMitraFlag;
use App\Models\OmsetParsial;
use App\Models\Order;
use App\Models\RunRateTarget;
use App\Models\TargetBulanan;
use App\Models\TrendSetting;
use App\Services\AchievementStatus;
use App\Services\RunRateService;
use App\Services\SpecialDealPerformanceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();

        $bulan = max(1, min(12, (int) $request->input('bulan', now()->month)));
        $tahun = max(2000, min(2100, (int) $request->input('tahun', now()->year)));
        $now = Carbon::create($tahun, $bulan, 1)->startOfMonth();
        $isBulanIni = $now->isSameMonth(today());

        $canViewAll = $user->canViewAll();
        $kaeCode = $canViewAll ? null : $user->kae_code;
        // Sejak 2026-12-05 parsial per KAE -- card Dashboard nampilin rincian per KAE + totalnya.
        $omsetParsial = $canViewAll ? OmsetParsial::periode($now->month, $now->year) : collect();
        $omsetParsialTotal = (float) $omsetParsial->sum('jumlah');

        // Card "Omset Hari Ini" -- buat cek cepat habis klik Synchronize di
        // menu Import Data, apakah data yang masuk hari itu sudah sesuai.
        // Admin-only (sejalan sama halaman Import Data yang role:admin),
        // selalu "hari ini" beneran jadi otomatis reset tiap ganti tanggal.
        $omsetHariIni = $canViewAll ? Order::omsetHariIni() : null;
        $jumlahOrderHariIni = $canViewAll ? Order::jumlahOrderHariIni() : null;

        $ordersThisMonth = Order::query()
            ->whereYear('tanggal_order', $now->year)
            ->whereMonth('tanggal_order', $now->month)
            ->when(! $canViewAll, fn ($q) => $q->where('orders.kae_code', $user->kae_code));

        $totalOmsetBulanIni = (clone $ordersThisMonth)->sum('total_transaksi');
        $jumlahOrderBulanIni = (clone $ordersThisMonth)->count();

        $companyTarget = $canViewAll ? RunRateTarget::companyTarget($now->month, $now->year) : null;
        $companyAchPct = $companyTarget ? round($totalOmsetBulanIni / $companyTarget * 100, 1) : null;

        $prevMonthRef = $now->copy()->subMonthNoOverflow();
        // Bulan berjalan: bandingkan 1 s/d hari ini bulan ini vs 1 s/d hari
        // yang sama bulan lalu (day-count matching, bukan sebulan penuh vs
        // sebulan penuh). Sempat dipotong ke H-1 (kemarin) 2026-11-20 karena
        // waktu itu data hari ini cuma dari upload Order Harian manual yang
        // suka telat H+1 -- sejak tombol Synchronize ada (menu Import Data,
        // narik langsung dari Perpack real-time), data hari ini sudah bisa
        // lengkap begitu di-sync, jadi potongan H-1 itu dicabut lagi hari
        // yang sama (2026-11-20, permintaan eksplisit user). Bulan lain
        // (histori/masa depan): tetap bandingkan sebulan penuh vs sebulan
        // penuh seperti biasa, gak kena logic day-count ini.
        $dayCap = $isBulanIni ? min(today()->day, $prevMonthRef->daysInMonth) : $prevMonthRef->daysInMonth;
        $mtdLalu = $dayCap > 0
            ? Order::query()
                ->whereBetween('tanggal_order', [
                    $prevMonthRef->copy()->startOfMonth(),
                    $prevMonthRef->copy()->startOfMonth()->addDays($dayCap - 1)->endOfDay(),
                ])
                ->when(! $canViewAll, fn ($q) => $q->where('kae_code', $user->kae_code))
                ->sum('total_transaksi')
            : 0.0;
        // Sisi bulan ini dipotong ke tanggal yang sama dgn $dayCap (bulan
        // berjalan = sampai hari ini, sudah termasuk) -- untuk bulan
        // berjalan nilainya jadi sama dengan $totalOmsetBulanIni, variabel
        // terpisah ini tetap dipakai supaya bulan histori/masa depan juga
        // konsisten day-count-matched terhadap $mtdLalu di atas.
        $mtdIniDipotong = $isBulanIni
            ? ($dayCap > 0
                ? (clone $ordersThisMonth)->whereDate('tanggal_order', '<=', $now->copy()->startOfMonth()->addDays($dayCap - 1))->sum('total_transaksi')
                : 0.0)
            : $totalOmsetBulanIni;
        // Growth ikutin Total Real + Parsial (bukan cuma omset database),
        // biar persentasenya cerminin pencapaian real yang sebenarnya —
        // permintaan eksplisit 2026-10-16. $omsetParsial null kalau belum
        // diisi admin atau yang lihat bukan canViewAll, jadi otomatis balik
        // ke omset real polos kayak sebelumnya.
        $mtdIniTermasukParsial = $mtdIniDipotong + $omsetParsialTotal;
        $mtdGrowthPct = $mtdLalu > 0 ? round((($mtdIniTermasukParsial - $mtdLalu) / $mtdLalu) * 100, 1) : null;

        $adaTargetBulanIni = TargetBulanan::where('bulan', $now->month)->where('tahun', $now->year)->exists();

        $tigaTarget = null;
        $specialDealPerformance = collect();
        $reactivationCandidates = collect();

        if ($adaTargetBulanIni) {
            $tigaTarget = DB::table('target_bulanan')
                ->join('mitra', 'mitra.id', '=', 'target_bulanan.mitra_id')
                ->where('target_bulanan.bulan', $now->month)
                ->where('target_bulanan.tahun', $now->year)
                ->when(! $canViewAll, fn ($q) => $q->where('mitra.kae_code', $user->kae_code))
                ->selectRaw('SUM(target_bulanan.komit) as komit, SUM(target_bulanan.target) as target, SUM(target_bulanan.stretch) as stretch')
                ->first();

            $specialDealPerformance = SpecialDealPerformanceService::summary($now->month, $now->year, $kaeCode);
            $reactivationCandidates = SpecialDealPerformanceService::reactivationCandidates($now->month, $now->year, $kaeCode);
        }

        $pencapaianTigaTier = null;
        if ($tigaTarget) {
            $pctFor = fn ($v) => $v > 0 ? round($totalOmsetBulanIni / $v * 100, 1) : null;
            $pencapaianTigaTier = [
                'komit' => ['target' => (float) $tigaTarget->komit, 'pct' => $pctFor((float) $tigaTarget->komit)],
                'target' => ['target' => (float) $tigaTarget->target, 'pct' => $pctFor((float) $tigaTarget->target)],
                'stretch' => ['target' => (float) $tigaTarget->stretch, 'pct' => $pctFor((float) $tigaTarget->stretch)],
            ];
        }

        $runRateTargetBulanan = $canViewAll
            ? $companyTarget
            : RunRateTarget::kaeTarget($now->month, $now->year, $user->kae_code);

        // "Minggu berjalan" cuma relevan buat bulan yang sedang berlangsung —
        // bulan histori/masa depan gak punya highlight minggu aktif.
        $currentWeekLabel = $isBulanIni ? \App\Models\WeekPeriod::resolveWeek(today()) : null;

        // End date of each W1-W4, from the admin-configured Periode
        // Mingguan for this month; falls back to a plain 7-day chunk
        // (day 7/14/21/end-of-month) for any week not configured yet.
        $configuredWeeks = \App\Models\WeekPeriod::forMonth($now->month, $now->year)->keyBy('minggu');
        $daysInMonth = $now->daysInMonth;
        $weekEndDate = [];
        foreach ([1, 2, 3, 4] as $w) {
            $configured = $configuredWeeks->get('W'.$w);
            $weekEndDate[$w] = $configured
                ? $configured->tanggal_selesai->copy()
                : $now->copy()->startOfMonth()->addDays(min($w * 7, $daysInMonth) - 1);
        }

        $runRateWeekly = null;
        if ($runRateTargetBulanan) {
            $weekTarget = $runRateTargetBulanan / 4;
            $runRateWeekly = [];
            foreach ([1, 2, 3, 4] as $w) {
                $cumTarget = round($weekTarget * $w);
                $cumActual = (clone $ordersThisMonth)
                    ->whereDate('tanggal_order', '<=', $weekEndDate[$w]->toDateString())
                    ->sum('total_transaksi');
                $runRateWeekly[$w] = [
                    'target' => $cumTarget,
                    'run_rate' => $cumActual,
                    'growth' => $cumTarget > 0 ? round((($cumActual - $cumTarget) / $cumTarget) * 100, 2) : null,
                ];
            }
        }

        $topMitra = (clone $ordersThisMonth)
            ->join('mitra', 'mitra.id', '=', 'orders.mitra_id')
            ->selectRaw('mitra.id, mitra.nama, mitra.kode_mitra, SUM(orders.total_transaksi) as total')
            ->groupBy('mitra.id', 'mitra.nama', 'mitra.kode_mitra')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        // Bulan berjalan: tampilkan SEMUA order hari ini (bukan dibatasi 8)
        // -- sebelumnya limit(8) diurutkan by tanggal_order bikin bingung
        // kalau hari ini order-nya lebih dari 8 (semua sama tanggalnya,
        // cuma sebagian yang kelihatan, kesannya data gak update padahal
        // cuma kepotong). Bulan lain (histori): tetap 8 terbaru seperti
        // semula, karena "hari ini" gak relevan buat bulan yang sudah lewat.
        $orderTerbaru = $isBulanIni
            ? (clone $ordersThisMonth)->with('mitra')->whereDate('tanggal_order', today())->latest('id')->get()
            : (clone $ordersThisMonth)->with('mitra')->latest('tanggal_order')->limit(8)->get();

        $runRate = $canViewAll ? RunRateService::mitraActiveTable($now->year, $now->month) : null;

        $trendCard = null;
        $activeTrend = TrendSetting::active();

        if ($activeTrend) {
            $omsetTrendIni = Order::query()
                ->whereBetween('tanggal_order', [$activeTrend->ini_mulai->copy()->startOfDay(), $activeTrend->ini_selesai->copy()->endOfDay()])
                ->when(! $canViewAll, fn ($q) => $q->where('kae_code', $user->kae_code))
                ->sum('total_transaksi');

            $omsetTrendLalu = Order::query()
                ->whereBetween('tanggal_order', [$activeTrend->lalu_mulai->copy()->startOfDay(), $activeTrend->lalu_selesai->copy()->endOfDay()])
                ->when(! $canViewAll, fn ($q) => $q->where('kae_code', $user->kae_code))
                ->sum('total_transaksi');

            $trendCard = [
                'label' => $activeTrend->label ?: 'Perbandingan Periode',
                'omset_ini' => $omsetTrendIni,
                'growth' => $omsetTrendLalu > 0 ? round((($omsetTrendIni - $omsetTrendLalu) / $omsetTrendLalu) * 100, 2) : null,
            ];
        }

        // Dashboard Development, tim Partnership Compliance — ringkasan kasus
        // Cutting Price bulan yang sama dengan filter Bulan/Tahun di atas.
        // Toko Besar/Kecil ngikutin ambang batas yang sama kayak
        // CpCase::statusToko() (terlaris >= 1000), kasus yang terlaris-nya
        // belum keisi gak masuk ke Besar maupun Kecil.
        $cpBaseQuery = fn () => CpCase::whereYear('tanggal_temuan', $now->year)->whereMonth('tanggal_temuan', $now->month);

        $totalKasusCp = $cpBaseQuery()->count();
        $kasusTokoBesarCount = $cpBaseQuery()->where('terlaris', '>=', 1000)->count();
        $kasusTokoKecilCount = $cpBaseQuery()->whereNotNull('terlaris')->where('terlaris', '<', 1000)->count();
        $kasusTokoBelumDiketahuiCount = $totalKasusCp - $kasusTokoBesarCount - $kasusTokoKecilCount;

        $pctTokoBesar = $totalKasusCp > 0 ? round($kasusTokoBesarCount / $totalKasusCp * 100, 2) : null;
        $pctTokoKecil = $totalKasusCp > 0 ? round($kasusTokoKecilCount / $totalKasusCp * 100, 2) : null;

        $avgPctCpTokoBesar = $kasusTokoBesarCount > 0
            ? round((float) $cpBaseQuery()->where('terlaris', '>=', 1000)->selectRaw('AVG((harga_sop - harga_pelanggaran) / harga_sop * 100) as v')->value('v'), 2)
            : null;
        $avgPctCpTokoKecil = $kasusTokoKecilCount > 0
            ? round((float) $cpBaseQuery()->whereNotNull('terlaris')->where('terlaris', '<', 1000)->selectRaw('AVG((harga_sop - harga_pelanggaran) / harga_sop * 100) as v')->value('v'), 2)
            : null;

        $avgHargaPelanggaranTokoBesar = $kasusTokoBesarCount > 0
            ? round($cpBaseQuery()->where('terlaris', '>=', 1000)->avg('harga_pelanggaran'))
            : null;
        $avgHargaPelanggaranTokoKecil = $kasusTokoKecilCount > 0
            ? round($cpBaseQuery()->whereNotNull('terlaris')->where('terlaris', '<', 1000)->avg('harga_pelanggaran'))
            : null;

        $platformBreakdownCp = $cpBaseQuery()
            ->select('platform', DB::raw('COUNT(*) as jumlah'))
            ->groupBy('platform')
            ->orderByDesc('jumlah')
            ->get();
        $topPlatformCp = $platformBreakdownCp->first()?->platform;

        $topSkuCp = $cpBaseQuery()
            ->whereNotNull('produk_id')
            ->join('produk', 'produk.id', '=', 'cp_cases.produk_id')
            ->select('produk.nama as nama_produk', DB::raw('COUNT(*) as jumlah'))
            ->groupBy('produk.id', 'produk.nama')
            ->orderByDesc('jumlah')
            ->limit(5)
            ->get();

        // Scoping Growth Specialist SENGAJA beda dari $canViewAll yang
        // dipakai bagian Sales di atas — $canViewAll berbasis
        // admin/head/finance/compliance/supervisor/manager (buat data
        // Sales), sedangkan semua halaman Growth Specialist asli (Set Up
        // LMS, Komit Tracker, dst — lihat scopedMitra() di controllernya
        // masing-masing) cuma nge-scope buat role 'kae' secara eksplisit,
        // role lain (termasuk 'growth_specialist', yang gak masuk
        // $canViewAll() sama sekali) lihat semua mitra. Pakai $canViewAll
        // di sini bikin akun role growth_specialist (gak punya kae_code)
        // jatuh ke scope kosong — bug yang dilaporkan user 2026-10-08.
        $growthSpecialist = self::growthSpecialistData($user->role !== 'kae', $user->kae_code, $now->month, $now->year);

        $akuisisiPeriode = $this->resolveAkuisisiPeriode($request);
        $akuisisiChannelPerformance = $this->akuisisiChannelPerformanceData(
            $akuisisiPeriode['dariTahun'], $akuisisiPeriode['dariBulan'],
            $akuisisiPeriode['sampaiTahun'], $akuisisiPeriode['sampaiBulan']
        );

        return view('dashboard', [
            'trendCard' => $trendCard,
            'companyTarget' => $companyTarget,
            'companyAchPct' => $companyAchPct,
            'mtdIni' => $mtdIniDipotong,
            'mtdLalu' => $mtdLalu,
            'mtdGrowthPct' => $mtdGrowthPct,
            'dayCap' => $dayCap,
            'omsetParsial' => $omsetParsial,
            'omsetParsialTotal' => $omsetParsialTotal,
            'omsetHariIni' => $omsetHariIni,
            'jumlahOrderHariIni' => $jumlahOrderHariIni,
            'totalOmsetBulanIni' => $totalOmsetBulanIni,
            'jumlahOrderBulanIni' => $jumlahOrderBulanIni,
            'adaTargetBulanIni' => $adaTargetBulanIni,
            'pencapaianTigaTier' => $pencapaianTigaTier,
            'specialDealPerformance' => $specialDealPerformance,
            'reactivationCandidates' => $reactivationCandidates,
            'bulanIni' => $now->month,
            'tahunIni' => $now->year,
            'isBulanIni' => $isBulanIni,
            'runRateWeekly' => $runRateWeekly,
            'runRateWeekEndDate' => $weekEndDate,
            'currentWeekLabel' => $currentWeekLabel,
            'topMitra' => $topMitra,
            'orderTerbaru' => $orderTerbaru,
            'runRate' => $runRate,
            'periodeLabel' => $now->translatedFormat('F Y'),
            'totalKasusCp' => $totalKasusCp,
            'kasusTokoBesarCount' => $kasusTokoBesarCount,
            'kasusTokoKecilCount' => $kasusTokoKecilCount,
            'kasusTokoBelumDiketahuiCount' => $kasusTokoBelumDiketahuiCount,
            'pctTokoBesar' => $pctTokoBesar,
            'pctTokoKecil' => $pctTokoKecil,
            'avgPctCpTokoBesar' => $avgPctCpTokoBesar,
            'avgPctCpTokoKecil' => $avgPctCpTokoKecil,
            'avgHargaPelanggaranTokoBesar' => $avgHargaPelanggaranTokoBesar,
            'avgHargaPelanggaranTokoKecil' => $avgHargaPelanggaranTokoKecil,
            'platformBreakdownCp' => $platformBreakdownCp,
            'topPlatformCp' => $topPlatformCp,
            'topSkuCp' => $topSkuCp,
            'gs' => $growthSpecialist,
            'akuisisiChannelPerformance' => $akuisisiChannelPerformance,
            'akuisisiPeriode' => $akuisisiPeriode,
        ]);
    }

    /**
     * Filter periode Dashboard > Akuisisi -- independen dari filter
     * bulan/tahun global (dipakai Sales & Development). Dua mode:
     * 'kuartal' (Kuartal 1-4 + Tahun) atau 'bulan' (rentang Dari-Sampai,
     * input <input type="month">, boleh beda tahun & lintas berapa pun
     * bulan). Dipakai bareng sama index() (render) & download() (export)
     * biar query param-nya konsisten.
     */
    private function resolveAkuisisiPeriode(Request $request): array
    {
        $mode = $request->input('akuisisi_mode') === 'kuartal' ? 'kuartal' : 'bulan';

        if ($mode === 'bulan') {
            [$dariTahun, $dariBulan] = $this->parseYm($request->input('akuisisi_dari'), now()->format('Y-m'));
            [$sampaiTahun, $sampaiBulan] = $this->parseYm($request->input('akuisisi_sampai'), now()->format('Y-m'));

            if ($sampaiTahun * 12 + $sampaiBulan < $dariTahun * 12 + $dariBulan) {
                [$dariBulan, $sampaiBulan] = [$sampaiBulan, $dariBulan];
                [$dariTahun, $sampaiTahun] = [$sampaiTahun, $dariTahun];
            }

            $kuartal = (int) ceil($dariBulan / 3);
            $tahun = $dariTahun;
            $label = Carbon::create($dariTahun, $dariBulan, 1)->translatedFormat('M Y')
                .($dariTahun === $sampaiTahun && $dariBulan === $sampaiBulan ? '' : ' – '.Carbon::create($sampaiTahun, $sampaiBulan, 1)->translatedFormat('M Y'));
        } else {
            $tahun = max(2000, min(2100, (int) $request->input('akuisisi_tahun', now()->year)));
            $kuartal = max(1, min(4, (int) $request->input('akuisisi_kuartal', (int) ceil(now()->month / 3))));
            $dariBulan = ($kuartal - 1) * 3 + 1;
            $dariTahun = $tahun;
            $sampaiBulan = $dariBulan + 2;
            $sampaiTahun = $tahun;
            $label = 'Kuartal '.$kuartal.' '.$tahun.' ('
                .Carbon::create($tahun, $dariBulan, 1)->translatedFormat('M').'–'
                .Carbon::create($tahun, $sampaiBulan, 1)->translatedFormat('M').')';
        }

        return [
            'mode' => $mode,
            'kuartal' => $kuartal,
            'tahun' => $tahun,
            'dariBulan' => $dariBulan,
            'dariTahun' => $dariTahun,
            'sampaiBulan' => $sampaiBulan,
            'sampaiTahun' => $sampaiTahun,
            'dariInput' => sprintf('%04d-%02d', $dariTahun, $dariBulan),
            'sampaiInput' => sprintf('%04d-%02d', $sampaiTahun, $sampaiBulan),
            'label' => $label,
        ];
    }

    /** @return array{0: int, 1: int} [tahun, bulan] dari string "YYYY-MM", fallback kalau kosong/rusak. */
    private function parseYm(?string $value, string $fallback): array
    {
        if (! preg_match('/^(\d{4})-(\d{1,2})$/', (string) $value, $m)) {
            preg_match('/^(\d{4})-(\d{1,2})$/', $fallback, $m);
        }

        return [max(2000, min(2100, (int) $m[1])), max(1, min(12, (int) $m[2]))];
    }

    public function downloadAkuisisiChannelPerformance(Request $request): StreamedResponse
    {
        abort_unless(Auth::user()->canViewAll(), 403, 'Anda tidak punya akses ke halaman ini.');

        $akuisisiPeriode = $this->resolveAkuisisiPeriode($request);
        $data = $this->akuisisiChannelPerformanceData(
            $akuisisiPeriode['dariTahun'], $akuisisiPeriode['dariBulan'],
            $akuisisiPeriode['sampaiTahun'], $akuisisiPeriode['sampaiBulan']
        );

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Performa Channel');

        $headers = ['Channel', 'Lead', 'Prospect', 'Closing', 'Konv. Closing by Lead (%)', 'Konv. Closing by Prospect (%)', 'Biaya', 'CAC', 'Investasi Mitra'];
        $sheet->fromArray($headers, null, 'A1', true);
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);

        $r = 2;
        foreach ($data['rows'] as $row) {
            $sheet->fromArray([
                $row['name'], $row['lead'], $row['prospect'], $row['closing'],
                $row['konv_lead'], $row['konv_prospect'], $row['biaya'], $row['cac'], $row['investasi_mitra'],
            ], null, 'A'.$r, true);
            $r++;
        }

        $t = $data['totals'];
        $sheet->fromArray([
            'Total', $t['lead'], $t['prospect'], $t['closing'], $t['konv_lead'], $t['konv_prospect'], $t['biaya'], $t['cac'], $t['investasi_mitra'],
        ], null, 'A'.$r, true);
        $sheet->getStyle('A'.$r.':I'.$r)->getFont()->setBold(true);

        foreach (range('A', 'I') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filenamePeriode = $akuisisiPeriode['mode'] === 'kuartal'
            ? 'Q'.$akuisisiPeriode['kuartal'].'_'.$akuisisiPeriode['tahun']
            : $akuisisiPeriode['dariInput'].'_sd_'.$akuisisiPeriode['sampaiInput'];
        $filename = 'performa_channel_'.$filenamePeriode.'_'.now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Dashboard > Akuisisi -- funnel Lead/Prospect/Closing per channel,
     * dijumlahkan dari $dariTahun/$dariBulan sampai $sampaiTahun/$sampaiBulan
     * (inklusif, boleh lintas tahun -- dipakai baik buat mode Kuartal
     * maupun mode Bulan di resolveAkuisisiPeriode()). Angkanya semua input
     * manual (lihat AkuisisiChannelPerformanceController & menu Akuisisi >
     * Performa Channel), cuma konversi closing (by lead & by prospect) dan
     * CAC yang dihitung di sini dari jumlah angka manual tsb.
     */
    private function akuisisiChannelPerformanceData(int $dariTahun, int $dariBulan, int $sampaiTahun, int $sampaiBulan): array
    {
        $channels = AkuisisiChannelPerformanceChannel::where('is_active', true)->orderBy('sort_order')->get();

        $awal = $dariTahun * 12 + $dariBulan;
        $akhir = $sampaiTahun * 12 + $sampaiBulan;

        $perf = AkuisisiChannelPerformance::whereRaw('(tahun * 12 + bulan) between ? and ?', [$awal, $akhir])
            ->whereIn('channel_id', $channels->pluck('id'))
            ->get()->groupBy('channel_id');

        $calc = function (int $lead, int $prospect, int $closing, float $biaya, float $investasiMitra) {
            return [
                'lead' => $lead,
                'prospect' => $prospect,
                'closing' => $closing,
                'biaya' => $biaya,
                'investasi_mitra' => $investasiMitra,
                'konv_lead' => $lead > 0 ? round($closing / $lead * 100, 1) : null,
                'konv_prospect' => $prospect > 0 ? round($closing / $prospect * 100, 1) : null,
                'cac' => $closing > 0 ? round($biaya / $closing) : null,
            ];
        };

        $rows = $channels->map(function (AkuisisiChannelPerformanceChannel $channel) use ($perf, $calc) {
            $d = $perf->get($channel->id, collect());

            return [
                'name' => $channel->name,
                ...$calc((int) $d->sum('lead'), (int) $d->sum('prospect'), (int) $d->sum('closing'), (float) $d->sum('biaya'), (float) $d->sum('investasi_mitra')),
            ];
        });

        $totals = $calc(
            (int) $rows->sum('lead'),
            (int) $rows->sum('prospect'),
            (int) $rows->sum('closing'),
            (float) $rows->sum('biaya'),
            (float) $rows->sum('investasi_mitra'),
        );

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * Dashboard > Development > Growth Specialist (2026-10-08, scoping
     * diperbaiki 2026-10-08). Set Up LMS & Tracking Performance mitra unik =
     * snapshot all-time (progress/status, bukan transaksi bulanan, jadi gak
     * ikut filter Bulan/Tahun) — Komit Tracker & Status Belanja TETAP ikut
     * $bulan/$tahun (bulan berjalan) sesuai permintaan user. Semua
     * dilingkupi mitraAktifIds biar funnel-nya nested konsisten (tiap tahap
     * adalah subset tahap sebelumnya).
     *
     * $scopeBebas = TRUE berarti lihat SEMUA mitra (gak di-scope KAE).
     * SENGAJA bukan $canViewAll() milik bagian Sales (admin/head/finance/
     * compliance/supervisor/manager) — semua halaman Growth Specialist asli
     * (SetUpLmsController::scopedMitra(), StandInLineController,
     * TrackingPerformanceController) cuma nge-scope KAE buat role 'kae'
     * secara eksplisit, role lain (termasuk 'growth_specialist', yang gak
     * masuk canViewAll() sama sekali) lihat semua mitra. Pakai canViewAll()
     * di sini bikin akun role growth_specialist (gak punya kae_code) jatuh
     * ke scope kosong — itu bug yang dilaporkan user, sudah diperbaiki.
     *
     * Formula roster Komit Tracker & status belanja SENGAJA diduplikasi dari
     * KomitTrackerController::rosterMitraIds()/buildRows() (keduanya
     * private) — kalau formula di sana berubah, update juga di sini.
     */
    public static function growthSpecialistData(bool $scopeBebas, ?string $kaeCode, int $bulan, int $tahun): array
    {
        // Funnel + KPI Growth Specialist SENGAJA di luar mitra Pareto/RTP
        // (2026-12-02, permintaan user) -- mitra segmen itu bukan garapan
        // Growth Specialist (sama kayak Follow Up Development). Kecuali
        // Revenue/Komit Tracker (kartu + KPI Revenue Success Rate) yang tetap
        // ambil roster Komit Tracker apa adanya biar angkanya sama persis
        // dengan halaman Komit Tracker.
        $mitraParetoRtpIds = DevelopmentFollowupLogController::mitraIdsParetoAtauRtp();
        $mitraAktifIds = Mitra::where('status', 'aktif')
            ->when(! $scopeBebas, fn ($q) => $q->where('kae_code', $kaeCode))
            ->whereNotIn('id', $mitraParetoRtpIds)
            ->pluck('id');

        // --- Jumlah Mitra (tahap funnel paling atas, 2026-12-02) = roster
        // Weekly Plan all-time (WeeklyPlanController::rosterMitraIds(),
        // 2026-11-27) yang aktif & bukan Pareto/RTP. Profiling = dari situ,
        // berapa yang berhasil masuk Profiling (whereHas profilGrowth, sama
        // kriteria GrowthSpecialistController::index()).
        $rosterWeeklyPlanIds = \App\Http\Controllers\WeeklyPlanController::rosterMitraIds()->intersect($mitraAktifIds)->values();
        $totalMitraProfiling = Mitra::whereIn('id', $rosterWeeklyPlanIds)->whereHas('profilGrowth')->count();

        // --- Set Up LMS: status ringkas per mitra + breakdown ---
        $lmsStatusByMitra = LmsStep::statusByMitra()->only($mitraAktifIds->all());
        $totalMitraLms = $lmsStatusByMitra->count();
        $lmsStatusCounts = $lmsStatusByMitra->countBy();

        // --- Tracking Performance: mitra unik (all-time) ---
        $totalMitraUnikTp = DB::table('tracking_performances')
            ->whereIn('mitra_id', $mitraAktifIds)
            ->pluck('mitra_id')->unique()->count();

        // --- Komit Tracker: roster = Lengkap LMS DAN pernah ada di Tracking Performance ---
        $trackingMitraIdsAll = DB::table('tracking_performances')->distinct()->pluck('mitra_id');
        // Pakai mitra aktif TERMASUK Pareto/RTP (lihat catatan di atas).
        $mitraAktifSemuaIds = Mitra::where('status', 'aktif')
            ->when(! $scopeBebas, fn ($q) => $q->where('kae_code', $kaeCode))
            ->pluck('id');
        $komitRosterIds = LmsStep::mitraIdsLengkap()->intersect($trackingMitraIdsAll)->intersect($mitraAktifSemuaIds)->values();

        $totalKomitGs = (float) TargetBulanan::where('bulan', $bulan)->where('tahun', $tahun)
            ->whereIn('mitra_id', $komitRosterIds)->sum('komit');
        $totalAchGs = (float) DB::table('orders')->whereIn('mitra_id', $komitRosterIds)
            ->whereYear('tanggal_order', $tahun)->whereMonth('tanggal_order', $bulan)
            ->sum('total_transaksi');
        $totalPctAchGs = $totalKomitGs > 0 ? round($totalAchGs / $totalKomitGs * 100, 1) : null;

        $targetByMitraGs = TargetBulanan::where('bulan', $bulan)->where('tahun', $tahun)
            ->whereIn('mitra_id', $komitRosterIds)->get()->keyBy('mitra_id');
        $realisasiByMitraGs = DB::table('orders')
            ->whereIn('mitra_id', $komitRosterIds)
            ->whereYear('tanggal_order', $tahun)->whereMonth('tanggal_order', $bulan)
            ->groupBy('mitra_id')->selectRaw('mitra_id, SUM(total_transaksi) as total')
            ->pluck('total', 'mitra_id');

        $statusBelanjaCounts = $komitRosterIds->countBy(function ($mitraId) use ($targetByMitraGs, $realisasiByMitraGs) {
            $target = $targetByMitraGs->get($mitraId);
            $effectiveTarget = $target ? $target->effectiveTarget() : 0.0;
            $pencapaian = (float) ($realisasiByMitraGs[$mitraId] ?? 0);
            $pctVsEffective = $effectiveTarget > 0 ? round($pencapaian / $effectiveTarget * 100, 1) : 0.0;

            return AchievementStatus::resolveWeeklyPlan($pencapaian, $effectiveTarget, $pctVsEffective);
        });

        $statusBelanjaLegend = collect(['belum-belanja', 'kurang', 'mendekati', 'tercapai', 'over-ro'])
            ->map(fn ($key) => [
                'key' => $key,
                'label' => AchievementStatus::label($key),
                'color' => AchievementStatus::color($key),
                'count' => $statusBelanjaCounts->get($key, 0),
            ])
            ->filter(fn ($s) => $s['count'] > 0)
            ->values();

        // Tahap funnel "Tercapai Target" -- roster Komit Tracker TANPA
        // Pareto/RTP biar tetap nested di bawah "Upload Tracking Performance".
        $funnelTercapai = $komitRosterIds->intersect($mitraAktifIds)
            ->filter(function ($mitraId) use ($targetByMitraGs, $realisasiByMitraGs) {
                $target = $targetByMitraGs->get($mitraId);
                $effectiveTarget = $target ? $target->effectiveTarget() : 0.0;
                $pencapaian = (float) ($realisasiByMitraGs[$mitraId] ?? 0);
                $pctVsEffective = $effectiveTarget > 0 ? round($pencapaian / $effectiveTarget * 100, 1) : 0.0;

                return in_array(AchievementStatus::resolveWeeklyPlan($pencapaian, $effectiveTarget, $pctVsEffective), ['tercapai', 'over-ro'], true);
            })
            ->count();

        // Tiap tahap funnel sekarang punya 2 link: done_url (sudah, persis
        // di tahap ini) dan todo_url (belum, dari roster yang sama) — beda
        // dari sebelumnya yang cuma 1 url + drop_off ke tahap BERIKUTNYA.
        // Lihat masing-masing controller tujuan (GrowthSpecialistController
        // ?funnel_status=, SetUpLmsController ?tab=semua&status=,
        // StandInLineController ?belum_upload=, KomitTrackerController
        // status_belanja[]=) buat detail filter yang bikin link ini PAS
        // sama angka $count di sini, 2026-11-27.
        $funnelStages = [
            [
                'label' => 'Jumlah Mitra',
                'count' => $rosterWeeklyPlanIds->count(),
                'done_url' => route('growth-specialist.profiling-mitra'),
                'todo_url' => route('growth-specialist.profiling-mitra', ['funnel_status' => 'belum']),
                'todo_label' => 'belum masuk Profiling',
            ],
            [
                'label' => 'Profiling',
                'count' => $totalMitraProfiling,
                'done_url' => route('growth-specialist.profiling-mitra', ['funnel_status' => 'sudah']),
                'todo_url' => route('growth-specialist.profiling-mitra', ['funnel_status' => 'belum']),
                'todo_label' => 'belum masuk Profiling',
            ],
            [
                'label' => 'Masuk Set Up LMS',
                'count' => $totalMitraLms,
                'done_url' => route('growth-specialist.set-up-lms', ['tab' => 'semua']),
                'todo_url' => route('growth-specialist.set-up-lms', ['tab' => 'semua', 'status' => 'belum-masuk']),
                'todo_label' => 'belum masuk Set Up LMS',
            ],
            [
                'label' => 'LMS Lengkap',
                'count' => $lmsStatusCounts->get('Lengkap', 0),
                'done_url' => route('growth-specialist.set-up-lms', ['tab' => 'semua', 'status' => 'Lengkap']),
                'todo_url' => route('growth-specialist.set-up-lms', ['tab' => 'semua', 'status' => 'belum-lengkap']),
                'todo_label' => 'belum Lengkap LMS',
            ],
            [
                'label' => 'Upload Tracking Performance',
                'count' => $totalMitraUnikTp,
                'done_url' => route('growth-specialist.tracking-performance'),
                'todo_url' => route('growth-specialist.tracking-performance.stand-in-line', ['belum_upload' => 1]),
                'todo_label' => 'belum upload Tracking Performance',
            ],
            [
                'label' => 'Tercapai Target',
                'count' => $funnelTercapai,
                'done_url' => route('growth-specialist.komit-tracker', ['status_belanja' => [AchievementStatus::label('tercapai'), AchievementStatus::label('over-ro')]]),
                'todo_url' => route('growth-specialist.komit-tracker', ['status_belanja' => [AchievementStatus::label('kurang'), AchievementStatus::label('mendekati'), AchievementStatus::label('belum-belanja')]]),
                'todo_label' => 'belum tercapai target bulan ini',
            ],
        ];

        $totalPctProfiling = $rosterWeeklyPlanIds->count() > 0 ? round($totalMitraProfiling / $rosterWeeklyPlanIds->count() * 100, 1) : null;

        // --- KPI Kae Development (2026-12-02), ditampilkan di menu KPI
        // (KpiController), bukan di Dashboard. Target & bobot SENGAJA
        // dipatok di sini (keputusan user, belum perlu form). ACH = rasio
        // "dari tahap atas" sama persis dengan persen funnel; Revenue = %
        // pencapaian Komit Tracker (total omset / total komit, rupiah).
        // KPI tiap baris = min(ACH / Target, 1) x Bobot.
        $rasio = fn ($a, $b) => $b > 0 ? $a / $b * 100 : 0.0;
        $lmsLengkap = $lmsStatusCounts->get('Lengkap', 0);
        $kpiRows = collect([
            ['label' => 'LMS Set Up', 'target' => 75, 'ach' => $rasio($lmsLengkap, $totalMitraProfiling),
                'hint' => "{$lmsLengkap} LMS Lengkap dari {$totalMitraProfiling} Profiling"],
            ['label' => 'Profiling Mitra', 'target' => 75, 'ach' => $rasio($totalMitraProfiling, $rosterWeeklyPlanIds->count()),
                'hint' => "{$totalMitraProfiling} Profiling dari {$rosterWeeklyPlanIds->count()} mitra"],
            ['label' => 'Partner Performance Monitoring Rate', 'target' => 75, 'ach' => $rasio($totalMitraUnikTp, $lmsLengkap),
                'hint' => "{$totalMitraUnikTp} upload Tracking Performance dari {$lmsLengkap} LMS Lengkap"],
            ['label' => 'Revenue Success Rate', 'target' => 85, 'ach' => $rasio($totalAchGs, $totalKomitGs),
                'hint' => 'Pencapaian Komit Tracker (omset ÷ komit)'],
        ])->map(function ($r) {
            $r['bobot'] = 25;
            $r['kpi'] = $r['target'] > 0 ? min($r['ach'] / $r['target'], 1) * $r['bobot'] : 0.0;

            return $r;
        });

        return [
            'totalMitraWeeklyPlan' => $rosterWeeklyPlanIds->count(),
            'totalMitraProfiling' => $totalMitraProfiling,
            'totalPctProfiling' => $totalPctProfiling,
            'totalMitraLms' => $totalMitraLms,
            'lmsStatusCounts' => $lmsStatusCounts,
            'totalMitraUnikTp' => $totalMitraUnikTp,
            'komitRosterCount' => $komitRosterIds->count(),
            'totalKomitGs' => $totalKomitGs,
            'totalAchGs' => $totalAchGs,
            'totalPctAchGs' => $totalPctAchGs,
            'statusBelanjaLegend' => $statusBelanjaLegend,
            'statusBelanjaTotal' => $komitRosterIds->count(),
            'funnelStages' => $funnelStages,
            'kpiRows' => $kpiRows,
            'kpiTotal' => $kpiRows->sum('kpi'),
        ];
    }

    public function toggleNewMitra(Request $request, Mitra $mitra): RedirectResponse
    {
        $bulan = (int) $request->input('bulan');
        $tahun = (int) $request->input('tahun');

        $flag = NewMitraFlag::where('mitra_id', $mitra->id)->where('bulan', $bulan)->where('tahun', $tahun)->first();

        if ($flag) {
            $flag->delete();
        } else {
            NewMitraFlag::create([
                'mitra_id' => $mitra->id,
                'bulan' => $bulan,
                'tahun' => $tahun,
                'flagged_by' => $request->user()->id,
            ]);
        }

        return redirect()->route('dashboard');
    }
}
