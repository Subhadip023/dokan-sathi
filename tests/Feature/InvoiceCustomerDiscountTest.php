<?php

namespace Tests\Feature;

use App\Models\Coustomer;
use App\Models\CoustomerGroup;
use App\Models\Dokan;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceCustomerDiscountTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Dokan $dokan;

    private Product $soap;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->dokan = Dokan::create(['name' => 'Test Dokan', 'owner_id' => $this->owner->id]);
        $this->soap = Product::create([
            'dokan_id' => $this->dokan->id, 'name' => 'Soap', 'reorder_level' => 1,
            'purchased_packets' => 100, 'packet_size' => 1, 'cost_rate' => 90, 'selling_rate' => 120,
        ]);
    }

    private function customerIn(int $type, float $value, string $groupName = 'Wholesale'): Coustomer
    {
        $group = CoustomerGroup::create([
            'dokan_id' => $this->dokan->id, 'name' => $groupName,
            'discount_type' => $type, 'discount_value' => $value, 'is_active' => true,
        ]);

        return Coustomer::create(['dokan_id' => $this->dokan->id, 'name' => 'Ravi', 'coustomer_group_id' => $group->id]);
    }

    /** The sale screen sends the group's rate; the server must not trust it to label the discount. */
    private function sell(?Coustomer $customer, $rate, $qty = 2, $discount = 0): Sale
    {
        $this->actingAs($this->owner)->post(route('sales.store'), [
            'dokan_id' => $this->dokan->id,
            'sale_date' => '2026-11-30',
            'customer_id' => $customer?->id,
            'payment_status' => 'full_paid',
            'items' => [['product_id' => $this->soap->id, 'qty' => $qty, 'rate' => $rate, 'discount' => $discount]],
        ])->assertSessionHasNoErrors();

        return Sale::latest('id')->firstOrFail();
    }

    private function invoiceHtml(Sale $sale): string
    {
        $sales = Sale::with(['product.family', 'customer'])->whereKey($sale->id)->get();
        $this->dokan->load('licenses');

        return view('pdf.invoice', [
            'dokan' => $this->dokan, 'sales' => $sales, 'firstSale' => $sales->first(), 'copies' => 1,
        ])->render();
    }

    public function test_percentage_group_discount_is_shown_against_list_price(): void
    {
        $sale = $this->sell($this->customerIn(CoustomerGroup::TYPE_PERCENTAGE, 10), 108);

        $this->assertSame(120.0, (float) $sale->list_rate);
        $this->assertSame('Wholesale discount (10%)', $sale->price_discount_label);
        $this->assertSame(24.0, $sale->price_discount);
        $this->assertSame(120.0, $sale->display_rate);

        // Money is unchanged: still charged 2 x 108, profit on 108.
        $this->assertSame(216.0, $sale->total_amount);
        $this->assertSame(36.0, $sale->profit);

        $html = $this->invoiceHtml($sale);
        $this->assertStringContainsString('Wholesale discount (10%)', $html);
        $this->assertStringContainsString('240.00', $html);  // sub total at list price
        $this->assertStringContainsString('24.00', $html);   // the discount
        $this->assertStringContainsString('216.00', $html);  // grand total
        $this->assertStringContainsString('You saved', $html);
    }

    public function test_fixed_group_discount_label(): void
    {
        $sale = $this->sell($this->customerIn(CoustomerGroup::TYPE_FIXED, 15, 'Retailer'), 105);

        $this->assertSame('Retailer discount (₹15 off)', $sale->price_discount_label);
        $this->assertSame(30.0, $sale->price_discount);
    }

    public function test_cost_plus_label_does_not_reveal_cost_price(): void
    {
        $sale = $this->sell($this->customerIn(CoustomerGroup::TYPE_COST_PLUS, 5, 'Dealer'), 95);

        $this->assertSame('Dealer discount', $sale->price_discount_label);
        $this->assertStringNotContainsString('90', $sale->price_discount_label);
        $this->assertStringNotContainsStringIgnoringCase('cost', $this->invoiceHtml($sale));
    }

    public function test_manual_lower_price_for_walk_in_is_labelled_special_price(): void
    {
        $sale = $this->sell(null, 110);

        $this->assertSame('Special price discount', $sale->price_discount_label);
        $this->assertSame(20.0, $sale->price_discount);
    }

    public function test_rate_edited_away_from_group_price_is_special_price(): void
    {
        $sale = $this->sell($this->customerIn(CoustomerGroup::TYPE_PERCENTAGE, 10), 100);

        $this->assertSame('Special price discount', $sale->price_discount_label);
    }

    public function test_full_price_sale_shows_no_price_discount(): void
    {
        $sale = $this->sell(null, 120);

        $this->assertNull($sale->price_discount_label);
        $this->assertSame(0.0, $sale->price_discount);
        $this->assertStringNotContainsString('You saved', $this->invoiceHtml($sale));
    }

    public function test_price_above_list_is_not_shown_as_negative_discount(): void
    {
        $sale = $this->sell(null, 130);

        $this->assertSame(0.0, $sale->price_discount);
        $this->assertSame(130.0, $sale->display_rate);
    }

    public function test_item_discount_and_group_discount_both_shown_and_total_unchanged(): void
    {
        $sale = $this->sell($this->customerIn(CoustomerGroup::TYPE_PERCENTAGE, 10), 108, 2, 6);

        $this->assertSame(210.0, $sale->total_amount);
        $html = $this->invoiceHtml($sale);
        $this->assertStringContainsString('Wholesale discount (10%)', $html);
        $this->assertStringContainsString('210.00', $html);
        $this->assertStringContainsString('You saved &#8377; 30.00', $html);
    }

    public function test_old_sales_without_list_price_print_exactly_as_before(): void
    {
        $id = DB::table('sales')->insertGetId([
            'dokan_id' => $this->dokan->id, 'sale_date' => '2026-10-01', 'product_id' => $this->soap->id,
            'qty' => 2, 'packet_size' => 1, 'rate' => 108, 'cost_rate' => 90, 'discount' => 0,
        ]);
        $sale = Sale::findOrFail($id);

        $this->assertSame(0.0, $sale->price_discount);
        $this->assertSame(108.0, $sale->display_rate);
        $html = $this->invoiceHtml($sale);
        $this->assertStringNotContainsString('You saved', $html);
        $this->assertStringNotContainsString('240.00', $html);
        $this->assertStringContainsString('216.00', $html);
    }

    public function test_invoice_pdf_endpoint_still_renders(): void
    {
        $sale = $this->sell($this->customerIn(CoustomerGroup::TYPE_PERCENTAGE, 10), 108);

        $this->actingAs($this->owner)
            ->get(route('sales.invoice.pdf', ['sale_ids' => $sale->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
