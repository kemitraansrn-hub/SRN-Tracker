<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TargetBulanan;
use App\Models\User;
use App\Services\SpecialDealPerformanceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API read-only untuk Power BI. Semua output = flat JSON array, tanggal
 * "YYYY-MM-DD" (kolom DATE, tanpa konversi jam), nama sudah di-join.
 *
 * Definisi bisnis (disepakati 2026-11-29):
 * - Omset = orders.total_transaksi, tanggal = orders.tanggal_order,
 *   semua status pembayaran ikut (sama dengan Dashboard).
 * - KAE omset = orders.kae_code (sama dengan Dashboard). Kosong -> "-".
 * - Segmen = segmen mitra di menu Special Deal kuartal itu (sama dengan
 *   SpecialDeal::segmenByMitraId() di website); tanpa deal -> "OTHER".
 * - Omset parsial HANYA di omset-bulanan-info (card info), tidak
 *   dicampur ke data per mitra.
 * - Tanpa data pribadi: no HP/WA, alamat, kecamatan, desa, kodepos.
 */
class PowerBiController extends Controller
{
    private const TZ = 'Asia/Jakarta';

    private const NO_KAE = '-';

    private const DEFAULT_PER_PAGE = 5000;

    private const MAX_PER_PAGE = 10000;

    /** 1 baris = 1 tanggal x 1 mitra x 1 KAE. */
    public function omsetHarian(Request $request): JsonResponse
    {
        [$start, $end] = $this->range($request);

        $kae = $this->kaeSql();
        $seg = $this->segmenSql();

        // Baris per order dulu (kae/segmen sudah jadi kolom biasa), baru
        // di-GROUP BY di luar: aman untuk ONLY_FULL_GROUP_BY di production.
        $baris = DB::table('orders as o')
            ->leftJoinSub($this->latestDeals(), 'sd', $this->segmenJoin())
            ->whereBetween('o.tanggal_order', [$start->toDateString(), $end->toDateString()])
            ->selectRaw("o.tanggal_order as tanggal, o.mitra_id,
                $kae as kae_code,
                $seg as segmen,
                o.qty, o.total_transaksi, o.diskon");

        $keys = ['x.tanggal', 'x.mitra_id', 'x.kae_code', 'x.segmen'];
        $query = DB::query()->fromSub($baris, 'x')
            ->groupBy($keys)
            ->orderBy('x.tanggal')->orderBy('x.mitra_id')->orderBy('x.kae_code')->orderBy('x.segmen')
            ->selectRaw('x.tanggal, x.mitra_id, x.kae_code, x.segmen,
                COUNT(*) as jumlah_order,
                SUM(x.qty) as qty,
                SUM(x.total_transaksi) as omset,
                SUM(x.diskon) as diskon');

        return $this->paginated($request, $query, fn ($r) => [
            'tanggal' => $this->date($r->tanggal),
            'mitra_id' => (int) $r->mitra_id,
            'kae_code' => $r->kae_code,
            'segmen' => $r->segmen,
            'jumlah_order' => (int) $r->jumlah_order,
            'qty' => (int) $r->qty,
            'omset' => (float) $r->omset,
            'diskon' => (float) $r->diskon,
        ]);
    }

    /** 1 baris = 1 HARI x 1 mitra x 1 produk (kolom bulan tetap ada). Omset = jumlah subtotal item. */
    public function penjualanProduk(Request $request): JsonResponse
    {
        [$start, $end] = $this->range($request);

        $kae = $this->kaeSql();
        $seg = $this->segmenSql();
        $bulan = "DATE_FORMAT(o.tanggal_order, '%Y-%m-01')";
        $nama = "COALESCE(NULLIF(p.nama, ''), NULLIF(i.nama_produk_raw, ''), '(tanpa nama)')";
        // Brand dari order_items dulu (bukan master produk) -- SAMA dengan
        // SalesOverviewController::buildBrandSegments() di website.
        $brand = "COALESCE(NULLIF(i.brand, ''), NULLIF(p.brand, ''), '(tanpa brand)')";
        // Sama seperti omsetHarian: hitung kolom per item dulu, GROUP BY di luar.
        $baris = DB::table('order_items as i')
            ->join('orders as o', 'o.id', '=', 'i.order_id')
            ->leftJoin('produk as p', 'p.id', '=', 'i.produk_id')
            ->leftJoinSub($this->latestDeals(), 'sd', $this->segmenJoin())
            ->whereBetween('o.tanggal_order', [$start->toDateString(), $end->toDateString()])
            ->selectRaw("DATE(o.tanggal_order) as tanggal, $bulan as bulan, o.mitra_id,
                $kae as kae_code,
                $seg as segmen,
                i.produk_id,
                $nama as produk_nama,
                $brand as brand,
                i.qty, i.subtotal, o.id as order_id");

        // Per HARI (bukan per bulan) supaya Power BI bisa bandingkan MTD vs
        // bulan lalu s.d. tanggal yang sama, seperti DashboardController.
        $keys = ['x.tanggal', 'x.bulan', 'x.mitra_id', 'x.kae_code', 'x.segmen', 'x.produk_id', 'x.produk_nama', 'x.brand'];
        $query = DB::query()->fromSub($baris, 'x')->groupBy($keys);
        foreach ($keys as $k) {
            $query->orderBy($k);
        }
        $query->selectRaw('x.tanggal, x.bulan, x.mitra_id, x.kae_code, x.segmen, x.produk_id, x.produk_nama, x.brand,
                SUM(x.qty) as qty,
                SUM(x.subtotal) as omset_item,
                COUNT(DISTINCT x.order_id) as jumlah_order');

        return $this->paginated($request, $query, fn ($r) => [
            'tanggal' => $r->tanggal,
            'bulan' => $r->bulan,
            'mitra_id' => (int) $r->mitra_id,
            'kae_code' => $r->kae_code,
            'segmen' => $r->segmen,
            'produk_id' => $r->produk_id === null ? null : (int) $r->produk_id,
            'produk_nama' => $r->produk_nama,
            'brand' => $r->brand,
            'qty' => (int) $r->qty,
            'omset_item' => (float) $r->omset_item,
            'jumlah_order' => (int) $r->jumlah_order,
        ]);
    }

    /** 1 baris = 1 bulan x 1 mitra. target_berlaku ikut tier_dipakai. */
    public function targetMitra(Request $request): JsonResponse
    {
        [$start, $end] = $this->range($request);
        $effective = TargetBulanan::effectiveTargetSql('tb');

        $rows = DB::table('target_bulanan as tb')
            ->leftJoin('mitra as m', 'm.id', '=', 'tb.mitra_id')
            ->leftJoinSub($this->latestDeals(), 'sd', function ($join) {
                $join->on('sd.mitra_id', '=', 'tb.mitra_id')
                    ->on('sd.tahun', '=', 'tb.tahun')
                    ->whereRaw('sd.kuartal = CEIL(tb.bulan / 3)');
            })
            ->whereRaw('(tb.tahun * 100 + tb.bulan) BETWEEN ? AND ?', [$this->ym($start), $this->ym($end)])
            ->orderBy('tb.tahun')->orderBy('tb.bulan')->orderBy('tb.mitra_id')
            ->selectRaw("tb.tahun, tb.bulan, tb.mitra_id,
                COALESCE(NULLIF(m.kae_code, ''), ?) as kae_code,
                {$this->segmenSql()} as segmen,
                tb.kategori, tb.komit, tb.target, tb.stretch,
                COALESCE(NULLIF(tb.tier_dipakai, ''), 'target') as tier_dipakai,
                COALESCE($effective, tb.target, 0) as target_berlaku", [self::NO_KAE])
            ->get()
            ->map(fn ($r) => [
                'bulan' => sprintf('%04d-%02d-01', $r->tahun, $r->bulan),
                'mitra_id' => (int) $r->mitra_id,
                'kae_code' => $r->kae_code,
                'segmen' => $r->segmen,
                'kategori' => $r->kategori,
                'komit' => $this->num($r->komit),
                'target' => $this->num($r->target),
                'stretch' => $this->num($r->stretch),
                'tier_dipakai' => $r->tier_dipakai,
                'target_berlaku' => (float) $r->target_berlaku,
            ]);

        return response()->json($rows);
    }

    /**
     * Target run-rate (menu Run Rate). Baris kae_code kosong di DB = target
     * perusahaan -> level "perusahaan", kae_code "ALL". Jangan dijumlah
     * campur: filter level di Power BI.
     */
    public function targetKae(Request $request): JsonResponse
    {
        [$start, $end] = $this->range($request);
        $names = $this->kaeNames();

        $rows = DB::table('run_rate_targets')
            ->whereRaw('(tahun * 100 + bulan) BETWEEN ? AND ?', [$this->ym($start), $this->ym($end)])
            ->orderBy('tahun')->orderBy('bulan')->orderBy('kae_code')
            ->get(['tahun', 'bulan', 'kae_code', 'target'])
            ->map(function ($r) use ($names) {
                $isCompany = ($r->kae_code ?? '') === '';

                return [
                    'bulan' => sprintf('%04d-%02d-01', $r->tahun, $r->bulan),
                    'level' => $isCompany ? 'perusahaan' : 'kae',
                    'kae_code' => $isCompany ? 'ALL' : $r->kae_code,
                    'kae_nama' => $isCompany ? 'Perusahaan' : ($names[$r->kae_code] ?? $r->kae_code),
                    'target' => (float) $r->target,
                ];
            });

        return response()->json($rows);
    }

    /** Info card: omset order asli + omset parsial (input manual) per bulan. */
    public function omsetBulananInfo(Request $request): JsonResponse
    {
        [$start, $end] = $this->range($request);

        $order = DB::table('orders')
            ->whereBetween('tanggal_order', [$start->toDateString(), $end->toDateString()])
            ->groupByRaw("DATE_FORMAT(tanggal_order, '%Y-%m-01')")
            ->selectRaw("DATE_FORMAT(tanggal_order, '%Y-%m-01') as bulan, SUM(total_transaksi) as omset")
            ->pluck('omset', 'bulan');

        $parsial = DB::table('omset_parsials')
            ->whereRaw('(tahun * 100 + bulan) BETWEEN ? AND ?', [$this->ym($start), $this->ym($end)])
            ->groupBy('tahun', 'bulan')
            ->selectRaw('tahun, bulan, SUM(jumlah) as jumlah')
            ->get()
            ->mapWithKeys(fn ($r) => [sprintf('%04d-%02d-01', $r->tahun, $r->bulan) => (float) $r->jumlah]);

        $rows = [];
        for ($m = $start->startOfMonth(); $m <= $end; $m = $m->addMonth()) {
            $key = $m->format('Y-m-01');
            $o = (float) ($order[$key] ?? 0);
            $p = (float) ($parsial[$key] ?? 0);
            $rows[] = [
                'bulan' => $key,
                'omset_order' => $o,
                'omset_parsial' => $p,
                'omset_total' => $o + $p,
            ];
        }

        return response()->json($rows);
    }

    /** Dimensi mitra. Sengaja TANPA no_hp/no_wa/alamat/kecamatan/desa/kodepos. */
    public function mitra(): JsonResponse
    {
        $names = $this->kaeNames();

        $rows = DB::table('mitra')
            ->orderBy('id')
            ->get(['id', 'kode_mitra', 'nama', 'kota', 'provinsi', 'kae_code', 'status'])
            ->map(function ($r) use ($names) {
                $kae = ($r->kae_code ?? '') === '' ? self::NO_KAE : $r->kae_code;

                return [
                    'mitra_id' => (int) $r->id,
                    'kode_mitra' => $r->kode_mitra,
                    'nama' => $r->nama,
                    'kota' => $r->kota,
                    'provinsi' => $r->provinsi,
                    'kae_code' => $kae,
                    'kae_nama' => $names[$kae] ?? $kae,
                    'status' => $r->status,
                ];
            });

        return response()->json($rows);
    }

    public function produk(): JsonResponse
    {
        $rows = DB::table('produk')
            ->orderBy('id')
            ->get(['id', 'kode_sku', 'nama', 'brand', 'kategori', 'harga', 'status'])
            ->map(fn ($r) => [
                'produk_id' => (int) $r->id,
                'kode_sku' => $r->kode_sku,
                'nama' => $r->nama,
                'brand' => $r->brand,
                'kategori' => $r->kategori,
                'harga' => $this->num($r->harga),
                'status' => $r->status,
            ]);

        return response()->json($rows);
    }

    /**
     * Dimensi KAE, termasuk baris "-" (Tanpa KAE) supaya relasi gak blank.
     * target_mitra_aktif = users.target_mitra_aktif (User::kaeTargetAktifMap,
     * sama dengan kartu Pencapaian KAE di Sales Overview).
     */
    public function kae(): JsonResponse
    {
        $targetAktif = User::kaeTargetAktifMap();

        $rows = collect($this->kaeNames())
            ->map(fn ($nama, $code) => [
                'kae_code' => (string) $code,
                'kae_nama' => $nama,
                'target_mitra_aktif' => isset($targetAktif[$code]) ? (int) $targetAktif[$code] : null,
            ])
            ->values();

        return response()->json($rows);
    }

    /**
     * 1 baris = 1 bulan x 1 KAE: jumlah Reaktivasi & New Mitra, dihitung
     * PAKAI SpecialDealPerformanceService::reactivationCandidates() yang
     * sama dengan kartu Pencapaian KAE di Sales Overview (KAE = mitra.kae_code).
     */
    public function reaktivasiKae(Request $request): JsonResponse
    {
        [$start, $end] = $this->range($request);

        $rows = [];
        for ($m = $start->startOfMonth(); $m <= $end; $m = $m->addMonth()) {
            $perKae = SpecialDealPerformanceService::reactivationCandidates($m->month, $m->year)
                ->groupBy(fn ($r) => ($r->kae_code ?? '') === '' ? self::NO_KAE : $r->kae_code);

            foreach ($perKae as $code => $list) {
                $rows[] = [
                    'bulan' => $m->format('Y-m-01'),
                    'kae_code' => (string) $code,
                    'reaktivasi' => $list->where('is_new_mitra', false)->count(),
                    'new_mitra' => $list->where('is_new_mitra', true)->count(),
                ];
            }
        }

        return response()->json($rows);
    }

    // ------------------------------------------------------------------

    /**
     * ?start_date & ?end_date (YYYY-MM-DD). Default: awal bulan 11 bulan
     * lalu s/d hari ini (WIB) = 12 bulan kalender termasuk bulan berjalan.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(Request $request): array
    {
        $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ]);

        $today = CarbonImmutable::now(self::TZ)->startOfDay();
        $end = $request->filled('end_date')
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->input('end_date'), self::TZ)->startOfDay()
            : $today;
        $start = $request->filled('start_date')
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->input('start_date'), self::TZ)->startOfDay()
            : $end->startOfMonth()->subMonths(11);

        if ($start > $end) {
            abort(response()->json(['message' => 'start_date harus sebelum atau sama dengan end_date.'], 422));
        }

        return [$start, $end];
    }

    /**
     * Pagination: ?page=1&per_page=5000 (maks 10000). Body tetap flat
     * array; info halaman di header X-Total-Count / X-Total-Pages /
     * X-Page / X-Per-Page. Power Query cukup loop sampai array kosong.
     */
    private function paginated(Request $request, Builder $query, callable $map): JsonResponse
    {
        $perPage = (int) $request->input('per_page', self::DEFAULT_PER_PAGE);
        $page = (int) $request->input('page', 1);

        $total = DB::query()->fromSub($query, 'x')->count();
        $rows = (clone $query)->forPage($page, $perPage)->get()->map($map)->values();

        return response()->json($rows)->withHeaders([
            'X-Total-Count' => $total,
            'X-Total-Pages' => (int) max(1, ceil($total / $perPage)),
            'X-Page' => $page,
            'X-Per-Page' => $perPage,
        ]);
    }

    /**
     * Segmen per mitra per kuartal dari menu Special Deal — SAMA dengan
     * SpecialDeal::segmenByMitraId() yang dipakai Segmentasi/Forecast/Data
     * Mitra di website: kalau 1 mitra punya >1 deal di kuartal yang sama,
     * yang paling baru diinput (created_at, lalu id) yang dipakai.
     */
    private function latestDeals(): Builder
    {
        return DB::table('special_deals as s1')
            ->whereNotExists(function ($q) {
                $q->from('special_deals as s2')
                    ->whereColumn('s2.mitra_id', 's1.mitra_id')
                    ->whereColumn('s2.tahun', 's1.tahun')
                    ->whereColumn('s2.kuartal', 's1.kuartal')
                    ->where(function ($w) {
                        $w->whereColumn('s2.created_at', '>', 's1.created_at')
                            ->orWhere(function ($x) {
                                $x->whereColumn('s2.created_at', 's1.created_at')->whereColumn('s2.id', '>', 's1.id');
                            });
                    });
            })
            ->select('s1.mitra_id', 's1.tahun', 's1.kuartal', 's1.segmen');
    }

    /** Join deal kuartal yang sama dengan tanggal order. */
    private function segmenJoin(): \Closure
    {
        return function ($join) {
            $join->on('sd.mitra_id', '=', 'o.mitra_id')
                ->whereRaw('sd.tahun = YEAR(o.tanggal_order)')
                ->whereRaw('sd.kuartal = QUARTER(o.tanggal_order)');
        };
    }

    /**
     * Label segmen format lama (SpecialDeal::SEGMEN_LABEL_LAMA). Mitra tanpa
     * deal di kuartal itu (atau segmen di luar daftar) -> "OTHER".
     */
    private function segmenSql(): string
    {
        return "COALESCE(CASE sd.segmen
            WHEN 'PARETO' THEN 'PARETO'
            WHEN 'RTP' THEN 'RTP (ROAD TO PARETO)'
            WHEN 'REGULER' THEN 'REGULER'
            WHEN 'SPECIAL REGULER' THEN 'SPECIAL REGULER'
        END, 'OTHER')";
    }

    private function kaeSql(): string
    {
        return "COALESCE(NULLIF(o.kae_code, ''), '".self::NO_KAE."')";
    }

    /** kae_code => nama KAE, plus "-" => "Tanpa KAE". */
    private function kaeNames(): array
    {
        $map = DB::table('users')
            ->where('role', 'kae')
            ->whereNotNull('kae_code')->where('kae_code', '!=', '')
            ->orderBy('kae_code')
            ->pluck('name', 'kae_code')
            ->all();

        $map[self::NO_KAE] = 'Tanpa KAE';

        return $map;
    }

    private function ym(CarbonImmutable $d): int
    {
        return $d->year * 100 + $d->month;
    }

    private function date($value): string
    {
        return substr((string) $value, 0, 10);
    }

    private function num($value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
