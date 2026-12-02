<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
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
 * Nambah KPI baru: hitung angkanya di method static controller/service
 * aslinya, oper ke view di sini, lalu tambah satu <section> di
 * resources/views/kpi/index.blade.php.
 *
 * - KPI Kae Development: dari DashboardController::growthSpecialistData()
 *   (sama persis dengan funnel Dashboard), selalu semua mitra (bukan
 *   di-scope per KAE) karena ini KPI tim.
 * - KPI Partnership Compliance: dari KpiPartnershipComplianceController::
 *   computeKpis() (halaman lamanya sekarang redirect ke sini).
 */
class KpiController extends Controller
{
    public function index(Request $request): View
    {
        $bulan = max(1, min(12, (int) $request->input('bulan', now()->month)));
        $tahun = max(2000, min(2100, (int) $request->input('tahun', now()->year)));

        $gs = DashboardController::growthSpecialistData(true, null, $bulan, $tahun);
        [$kpiCompliance, $totalKasus] = KpiPartnershipComplianceController::computeKpis($bulan, $tahun);

        return view('kpi.index', [
            'bulan' => $bulan,
            'tahun' => $tahun,
            'isBulanIni' => $bulan === now()->month && $tahun === now()->year,
            'kpiKaeDev' => $gs['kpiRows'],
            'kpiKaeDevTotal' => $gs['kpiTotal'],
            'kpis' => $kpiCompliance,
            'totalKasus' => $totalKasus,
        ]);
    }

    public function exportKaeDevelopment(Request $request): StreamedResponse
    {
        $bulan = max(1, min(12, (int) $request->input('bulan', now()->month)));
        $tahun = max(2000, min(2100, (int) $request->input('tahun', now()->year)));

        $gs = DashboardController::growthSpecialistData(true, null, $bulan, $tahun);

        $rows = $gs['kpiRows']->map(fn ($k) => [
            'nama' => $k['label'],
            'keterangan' => $k['hint'],
            'target' => $k['target'].'%',
            'ach' => round($k['ach'], 2),
            'bobot' => $k['bobot'],
            'kpi' => round($k['kpi'], 2),
        ])->all();

        return self::downloadExcel('KPI Kae Development', 'kpi-kae-development', $bulan, $tahun, $rows);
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
