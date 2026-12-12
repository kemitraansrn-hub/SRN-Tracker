<?php

namespace App\Http\Controllers;

use App\Models\KpiManualValue;
use App\Models\KpiOmsetHistoris;
use App\Models\KpiSetting;
use App\Services\KpiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menu "KPI" (2026-12-02) — satu halaman berisi semua KPI tim, ditumpuk
 * per bagian. Semua role yang login (kecuali Finance, dibatasi
 * RestrictFinanceAccess) lihat semua KPI (keputusan user).
 *
 * Sejak KPI Tahap 2 (2026-12-07): Manager, Sales Lead, tiap KAE dan KAE
 * Development tampil PER KUARTAL (3 bulan + rata-rata), dihitung
 * App\Services\KpiService; target/bobot/isian manual lewat halaman
 * Pengaturan KPI (khusus admin, route role:admin). Partnership Compliance
 * masih bulanan (KpiPartnershipComplianceController::computeKpis()) dengan
 * pilihan bulan sendiri di bawah halaman.
 */
class KpiController extends Controller
{
    public function index(Request $request): View
    {
        [$kuartal, $tahun] = self::kuartalDariRequest($request);
        $bulan = max(1, min(12, (int) $request->input('bulan', now('Asia/Jakarta')->month)));
        $tahunPc = max(2000, min(2100, (int) $request->input('tahun_pc', now('Asia/Jakarta')->year)));

        [$kpiCompliance, $totalKasus] = KpiPartnershipComplianceController::computeKpis($bulan, $tahunPc);

        return view('kpi.index', [
            'kuartal' => $kuartal,
            'tahun' => $tahun,
            'scorecards' => KpiService::kuartal($kuartal, $tahun),
            'bulan' => $bulan,
            'tahunPc' => $tahunPc,
            'kpis' => $kpiCompliance,
            'totalKasus' => $totalKasus,
        ]);
    }

    /** Download Excel 1 jabatan, format kuartal (sama dengan tabel di layar). */
    public function export(Request $request, string $jabatan): StreamedResponse
    {
        [$kuartal, $tahun] = self::kuartalDariRequest($request);
        $scorecards = KpiService::kuartal($kuartal, $tahun);
        abort_unless(isset($scorecards[$jabatan]), 404);
        $sc = $scorecards[$jabatan];
        $namaBulan = self::NAMA_BULAN;

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr('KPI '.$sc['nama'], 0, 31));
        $sheet->setCellValue('A1', 'KPI '.$sc['nama'].' — Q'.$kuartal.' '.$tahun);
        $sheet->getStyle('A1')->getFont()->setBold(true);

        $kolom = ['Indikator', 'Bobot', 'Detail'];
        foreach ([...$sc['bulan'], 'avg'] as $b) {
            $kolom[] = $b === 'avg' ? 'Rata-rata Q'.$kuartal : $namaBulan[$b];
        }
        $sheet->fromArray($kolom, null, 'A3');
        $sheet->getStyle('A3:G3')->getFont()->setBold(true);
        $sheet->getStyle('A3:G3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F2F5F9');
        foreach ([34, 8, 12, 22, 22, 22, 22] as $col => $width) {
            $sheet->getColumnDimensionByColumn($col + 1)->setWidth($width);
        }

        $row = 4;
        foreach ($sc['rows'] as $r) {
            foreach (['Target' => 'target', 'ACH' => 'ach', 'KPI' => 'kpi'] as $judul => $field) {
                $isi = [$judul === 'Target' ? $r['label'] : '', $judul === 'Target' ? $r['sel']['avg']['bobot'].'%' : '', $judul];
                foreach ([...$sc['bulan'], 'avg'] as $b) {
                    $nilai = $r['sel'][$b][$field];
                    $isi[] = $field === 'kpi' ? number_format($nilai, 2).'%' : self::formatNilai($nilai, $r['satuan']);
                }
                $sheet->fromArray($isi, null, 'A'.$row);
                $row++;
            }
        }
        $isi = ['Total KPI', '', ''];
        foreach ([...$sc['bulan'], 'avg'] as $b) {
            $isi[] = number_format($sc['total'][$b], 2).'%';
        }
        $sheet->fromArray($isi, null, 'A'.$row);
        $sheet->getStyle('A'.$row.':G'.$row)->getFont()->setBold(true);
        $sheet->getStyle('D4:G'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $filename = 'kpi-'.str_replace('_', '-', $jabatan).'_'.$tahun.'-Q'.$kuartal.'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** Halaman Pengaturan KPI (admin): target, bobot, isian manual 1 bulan + omset tahun lalu per KAE. */
    public function pengaturan(Request $request): View
    {
        $bulan = max(1, min(12, (int) $request->input('bulan', now('Asia/Jakarta')->month)));
        $tahun = max(2000, min(2100, (int) $request->input('tahun', now('Asia/Jakarta')->year)));
        $tahunHistoris = max(2000, min(2100, (int) $request->input('tahun_historis', $tahun - 1)));
        $definisi = KpiService::definisi();
        $kaeList = collect($definisi)->filter(fn ($d) => $d['kae_code'])->mapWithKeys(fn ($d) => [$d['kae_code'] => $d['nama']]);

        return view('kpi.pengaturan', [
            'bulan' => $bulan,
            'tahun' => $tahun,
            'isBulanIni' => $bulan === now('Asia/Jakarta')->month && $tahun === now('Asia/Jakarta')->year,
            'definisi' => $definisi,
            'pengaturan' => KpiService::pengaturanBulan($bulan, $tahun, $definisi),
            'manual' => KpiService::manualBulan($bulan, $tahun),
            'tahunHistoris' => $tahunHistoris,
            'kaeList' => $kaeList,
            'historis' => KpiOmsetHistoris::where('tahun', $tahunHistoris)->get()
                ->mapWithKeys(fn ($r) => [$r->kae_code.'|'.$r->bulan => (float) $r->omset]),
        ]);
    }

    /**
     * Simpan target & bobot + isian manual 1 bulan. Semua indikator
     * disimpan sebagai baris bulan ini, jadi bulan-bulan sebelumnya tidak
     * berubah; bulan sesudahnya yang belum punya baris sendiri ikut angka ini.
     */
    public function simpanPengaturan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulan' => ['required', 'integer', 'between:1,12'],
            'tahun' => ['required', 'integer', 'between:2000,2100'],
            'target' => ['required', 'array'],
            'target.*.*' => ['required', 'numeric', 'min:0', 'max:9999999999999999'],
            'bobot' => ['required', 'array'],
            'bobot.*.*' => ['required', 'numeric', 'min:0', 'max:100'],
            'manual' => ['nullable', 'array'],
            'manual.*.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);

        $definisi = KpiService::definisi();
        $userId = $request->user()->id;

        DB::transaction(function () use ($data, $definisi, $userId) {
            foreach ($definisi as $jabatan => $d) {
                foreach ($d['indikator'] as $key => $ind) {
                    if (isset($data['target'][$jabatan][$key], $data['bobot'][$jabatan][$key])) {
                        KpiSetting::updateOrCreate(
                            ['jabatan' => $jabatan, 'indikator' => $key, 'tahun' => $data['tahun'], 'bulan' => $data['bulan']],
                            ['target' => $data['target'][$jabatan][$key], 'bobot' => $data['bobot'][$jabatan][$key], 'updated_by' => $userId],
                        );
                    }

                    if ($ind['manual'] ?? false) {
                        $kunci = ['jabatan' => $jabatan, 'indikator' => $key, 'tahun' => $data['tahun'], 'bulan' => $data['bulan']];
                        $nilai = $data['manual'][$jabatan][$key] ?? null;
                        if ($nilai === null || $nilai === '') {
                            KpiManualValue::where($kunci)->delete(); // dikosongkan = belum diisi
                        } else {
                            KpiManualValue::updateOrCreate($kunci, ['nilai' => $nilai, 'updated_by' => $userId]);
                        }
                    }
                }
            }
        });

        return redirect()->route('kpi.pengaturan', ['bulan' => $data['bulan'], 'tahun' => $data['tahun']])
            ->with('status', 'Pengaturan KPI '.self::NAMA_BULAN[$data['bulan']].' '.$data['tahun'].' tersimpan.');
    }

    /** Simpan omset per KAE per bulan untuk 1 tahun (dipakai Revenue Growth tahun berikutnya). */
    public function simpanOmsetHistoris(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tahun_historis' => ['required', 'integer', 'between:2000,2100'],
            'omset' => ['required', 'array'],
            'omset.*.*' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999'],
        ]);
        $kaeCodes = collect(KpiService::definisi())->pluck('kae_code')->filter()->all();
        $userId = $request->user()->id;

        DB::transaction(function () use ($data, $kaeCodes, $userId) {
            foreach ($kaeCodes as $kae) {
                for ($b = 1; $b <= 12; $b++) {
                    $kunci = ['kae_code' => $kae, 'tahun' => $data['tahun_historis'], 'bulan' => $b];
                    $nilai = $data['omset'][$kae][$b] ?? null;
                    if ($nilai === null || $nilai === '') {
                        KpiOmsetHistoris::where($kunci)->delete();
                    } else {
                        KpiOmsetHistoris::updateOrCreate($kunci, ['omset' => $nilai, 'updated_by' => $userId]);
                    }
                }
            }
        });

        return redirect()->route('kpi.pengaturan', $request->only(['bulan', 'tahun']) + ['tahun_historis' => $data['tahun_historis']])
            ->with('status', 'Omset '.$data['tahun_historis'].' per KAE tersimpan.');
    }

    public const NAMA_BULAN = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** Tampilan angka sesuai satuan indikator ('rupiah' | 'angka' | 'persen'). */
    public static function formatNilai(?float $nilai, string $satuan): string
    {
        if ($nilai === null) {
            return '—';
        }

        return match ($satuan) {
            'rupiah' => 'Rp '.number_format($nilai, 0, ',', '.'),
            'angka' => number_format($nilai, $nilai == floor($nilai) ? 0 : 1, ',', '.'),
            'skala' => number_format($nilai, $nilai == floor($nilai) ? 0 : 2, ',', '.').' / 5',
            default => number_format($nilai, 2, ',', '.').'%',
        };
    }

    /** @return array{0: int, 1: int} [kuartal, tahun], default kuartal berjalan. */
    private static function kuartalDariRequest(Request $request): array
    {
        return [
            max(1, min(4, (int) $request->input('kuartal', (int) ceil(now('Asia/Jakarta')->month / 3)))),
            max(2000, min(2100, (int) $request->input('tahun', now('Asia/Jakarta')->year))),
        ];
    }

    /**
     * Format Excel seragam semua KPI di menu ini (sama dengan tabel di
     * layar): No, Indikator, Keterangan, Target, ACH, Bobot, KPI + Total.
     * Tiap baris $rows: nama, keterangan, target (teks), ach (angka|null),
     * bobot (angka), kpi (angka).
     */
    public static function downloadExcel(string $judul, string $slug, int $bulan, int $tahun, array $rows): StreamedResponse
    {
        $bulanNama = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$bulan];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr($judul, 0, 31));
        $sheet->setCellValue('A1', $judul.' — '.$bulanNama.' '.$tahun);
        $sheet->mergeCells('A1:G1');
        $sheet->getStyle('A1')->getFont()->setBold(true);

        $sheet->fromArray(['No', 'Indikator', 'Keterangan', 'Target', 'ACH', 'Bobot', 'KPI'], null, 'A3');
        $sheet->getStyle('A3:G3')->getFont()->setBold(true);
        $sheet->getStyle('A3:G3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F2F5F9');
        foreach ([5, 36, 60, 10, 10, 8, 10] as $col => $width) {
            $sheet->getColumnDimensionByColumn($col + 1)->setWidth($width);
        }
        $sheet->getStyle('C:C')->getAlignment()->setWrapText(true);

        $row = 4;
        $total = 0.0;
        foreach (array_values($rows) as $i => $r) {
            $sheet->fromArray([
                $i + 1,
                $r['nama'],
                $r['keterangan'],
                $r['target'],
                $r['ach'] !== null ? number_format($r['ach'], 2).'%' : '—',
                $r['bobot'].'%',
                number_format($r['kpi'], 2).'%',
            ], null, 'A'.$row);
            $total += $r['kpi'];
            $row++;
        }

        $sheet->setCellValue('F'.$row, 'Total KPI');
        $sheet->setCellValue('G'.$row, number_format($total, 2).'%');
        $sheet->getStyle('F'.$row.':G'.$row)->getFont()->setBold(true);
        $sheet->getStyle('D4:G'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $filename = $slug.'_'.$tahun.'-'.str_pad((string) $bulan, 2, '0', STR_PAD_LEFT).'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
