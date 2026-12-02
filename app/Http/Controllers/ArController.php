<?php

namespace App\Http\Controllers;

use App\Models\ArPayment;
use App\Models\ArReceivable;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * "Data Piutang / AR": admin picks an already-confirmed order and records
 * the real transaction total (total_transaksi — entered manually, since
 * the real transaction amount isn't the same as orders.total_transaksi and
 * isn't captured anywhere else in the system) plus how much of it is still
 * owed (jumlah AR is entered manually too — it doesn't have to equal
 * total_transaksi, e.g. when part was already paid cash) plus a shipping
 * date (tanggal_kirim, entered manually) that the due date is computed
 * from: tanggal_kirim + 14 or 30 days. Payments are logged one at a time (cicilan),
 * and the AR is "Lunas" once payments cover jumlah_ar. Admin does the
 * initial input; KAE can view and record payments for their own mitra only.
 */
class ArController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $orderResults = collect();
        if ($user->canViewAll() && ($request->filled('cari_no_order') || $request->filled('cari_mitra') || $request->filled('cari_dari') || $request->filled('cari_sampai'))) {
            $orderResults = Order::query()
                ->with('mitra:id,nama,kode_mitra')
                ->whereDoesntHave('arReceivable')
                ->when($request->filled('cari_no_order'), fn ($q) => $q->where('no_order', 'like', '%'.$request->input('cari_no_order').'%'))
                ->when($request->filled('cari_mitra'), fn ($q) => $q->whereHas('mitra', fn ($qq) => $qq->where('nama', 'like', '%'.$request->input('cari_mitra').'%')))
                ->when($request->filled('cari_dari'), fn ($q) => $q->whereDate('tanggal_order', '>=', $request->input('cari_dari')))
                ->when($request->filled('cari_sampai'), fn ($q) => $q->whereDate('tanggal_order', '<=', $request->input('cari_sampai')))
                ->orderByDesc('tanggal_order')
                ->limit(50)
                ->get();
        }

        $arList = $this->buildArList($user, $request->input('kae_code'));

        $belumLunas = $arList->where('lunas', false);
        $jatuhTempo = $belumLunas->where('jatuh_tempo_flag', true);
        $belumJatuhTempo = $belumLunas->where('jatuh_tempo_flag', false);

        $totalSisa = $belumLunas->sum('sisa_ar');
        $jatuhTempoSisa = $jatuhTempo->sum('sisa_ar');
        $belumJatuhTempoSisa = $belumJatuhTempo->sum('sisa_ar');
        $totalCount = $belumLunas->count();
        $jatuhTempoCount = $jatuhTempo->count();
        $belumJatuhTempoCount = $belumJatuhTempo->count();

        $pct = fn ($part, $whole) => $whole > 0 ? round($part / $whole * 100, 1) : null;

        $stats = [
            'total_count' => $totalCount,
            'total_sisa' => $totalSisa,
            'jatuh_tempo_count' => $jatuhTempoCount,
            'jatuh_tempo_sisa' => $jatuhTempoSisa,
            'jatuh_tempo_pct' => $pct($jatuhTempoSisa, $totalSisa),
            'belum_jatuh_tempo_count' => $belumJatuhTempoCount,
            'belum_jatuh_tempo_sisa' => $belumJatuhTempoSisa,
            'belum_jatuh_tempo_pct' => $pct($belumJatuhTempoSisa, $totalSisa),
        ];

        $agingBuckets = collect(['1-14', '15-30', '31-60', '61+'])->map(function ($bucket) use ($jatuhTempo, $jatuhTempoSisa, $pct) {
            $rows = $jatuhTempo->where('aging_bucket', $bucket);
            $sisa = $rows->sum('sisa_ar');

            return [
                'bucket' => $bucket,
                'count' => $rows->count(),
                'sisa' => $sisa,
                'pct' => $pct($sisa, $jatuhTempoSisa),
            ];
        });

        $status = $request->input('status');
        $arList = $arList
            ->when($status === 'belum-lunas', fn ($c) => $c->where('lunas', false))
            ->when($status === 'lunas', fn ($c) => $c->where('lunas', true))
            ->when($status === 'jatuh-tempo', fn ($c) => $c->where('jatuh_tempo_flag', true))
            ->sortBy([['jatuh_tempo_flag', 'desc'], ['tanggal_jatuh_tempo', 'asc']])
            ->values();

        return view('ar.index', [
            'orderResults' => $orderResults,
            'arList' => $arList,
            'stats' => $stats,
            'agingBuckets' => $agingBuckets,
            'kaeOptions' => $user->canViewAll() ? User::where('role', 'kae')->orderBy('name')->get() : collect(),
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, ArReceivable> */
    private function buildArList($user, ?string $kaeCodeFilter = null): \Illuminate\Support\Collection
    {
        return ArReceivable::with(['order.mitra:id,nama,kode_mitra,kae_code', 'payments.creator:id,name'])
            ->when(! $user->canViewAll(), fn ($q) => $q->whereHas('order.mitra', fn ($qq) => $qq->where('kae_code', $user->kae_code)))
            ->when($user->canViewAll() && $kaeCodeFilter, fn ($q) => $q->whereHas('order.mitra', fn ($qq) => $qq->where('kae_code', $kaeCodeFilter)))
            ->get()
            ->map(function ($ar) {
                $ar->sisa_ar = $ar->sisa();
                $ar->lunas = $ar->isLunas();
                $ar->jatuh_tempo_flag = $ar->isJatuhTempo();
                $ar->hari_terlambat = $ar->hariTerlambat();
                $ar->sisa_hari = $ar->sisaHari();
                $ar->aging_bucket = $ar->agingBucket();

                return $ar;
            });
    }

    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        $status = $request->input('status');

        $arList = $this->buildArList($user, $request->input('kae_code'))
            ->when($status === 'belum-lunas', fn ($c) => $c->where('lunas', false))
            ->when($status === 'lunas', fn ($c) => $c->where('lunas', true))
            ->when($status === 'jatuh-tempo', fn ($c) => $c->where('jatuh_tempo_flag', true))
            ->sortBy([['jatuh_tempo_flag', 'desc'], ['tanggal_jatuh_tempo', 'asc']])
            ->values();

        $statusLabel = fn ($ar) => $ar->lunas ? 'Lunas' : ($ar->jatuh_tempo_flag ? 'Jatuh Tempo' : 'Belum Jatuh Tempo');
        $kaeNameByCode = User::where('role', 'kae')->whereNotNull('kae_code')->pluck('name', 'kae_code');

        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        // Sheet 1: satu baris per AR (ringkasan) — jumlah, sudah dibayar,
        // sisa, jatuh tempo, status.
        $sheetAr = $spreadsheet->createSheet();
        $sheetAr->setTitle('Piutang');
        $headersAr = ['Kode Mitra', 'Nama Mitra', 'KAE', 'No Order', 'Tanggal Order', 'Tanggal Kirim', 'Total Transaksi', 'Jumlah AR', 'Total Dibayar', 'Sisa AR', 'Tanggal Input', 'Termin (hari)', 'Tambahan Tempo (hari)', 'Tanggal Jatuh Tempo', 'Status', 'Hari Terlambat', 'Jumlah Cicilan'];
        $sheetAr->fromArray($headersAr, null, 'A1', true);
        $sheetAr->getStyle('A1:Q1')->getFont()->setBold(true);
        $sheetAr->getStyle('A1:Q1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EBE5EF');

        $r = 2;
        foreach ($arList as $ar) {
            $mitra = $ar->order->mitra;
            $sheetAr->fromArray([
                $mitra->kode_mitra ?? '—',
                $mitra->nama ?? '—',
                $kaeNameByCode[$mitra->kae_code ?? ''] ?? ($mitra->kae_code ?? '—'),
                $ar->order->no_order,
                optional($ar->order->tanggal_order)->format('d/m/Y'),
                $ar->tanggal_kirim->format('d/m/Y'),
                (float) $ar->total_transaksi,
                (float) $ar->jumlah_ar,
                $ar->totalDibayar(),
                $ar->sisa_ar,
                $ar->tanggal_input->format('d/m/Y'),
                (int) $ar->jatuh_tempo_hari,
                $ar->tambahan_tempo_hari ? (int) $ar->tambahan_tempo_hari : '-',
                $ar->tanggal_jatuh_tempo->format('d/m/Y'),
                $statusLabel($ar),
                $ar->hari_terlambat,
                $ar->payments->count(),
            ], null, 'A'.$r, true);
            $sheetAr->setCellValueExplicit('D'.$r, $ar->order->no_order, DataType::TYPE_STRING);
            $r++;
        }
        foreach (range('A', 'Q') as $col) {
            $sheetAr->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 2: satu baris per CICILAN (detail pembayaran).
        $sheetCicilan = $spreadsheet->createSheet();
        $sheetCicilan->setTitle('Cicilan');
        $headersCicilan = ['Kode Mitra', 'Nama Mitra', 'No Order', 'Cicilan Ke', 'Tanggal Bayar', 'Jumlah Bayar', 'Dicatat Oleh'];
        $sheetCicilan->fromArray($headersCicilan, null, 'A1', true);
        $sheetCicilan->getStyle('A1:G1')->getFont()->setBold(true);
        $sheetCicilan->getStyle('A1:G1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EBE5EF');

        $r = 2;
        foreach ($arList as $ar) {
            $mitra = $ar->order->mitra;
            foreach ($ar->payments as $p) {
                $sheetCicilan->fromArray([
                    $mitra->kode_mitra ?? '—',
                    $mitra->nama ?? '—',
                    $ar->order->no_order,
                    $p->cicilan_ke,
                    $p->tanggal_bayar->format('d/m/Y'),
                    (float) $p->jumlah_bayar,
                    $p->creator->name ?? '—',
                ], null, 'A'.$r, true);
                $sheetCicilan->setCellValueExplicit('C'.$r, $ar->order->no_order, DataType::TYPE_STRING);
                $r++;
            }
        }
        foreach (range('A', 'G') as $col) {
            $sheetCicilan->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'Data_Piutang_'.now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'exists:orders,id'],
            'total_transaksi' => ['required', 'integer', 'min:1'],
            'tanggal_kirim' => ['required', 'date'],
            'jumlah_ar' => ['required', 'integer', 'min:1'],
            'jatuh_tempo_hari' => ['required', 'in:14,30'],
            'tambahan_tempo_hari' => ['nullable', 'in:7,14,30'],
        ]);

        // Opsi "Tidak ada" di select kirim string kosong '', bukan null --
        // ternormalisasi di sini biar gak nyoba insert '' ke kolom integer.
        $data['tambahan_tempo_hari'] = $data['tambahan_tempo_hari'] ?: null;

        if (ArReceivable::where('order_id', $data['order_id'])->exists()) {
            return back()->withErrors(['order_id' => 'Order ini sudah punya data AR.']);
        }

        $totalTempoHari = (int) $data['jatuh_tempo_hari'] + (int) $data['tambahan_tempo_hari'];

        ArReceivable::create([
            'order_id' => $data['order_id'],
            'total_transaksi' => $data['total_transaksi'],
            'tanggal_kirim' => $data['tanggal_kirim'],
            'jumlah_ar' => $data['jumlah_ar'],
            'tanggal_input' => now()->toDateString(),
            'jatuh_tempo_hari' => $data['jatuh_tempo_hari'],
            'tambahan_tempo_hari' => $data['tambahan_tempo_hari'],
            'tanggal_jatuh_tempo' => Carbon::parse($data['tanggal_kirim'])->addDays($totalTempoHari)->toDateString(),
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('ar.index')->with('status', 'Data AR berhasil disimpan.');
    }

    public function update(Request $request, ArReceivable $arReceivable): RedirectResponse
    {
        $arReceivable->loadMissing('payments');
        $sudahDibayar = (int) $arReceivable->totalDibayar();

        $data = $request->validate([
            'total_transaksi' => ['required', 'integer', 'min:1'],
            'tanggal_kirim' => ['required', 'date'],
            'jumlah_ar' => ['required', 'integer', 'min:'.max(1, $sudahDibayar)],
            'jatuh_tempo_hari' => ['required', 'in:14,30'],
            'tambahan_tempo_hari' => ['nullable', 'in:7,14,30'],
        ], [
            'jumlah_ar.min' => 'Jumlah AR tidak boleh kurang dari total yang sudah dibayar (Rp'.number_format($sudahDibayar, 0, ',', '.').').',
        ]);

        $data['tambahan_tempo_hari'] = $data['tambahan_tempo_hari'] ?: null;
        $totalTempoHari = (int) $data['jatuh_tempo_hari'] + (int) $data['tambahan_tempo_hari'];

        $arReceivable->update([
            'total_transaksi' => $data['total_transaksi'],
            'tanggal_kirim' => $data['tanggal_kirim'],
            'jumlah_ar' => $data['jumlah_ar'],
            'jatuh_tempo_hari' => $data['jatuh_tempo_hari'],
            'tambahan_tempo_hari' => $data['tambahan_tempo_hari'],
            'tanggal_jatuh_tempo' => Carbon::parse($data['tanggal_kirim'])->addDays($totalTempoHari)->toDateString(),
        ]);

        return redirect()->route('ar.index')->with('status', 'Data AR berhasil diperbarui.');
    }

    public function pay(Request $request, ArReceivable $arReceivable): RedirectResponse
    {
        $user = $request->user();
        $arReceivable->loadMissing('order.mitra', 'payments');

        if (! $user->canViewAll() && $arReceivable->order->mitra->kae_code !== $user->kae_code) {
            throw new HttpException(403, 'Kamu tidak punya akses ke AR mitra ini.');
        }

        if ($arReceivable->isLunas()) {
            return back()->withErrors(['jumlah_bayar' => 'AR ini sudah lunas.']);
        }

        $data = $request->validate([
            'jumlah_bayar' => ['required', 'integer', 'min:1', 'max:'.(int) $arReceivable->sisa()],
            'tanggal_bayar' => ['required', 'date'],
            'bukti_bayar' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $arReceivable->payments()->create([
            'cicilan_ke' => $arReceivable->payments->count() + 1,
            'jumlah_bayar' => $data['jumlah_bayar'],
            'tanggal_bayar' => $data['tanggal_bayar'],
            'bukti_bayar' => $request->hasFile('bukti_bayar') ? $request->file('bukti_bayar')->store('ar-bukti-bayar', 'public') : null,
            'created_by' => $user->id,
        ]);

        return redirect()->route('ar.index')->with('status', 'Pembayaran AR berhasil dicatat.');
    }

    public function destroy(ArReceivable $arReceivable): RedirectResponse
    {
        $arReceivable->delete();

        return redirect()->route('ar.index')->with('status', 'Data AR berhasil dihapus.');
    }

    public function deletePayment(Request $request, ArPayment $payment): RedirectResponse
    {
        $user = $request->user();
        $payment->loadMissing('arReceivable.order.mitra');
        $arReceivable = $payment->arReceivable;

        if (! $user->canViewAll() && $arReceivable->order->mitra->kae_code !== $user->kae_code) {
            throw new HttpException(403, 'Kamu tidak punya akses ke AR mitra ini.');
        }

        DB::transaction(function () use ($payment, $arReceivable) {
            if ($payment->bukti_bayar) {
                Storage::disk('public')->delete($payment->bukti_bayar);
            }

            $payment->delete();

            $arReceivable->payments()->orderBy('cicilan_ke')->get()
                ->values()
                ->each(fn ($p, $i) => $p->update(['cicilan_ke' => $i + 1]));
        });

        return redirect()->route('ar.index')->with('status', 'Cicilan berhasil dihapus.');
    }
}
