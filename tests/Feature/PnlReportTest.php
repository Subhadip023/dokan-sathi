<?php

namespace Tests\Feature;

use App\Models\Dokan;
use App\Models\OverheadCost;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Services\PnlCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PnlReportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Dokan $dokan;

    private Product $envelope;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->dokan = Dokan::create(['name' => 'Test Dokan', 'owner_id' => $this->owner->id]);
        $this->envelope = Product::create([
            'dokan_id' => $this->dokan->id, 'name' => 'Medicine Envelope', 'reorder_level' => 1,
            'purchased_packets' => 1000, 'packet_size' => 100, 'cost_rate' => 60, 'selling_rate' => 80,
        ]);
    }

    private function sale(string $date, float $qty, float $rate, string $status = 'full_paid', float $paid = 0): Sale
    {
        $total = $qty * $rate;

        return Sale::create([
            'dokan_id' => $this->dokan->id, 'sale_date' => $date, 'product_id' => $this->envelope->id,
            'qty' => $qty, 'packet_size' => 100, 'rate' => $rate, 'cost_rate' => 60, 'discount' => 0,
            'payment_status' => $status,
            'paid_amount' => $status === 'full_paid' ? $total : $paid,
            'due_amount' => $status === 'full_paid' ? 0 : $total - $paid,
        ]);
    }

    public function test_summary_monthly_comparison_and_cash_view(): void
    {
        // November: 10 x 80 = 800 revenue, 600 cost, fully paid; 50 overhead.
        $this->sale('2026-11-05', 10, 80);
        OverheadCost::create(['dokan_id' => $this->dokan->id, 'cost_date' => '2026-11-10', 'description' => 'Transport', 'amount' => 50]);

        // December: 1000 revenue (750 cost). 500 paid, 300 partly paid of 400, 100 on credit.
        $this->sale('2026-12-01', 5, 100);                        // 500 paid
        $this->sale('2026-12-15', 4, 100, 'partially_paid', 300); // 300 of 400
        $this->sale('2026-12-31', 1, 100, 'credit');              // 0 of 100, last day of month must count
        OverheadCost::create(['dokan_id' => $this->dokan->id, 'cost_date' => '2026-12-02', 'description' => 'Rent', 'amount' => 100]);
        StockAdjustment::create([
            'dokan_id' => $this->dokan->id, 'product_id' => $this->envelope->id, 'user_id' => $this->owner->id,
            'type' => 'damage', 'quantity' => 1, 'packet_size' => 100, 'cost_rate' => 60, 'selling_rate' => 80,
            'total_cost' => 60, 'adjustment_date' => '2026-12-20',
        ]);
        // Outside every range used below.
        $this->sale('2025-11-30', 100, 80);

        $this->actingAs($this->owner)
            ->get(route('reports.pnl', ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/pnl')
                ->where('summary.totalRevenue', 1000)
                ->where('summary.totalCogs', 600)
                ->where('summary.grossProfit', 400)
                ->where('summary.totalOverhead', 100)
                ->where('summary.damagedStockLoss', 60)
                ->where('summary.netProfit', 240)
                ->where('summary.collected', 800)
                ->where('summary.due', 200)
                ->where('summary.collectedPercent', 80)
                ->where('summary.cashNetProfit', 40)
                // Whole month compares with whole previous month.
                ->where('comparison.start_date', '2026-11-01')
                ->where('comparison.end_date', '2026-11-30')
                ->where('comparison.summary.totalRevenue', 800)
                ->where('comparison.summary.netProfit', 150)
                ->where('comparison.changes.totalRevenue', 25)
                ->where('comparison.changes.netProfit', 60)
                ->where('comparison.changes.due', null)
                // 12 months Jan..Dec 2026; old 2025 sale excluded.
                ->has('monthly', 12)
                ->where('monthly.0.month', '2026-01')
                ->where('monthly.10.totalRevenue', 800)
                ->where('monthly.11.month', '2026-12')
                ->where('monthly.11.netProfit', 240)
            );
    }

    public function test_previous_period_for_custom_and_multi_month_ranges(): void
    {
        $calc = new PnlCalculator;

        $this->assertSame(['2026-11-21', '2026-11-30'], $calc->previousPeriod('2026-12-01', '2026-12-10'));
        $this->assertSame(['2025-01-01', '2025-12-31'], $calc->previousPeriod('2026-01-01', '2026-12-31'));
        $this->assertSame(['2026-02-01', '2026-02-28'], $calc->previousPeriod('2026-03-01', '2026-03-31'));
    }

    public function test_pdf_opens_inline(): void
    {
        $this->sale('2026-12-01', 5, 100);

        $response = $this->actingAs($this->owner)
            ->get(route('reports.pnl.pdf', ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        // Opens in the browser's PDF viewer instead of downloading straight away.
        $this->assertStringStartsWith('inline', $response->headers->get('content-disposition'));
    }

    public function test_excel_downloads_with_sheets_figures_and_formulas(): void
    {
        $this->sale('2026-12-01', 5, 100);
        OverheadCost::create(['dokan_id' => $this->dokan->id, 'cost_date' => '2026-12-02', 'description' => 'Rent & "light"', 'amount' => 100]);

        $response = $this->actingAs($this->owner)
            ->get(route('reports.pnl.excel', ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']));

        $response->assertOk();
        $this->assertStringContainsString('profit-loss-2026-12-01-to-2026-12-31.xlsx', $response->headers->get('content-disposition'));

        $file = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file));

        $workbook = $zip->getFromName('xl/workbook.xml');
        foreach (['P&amp;L Summary', 'Monthly', 'Products', 'Overheads'] as $sheet) {
            $this->assertStringContainsString('name="'.$sheet.'"', $workbook);
        }

        $summary = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('<f>B7-B8</f><v>200</v>', $summary);        // gross profit 500 - 300
        $this->assertStringContainsString('<f>B9-B11-B12</f><v>100</v>', $summary);  // net profit 200 - 100 - 0

        // Text is escaped, not broken XML.
        $overheads = $zip->getFromName('xl/worksheets/sheet4.xml');
        $this->assertStringContainsString('Rent &amp; &quot;light&quot;', $overheads);
        foreach (['xl/workbook.xml', 'xl/styles.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml', 'xl/worksheets/sheet3.xml', 'xl/worksheets/sheet4.xml'] as $part) {
            $this->assertNotFalse(simplexml_load_string($zip->getFromName($part)), "$part is not valid XML");
        }
        $zip->close();
    }

    public function test_products_show_size_and_description_everywhere(): void
    {
        $this->envelope->update(['variant_label' => '6 x 8 inch', 'description' => 'White, 70 gsm']);
        $this->sale('2026-12-01', 5, 100);
        $range = ['start_date' => '2026-12-01', 'end_date' => '2026-12-31'];

        $props = [];
        $this->actingAs($this->owner)->get(route('reports.pnl', $range))
            ->assertInertia(function (Assert $page) use (&$props) {
                $page->where('productPerformance.0.size', '6 x 8 inch')
                    ->where('productPerformance.0.product_description', 'White, 70 gsm');
                $props = $page->toArray()['props'];
            });

        $html = view('pdf.pnl', [
            ...array_intersect_key($props, array_flip(['filters', 'summary', 'comparison', 'monthly', 'productPerformance'])),
            'overheadCosts' => [], 'dokan' => $this->dokan, 'generatedAt' => 'now',
        ])->render();
        $this->assertStringContainsString('Size: 6 x 8 inch', $html);
        $this->assertStringContainsString('Pack of 100 pcs', $html);
        $this->assertStringContainsString('White, 70 gsm', $html);

        $file = $this->get(route('reports.pnl.excel', $range))->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $zip->open($file);
        $sheet = $zip->getFromName('xl/worksheets/sheet3.xml');
        $zip->close();
        $this->assertStringContainsString('6 x 8 inch', $sheet);
        // The new column must not break the formulas.
        $this->assertStringContainsString('<f>H2-I2</f><v>200</v>', $sheet);
        $this->assertStringContainsString('<f>IF(H2=0,0,J2/H2)</f>', $sheet);
        $this->assertStringContainsString('<f>SUM(J2:J2)</f>', $sheet);
    }

    public function test_employee_cannot_see_report_and_bad_dates_are_rejected(): void
    {
        $employee = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'dokan_id' => $this->dokan->id]);
        $this->actingAs($employee)->get(route('reports.pnl.pdf'))->assertForbidden();

        $this->actingAs($this->owner)
            ->get(route('reports.pnl', ['start_date' => '2026-12-10', 'end_date' => '2026-12-01']))
            ->assertSessionHasErrors('end_date');
    }
}
