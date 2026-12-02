<?php

namespace App\Http\Controllers;

use App\Services\PnlCalculator;
use App\Services\PnlExcelExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __construct(private PnlCalculator $calculator)
    {
    }

    /**
     * Display the Profit & Loss (P&L) Statement.
     */
    public function pnl(Request $request): Response
    {
        return Inertia::render('reports/pnl', $this->buildReport($request));
    }

    /**
     * Show the same P&L as a PDF in the browser's viewer (for the CA, a bank or a licence file).
     * Streamed inline so it opens first; the viewer's download button saves it with $fileName.
     */
    public function pnlPdf(Request $request)
    {
        $data = $this->buildReport($request);
        $data['dokan'] = $request->user()->currentDokan();
        $data['generatedAt'] = Carbon::now()->format('d M Y, h:i A');

        $fileName = 'profit-loss-'.$data['filters']['start_date'].'-to-'.$data['filters']['end_date'].'.pdf';

        return Pdf::loadView('pdf.pnl', $data)->setPaper('a4')->stream($fileName);
    }

    /**
     * Download the same P&L as an Excel workbook (Summary, Monthly, Products, Overheads, Stock Losses).
     */
    public function pnlExcel(Request $request, PnlExcelExport $export)
    {
        $data = $this->buildReport($request);
        $path = $export->build($data, $request->user()->currentDokan()?->name);

        $fileName = 'profit-loss-'.$data['filters']['start_date'].'-to-'.$data['filters']['end_date'].'.xlsx';

        return response()->download($path, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function buildReport(Request $request): array
    {
        if ($request->user()->isEmployee()) {
            abort(403, 'Unauthorized. Store employees cannot view Profit & Loss reports.');
        }

        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        // No active dokan yields an empty report, as before.
        $dokanId = (int) ($request->user()->currentDokan()?->id ?? 0);

        // Default date range: current month start to end
        $startDate = $validated['start_date'] ?? Carbon::now()->startOfMonth()->toDateString();
        $endDate = $validated['end_date'] ?? Carbon::now()->endOfMonth()->toDateString();

        $calc = $this->calculator;
        $sales = $calc->sales($dokanId, $startDate, $endDate);
        $overheadCosts = $calc->overheads($dokanId, $startDate, $endDate);
        $stockLosses = $calc->stockLosses($dokanId, $startDate, $endDate);
        $summary = $calc->summarize($sales, $overheadCosts, $stockLosses);

        [$prevStart, $prevEnd] = $calc->previousPeriod($startDate, $endDate);
        $previous = $calc->summaryFor($dokanId, $prevStart, $prevEnd);

        return [
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'summary' => $summary,
            'comparison' => [
                'start_date' => $prevStart,
                'end_date' => $prevEnd,
                'summary' => $previous,
                'changes' => $calc->changes($summary, $previous),
            ],
            'monthly' => $calc->monthly($dokanId, $endDate),
            'productPerformance' => $calc->productPerformance($sales),
            'overheadCosts' => $overheadCosts,
            'stockLosses' => $stockLosses,
        ];
    }
}
