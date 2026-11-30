<?php

namespace Tests\Feature;

use App\Models\Coustomer;
use App\Models\CoustomerGroup;
use App\Models\CustomerOrder;
use App\Models\Dokan;
use App\Models\Order;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Dokan $dokan;

    private Product $soap;

    private Product $rice;

    private Coustomer $ravi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->dokan = Dokan::create(['name' => 'Test Dokan', 'owner_id' => $this->owner->id]);
        $this->soap = $this->product(['name' => 'Soap', 'purchased_packets' => 10, 'selling_rate' => 120, 'cost_rate' => 90]);
        $this->rice = $this->product(['name' => 'Rice', 'unit' => 'kg', 'purchased_packets' => 20, 'selling_rate' => 95, 'cost_rate' => 80]);
        $this->ravi = Coustomer::create(['dokan_id' => $this->dokan->id, 'name' => 'Ravi']);
    }

    private function product(array $attributes): Product
    {
        return Product::create([
            'dokan_id' => $this->dokan->id, 'reorder_level' => 1, 'packet_size' => 1, ...$attributes,
        ]);
    }

    private function book(array $overrides = [], array $items = null)
    {
        return $this->actingAs($this->owner)->post(route('customer-orders.store'), [
            'customer_id' => $this->ravi->id,
            'order_date' => '2026-12-01',
            'delivery_date' => '2026-12-05',
            'advance_paid' => 100,
            'items' => $items ?? [
                ['product_id' => $this->soap->id, 'qty' => 2, 'rate' => 120, 'discount' => 0],
                ['product_id' => $this->rice->id, 'qty' => '1.5', 'rate' => 95, 'discount' => 0],
            ],
            ...$overrides,
        ]);
    }

    private function deliver(CustomerOrder $order, $paidNow = 0)
    {
        return $this->actingAs($this->owner)->patch(route('customer-orders.deliver', $order), [
            'sale_date' => '2026-12-05', 'paid_now' => $paidNow,
        ]);
    }

    public function test_booking_does_not_touch_stock(): void
    {
        $this->book()->assertSessionHasNoErrors();

        $order = CustomerOrder::with('items')->firstOrFail();
        $this->assertSame(CustomerOrder::STATUS_PENDING, $order->status);
        $this->assertSame(382.5, $order->total()); // 2x120 + 1.5x95
        $this->assertSame('kg', $order->items->firstWhere('product_id', $this->rice->id)->unit);
        $this->assertSame(10.0, $this->soap->fresh()->purchased_packets);
        $this->assertSame(20.0, $this->rice->fresh()->purchased_packets);
        $this->assertSame(0, Sale::count());
    }

    public function test_booking_more_than_stock_is_allowed(): void
    {
        $this->book([], [['product_id' => $this->soap->id, 'qty' => 50, 'rate' => 120]])->assertSessionHasNoErrors();
    }

    public function test_booking_validation(): void
    {
        $other = Dokan::create(['name' => 'Other', 'owner_id' => User::factory()->create()->id]);
        $theirCustomer = Coustomer::create(['dokan_id' => $other->id, 'name' => 'Not yours']);

        $this->book(['customer_id' => $theirCustomer->id])->assertSessionHasErrors('customer_id');
        $this->book([], [['product_id' => $this->soap->id, 'qty' => '1.5', 'rate' => 120]])->assertSessionHasErrors('items.0.qty');
        $this->book(['advance_paid' => 1000])->assertSessionHasErrors('advance_paid');
        $this->book(['delivery_date' => '2026-11-01'])->assertSessionHasErrors('delivery_date');

        $this->soap->update(['is_active' => false]);
        $this->book([], [['product_id' => $this->soap->id, 'qty' => 1, 'rate' => 120]])->assertSessionHasErrors('items.0.product_id');

        $this->assertSame(0, CustomerOrder::count());
    }

    public function test_delivery_creates_invoice_takes_stock_and_counts_advance(): void
    {
        $this->book();
        $order = CustomerOrder::firstOrFail();

        $this->deliver($order, 0)->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(CustomerOrder::STATUS_DELIVERED, $order->status);
        $this->assertNotNull($order->delivered_at);
        $this->assertSame(8.0, $this->soap->fresh()->purchased_packets);
        $this->assertSame(18.5, $this->rice->fresh()->purchased_packets);

        $sales = Sale::where('customer_order_id', $order->id)->get();
        $this->assertCount(2, $sales);
        $this->assertTrue($sales->every(fn ($s) => $s->customer_id === $this->ravi->id && $s->sale_date === '2026-12-05'));
        $this->assertEqualsWithDelta(382.5, $sales->sum('total_amount'), 0.001);
        $this->assertEqualsWithDelta(100, $sales->sum('paid_amount'), 0.011);
        $this->assertEqualsWithDelta(282.5, $sales->sum('due_amount'), 0.011);
        $this->assertTrue($sales->every(fn ($s) => $s->payment_status === Sale::STATUS_PARTIALLY_PAID));
    }

    public function test_delivery_payment_status_full_and_credit(): void
    {
        $this->book(['advance_paid' => 0]);
        $this->deliver(CustomerOrder::firstOrFail(), 382.5)->assertSessionHasNoErrors();
        $this->assertTrue(Sale::all()->every(fn ($s) => $s->payment_status === Sale::STATUS_FULL_PAID));

        Sale::query()->delete();
        $this->book(['advance_paid' => 0]);
        $this->deliver(CustomerOrder::latest('id')->firstOrFail(), 0)->assertSessionHasNoErrors();
        $this->assertTrue(Sale::all()->every(fn ($s) => $s->payment_status === Sale::STATUS_CREDIT));
    }

    public function test_overpayment_is_rejected(): void
    {
        $this->book();
        $order = CustomerOrder::firstOrFail();

        $this->deliver($order, 500)->assertSessionHasErrors('paid_now');

        $this->assertSame(CustomerOrder::STATUS_PENDING, $order->fresh()->status);
        $this->assertSame(0, Sale::count());
    }

    public function test_delivery_without_enough_stock_changes_nothing(): void
    {
        $this->book([], [
            ['product_id' => $this->rice->id, 'qty' => 1, 'rate' => 95],
            ['product_id' => $this->soap->id, 'qty' => 11, 'rate' => 120],
        ]);
        $order = CustomerOrder::firstOrFail();

        $this->deliver($order)->assertSessionHasErrors('items.1.qty');

        $this->assertSame(CustomerOrder::STATUS_PENDING, $order->fresh()->status);
        $this->assertSame(0, Sale::count());
        $this->assertSame(20.0, $this->rice->fresh()->purchased_packets, 'earlier lines rolled back too');
    }

    public function test_cannot_deliver_twice(): void
    {
        $this->book();
        $order = CustomerOrder::firstOrFail();
        $this->deliver($order);

        $this->deliver($order)->assertSessionHasErrors('order');

        $this->assertSame(2, Sale::count());
        $this->assertSame(8.0, $this->soap->fresh()->purchased_packets);
    }

    public function test_group_discount_is_shown_on_the_delivered_invoice(): void
    {
        $group = CoustomerGroup::create(['dokan_id' => $this->dokan->id, 'name' => 'Wholesale', 'discount_type' => 1, 'discount_value' => 10, 'is_active' => true]);
        $this->ravi->update(['coustomer_group_id' => $group->id]);

        $this->book(['advance_paid' => 0], [['product_id' => $this->soap->id, 'qty' => 2, 'rate' => 108]]);
        $this->deliver(CustomerOrder::firstOrFail());

        $sale = Sale::firstOrFail();
        $this->assertSame('Wholesale discount (10%)', $sale->price_discount_label);
        $this->assertSame(24.0, $sale->price_discount);
    }

    public function test_deleting_the_invoice_returns_order_to_pending_and_restores_stock(): void
    {
        $this->book();
        $order = CustomerOrder::firstOrFail();
        $this->deliver($order);
        $sales = Sale::where('customer_order_id', $order->id)->get();

        $this->actingAs($this->owner)
            ->delete(route('sales.destroy', $sales->first()), ['sale_ids' => $sales->pluck('id')->all()])
            ->assertSessionHasNoErrors();

        $this->assertSame(CustomerOrder::STATUS_PENDING, $order->fresh()->status);
        $this->assertNull($order->fresh()->delivered_at);
        $this->assertSame(10.0, $this->soap->fresh()->purchased_packets);
        $this->assertSame(20.0, $this->rice->fresh()->purchased_packets);
    }

    public function test_edit_cancel_and_delete_rules(): void
    {
        $this->book();
        $order = CustomerOrder::firstOrFail();

        $this->actingAs($this->owner)->put(route('customer-orders.update', $order), [
            'customer_id' => $this->ravi->id, 'order_date' => '2026-12-01', 'advance_paid' => 50,
            'items' => [['product_id' => $this->soap->id, 'qty' => 3, 'rate' => 120]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(360.0, $order->fresh('items')->total());

        $this->actingAs($this->owner)->patch(route('customer-orders.cancel', $order))->assertSessionHasNoErrors();
        $this->assertSame(CustomerOrder::STATUS_CANCELLED, $order->fresh()->status);
        $this->deliver($order)->assertSessionHasErrors('order');

        $this->book();
        $delivered = CustomerOrder::latest('id')->firstOrFail();
        $this->deliver($delivered);
        $this->actingAs($this->owner)->delete(route('customer-orders.destroy', $delivered))->assertForbidden();
        $this->actingAs($this->owner)->get(route('customer-orders.edit', $delivered))->assertForbidden();
    }

    public function test_another_shop_cannot_touch_the_order(): void
    {
        $this->book();
        $order = CustomerOrder::firstOrFail();
        $stranger = User::factory()->create();
        Dokan::create(['name' => 'Other', 'owner_id' => $stranger->id]);

        $this->actingAs($stranger)->patch(route('customer-orders.deliver', $order), ['sale_date' => '2026-12-05'])->assertForbidden();
        $this->actingAs($stranger)->delete(route('customer-orders.destroy', $order))->assertForbidden();
        $this->assertSame(CustomerOrder::STATUS_PENDING, $order->fresh()->status);
    }

    public function test_pages_render(): void
    {
        $this->book();

        $this->actingAs($this->owner)->get(route('customer-orders.index'))
            ->assertInertia(fn (Assert $page) => $page->component('customer-order/index')
                ->has('orders.data', 1)
                ->where('summary.pendingCount', 1)
                ->where('summary.advanceHeld', 100));
        $this->actingAs($this->owner)->get(route('customer-orders.create'))
            ->assertInertia(fn (Assert $page) => $page->component('customer-order/form')->has('products', 2));
    }

    public function test_sale_screen_overselling_gives_a_clear_error(): void
    {
        $this->actingAs($this->owner)->post(route('sales.store'), [
            'dokan_id' => $this->dokan->id, 'sale_date' => '2026-12-01', 'payment_status' => 'full_paid',
            'items' => [['product_id' => $this->soap->id, 'qty' => 11]],
        ])->assertSessionHasErrors('items.0.qty');

        $this->assertSame(10.0, $this->soap->fresh()->purchased_packets);
    }

    public function test_supplier_order_rejects_another_shops_supplier(): void
    {
        $other = Dokan::create(['name' => 'Other', 'owner_id' => User::factory()->create()->id]);
        $theirSupplier = Supplier::create(['dokan_id' => $other->id, 'name' => 'Their supplier']);

        $this->actingAs($this->owner)->post(route('orders.store'), [
            'supplier_id' => $theirSupplier->id, 'order_date' => '2026-12-01', 'status' => 'pending',
            'items' => [['product_id' => $this->soap->id, 'product_name' => 'Soap', 'quantity' => 1, 'unit_cost' => 90]],
        ])->assertSessionHasErrors('supplier_id');

        $this->assertSame(0, Order::count());
    }
}
