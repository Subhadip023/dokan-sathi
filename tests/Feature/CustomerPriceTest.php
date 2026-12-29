<?php

namespace Tests\Feature;

use App\Models\Coustomer;
use App\Models\CoustomerGroup;
use App\Models\CustomerPrice;
use App\Models\Dokan;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerPriceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Dokan $dokan;

    private Product $soap;

    private Coustomer $rahim;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->owner, $this->dokan] = $this->shop('Test Dokan');
        $this->soap = $this->product($this->dokan);
        $group = CoustomerGroup::create([
            'dokan_id' => $this->dokan->id, 'name' => 'Wholesale',
            'discount_type' => CoustomerGroup::TYPE_PERCENTAGE, 'discount_value' => 10, 'is_active' => true,
        ]);
        $this->rahim = Coustomer::create(['dokan_id' => $this->dokan->id, 'name' => 'Rahim', 'coustomer_group_id' => $group->id]);
    }

    private function shop(string $name): array
    {
        $owner = User::factory()->create();

        return [$owner, Dokan::create(['name' => $name, 'owner_id' => $owner->id])];
    }

    private function product(Dokan $dokan): Product
    {
        return Product::create([
            'dokan_id' => $dokan->id, 'name' => 'Soap', 'reorder_level' => 1,
            'purchased_packets' => 100, 'packet_size' => 1, 'cost_rate' => 80, 'selling_rate' => 120,
        ]);
    }

    private function employee(): User
    {
        return User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'dokan_id' => $this->dokan->id]);
    }

    private function savePrice($price, ?Product $product = null, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)->put(route('coustomers.prices.update', $this->rahim), [
            'prices' => [['product_id' => ($product ?? $this->soap)->id, 'price' => $price]],
        ]);
    }

    private function sell($rate, ?Coustomer $customer = null): Sale
    {
        $this->actingAs($this->owner)->post(route('sales.store'), [
            'dokan_id' => $this->dokan->id, 'sale_date' => '2026-12-29',
            'customer_id' => ($customer ?? $this->rahim)->id, 'payment_status' => 'full_paid',
            'items' => [['product_id' => $this->soap->id, 'qty' => 2, 'rate' => $rate, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        return Sale::latest('id')->firstOrFail();
    }

    private function invoiceHtml(Sale $sale): string
    {
        $sales = Sale::with(['product.family', 'customer'])->whereKey($sale->id)->get();

        return view('pdf.invoice', [
            'dokan' => $this->dokan->load('licenses'), 'sales' => $sales, 'firstSale' => $sales->first(), 'copies' => 1,
        ])->render();
    }

    public function test_owner_can_set_change_and_remove_a_fixed_price(): void
    {
        $this->savePrice(92)->assertSessionHasNoErrors();
        $this->savePrice(93.5)->assertSessionHasNoErrors();
        $this->assertSame(1, CustomerPrice::count());
        $this->assertSame(93.5, CustomerPrice::first()->price);

        $this->savePrice(null)->assertSessionHasNoErrors();
        $this->assertSame(0, CustomerPrice::count());
    }

    public function test_prices_page_shows_size_and_description(): void
    {
        $this->soap->update(['variant_label' => '100g', 'description' => 'Neem soap', 'packet_size' => 12]);

        $this->actingAs($this->owner)->get(route('coustomers.prices.edit', $this->rahim))
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.0.variant_label', '100g')
                ->where('products.0.description', 'Neem soap')
                ->where('products.0.packet_size', 12));
    }

    public function test_zero_and_negative_prices_are_rejected(): void
    {
        $this->savePrice(0)->assertSessionHasErrors('prices.0.price');
        $this->savePrice(-5)->assertSessionHasErrors('prices.0.price');
        $this->assertSame(0, CustomerPrice::count());
    }

    public function test_employee_cannot_see_or_change_fixed_prices_page(): void
    {
        $employee = $this->employee();

        $this->actingAs($employee)->get(route('coustomers.prices.edit', $this->rahim))->assertForbidden();
        $this->savePrice(92, null, $employee)->assertForbidden();
        $this->assertSame(0, CustomerPrice::count());
    }

    public function test_another_shop_is_kept_out(): void
    {
        [$other, $otherDokan] = $this->shop('Other');

        $this->actingAs($other)->get(route('coustomers.prices.edit', $this->rahim))->assertForbidden();
        $this->savePrice(92, null, $other)->assertForbidden();
        $this->savePrice(92, $this->product($otherDokan))->assertSessionHasErrors('prices.0.product_id');
        $this->assertSame(0, CustomerPrice::count());
    }

    public function test_bill_and_order_screens_receive_the_fixed_price_for_employees_too(): void
    {
        $this->savePrice(92);

        foreach (['sales.create', 'customer-orders.create'] as $name) {
            $this->actingAs($this->employee())->get(route($name))->assertInertia(fn (Assert $page) => $page
                ->where('customers.0.prices.0.product_id', $this->soap->id)
                ->where('customers.0.prices.0.price', 92));
        }
    }

    public function test_invoice_shows_only_the_final_price(): void
    {
        $this->savePrice(92);
        $sale = $this->sell(92);

        $this->assertSame(184.0, $sale->total_amount);
        $this->assertSame(24.0, $sale->profit);
        $this->assertNull($sale->price_discount_label);

        $html = $this->invoiceHtml($sale);
        $this->assertStringContainsString('184.00', $html);
        foreach (['120.00', '240.00', 'You pay', 'You saved', 'discount (', 'Special price'] as $leak) {
            $this->assertStringNotContainsString($leak, $html);
        }
    }

    public function test_empty_rate_falls_back_to_the_fixed_price(): void
    {
        $this->savePrice(92);

        $this->assertSame(92.0, (float) $this->sell('')->rate);
    }

    public function test_lower_rate_typed_on_the_bill_is_a_discount_off_the_fixed_price(): void
    {
        $this->savePrice(110);
        // 108 is also the group's price, but the group doesn't apply to a fixed-price product.
        $sale = $this->sell(108);

        $this->assertSame('Special price discount', $sale->price_discount_label);
        $this->assertSame(4.0, $sale->price_discount);
        $this->assertStringNotContainsString('120.00', $this->invoiceHtml($sale));
    }

    public function test_fixed_price_does_not_affect_other_customers_or_old_bills(): void
    {
        $old = $this->sell(108);
        $this->savePrice(92);
        $karim = Coustomer::create(['dokan_id' => $this->dokan->id, 'name' => 'Karim']);

        $this->assertSame(120.0, (float) $this->sell('', $karim)->rate);
        $this->assertSame(108.0, (float) $old->fresh()->rate);
        $this->assertSame('Wholesale discount (10%)', $old->fresh()->price_discount_label);
    }

    public function test_owner_is_warned_when_cost_rises_above_the_fixed_price(): void
    {
        $this->savePrice(92);
        $index = fn (User $user) => $this->actingAs($user)->get(route('coustomers.index'));

        $index($this->owner)->assertInertia(fn (Assert $page) => $page->has('belowCost', 0));
        $this->soap->update(['cost_rate' => 95]);

        $this->assertSame(92.0, CustomerPrice::first()->price); // the price itself stays
        $index($this->owner)->assertInertia(fn (Assert $page) => $page
            ->has('belowCost', 1)
            ->where('belowCost.0.customer_name', 'Rahim')
            ->where('belowCost.0.product_name', 'Soap'));
        $index($this->employee())->assertInertia(fn (Assert $page) => $page->has('belowCost', 0));
        $index($this->shop('Other')[0])->assertInertia(fn (Assert $page) => $page->has('belowCost', 0));
    }
}
