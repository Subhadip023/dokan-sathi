<?php

namespace Tests\Feature;

use App\Models\Dokan;
use App\Models\Order;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductActivationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Dokan $dokan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->dokan = Dokan::create(['name' => 'Test Dokan', 'owner_id' => $this->owner->id, 'slug' => 'test-dokan']);
    }

    private function product(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'dokan_id' => $this->dokan->id,
            'name' => 'Soap',
            'reorder_level' => 5,
            'purchased_packets' => 10,
            'packet_size' => 1,
            'cost_rate' => 40,
            'selling_rate' => 50,
        ], $attributes));
    }

    private function sell(Product $product, $qty = 1)
    {
        return $this->actingAs($this->owner)->post(route('sales.store'), [
            'dokan_id' => $this->dokan->id,
            'sale_date' => '2026-11-30',
            'payment_status' => 'full_paid',
            'items' => [['product_id' => $product->id, 'qty' => $qty]],
        ]);
    }

    private function employee(): User
    {
        return User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'dokan_id' => $this->dokan->id]);
    }

    public function test_existing_and_new_products_are_active_by_default(): void
    {
        $id = DB::table('products')->insertGetId([
            'dokan_id' => $this->dokan->id, 'name' => 'Raw insert', 'reorder_level' => 1,
            'purchased_packets' => 1, 'packet_size' => 1, 'cost_rate' => 1, 'selling_rate' => 1,
        ]);

        $this->assertTrue(Product::find($id)->is_active);
        $this->assertTrue($this->product()->fresh()->is_active);
    }

    public function test_owner_can_deactivate_and_reactivate(): void
    {
        $soap = $this->product();

        $this->actingAs($this->owner)
            ->patch(route('products.set-active', $soap), ['is_active' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse($soap->fresh()->is_active);
        $this->assertSame(10.0, $soap->fresh()->purchased_packets, 'stock is left alone');

        $this->actingAs($this->owner)
            ->patch(route('products.set-active', $soap), ['is_active' => true]);
        $this->assertTrue($soap->fresh()->is_active);
    }

    public function test_employee_cannot_deactivate(): void
    {
        $soap = $this->product();

        $this->actingAs($this->employee())
            ->patch(route('products.set-active', $soap), ['is_active' => false])
            ->assertForbidden();
        $this->assertTrue($soap->fresh()->is_active);
    }

    public function test_cannot_deactivate_another_shops_product(): void
    {
        $other = User::factory()->create();
        $otherDokan = Dokan::create(['name' => 'Other', 'owner_id' => $other->id]);
        $theirs = $this->product(['dokan_id' => $otherDokan->id]);

        $this->actingAs($this->owner)
            ->patch(route('products.set-active', $theirs), ['is_active' => false])
            ->assertForbidden();
        $this->assertTrue($theirs->fresh()->is_active);
    }

    public function test_inactive_product_cannot_be_sold_even_by_direct_request(): void
    {
        $soap = $this->product(['is_active' => false]);

        $this->sell($soap)->assertSessionHasErrors('items.0.product_id');

        $this->assertSame(0, Sale::count());
        $this->assertSame(10.0, $soap->fresh()->purchased_packets);
    }

    public function test_inactive_product_is_hidden_from_sale_screen_and_price_lists(): void
    {
        $this->product(['name' => 'Active Soap']);
        $this->product(['name' => 'Old Soap', 'is_active' => false]);

        $this->actingAs($this->owner)->get(route('sales.create'))
            ->assertInertia(fn (Assert $page) => $page->has('products', 1)->where('products.0.name', 'Active Soap'));

        $this->get(route('dokans.price-list', $this->dokan->slug))
            ->assertInertia(fn (Assert $page) => $page->has('products', 1)->where('products.0.name', 'Active Soap'));

        $this->actingAs($this->owner)->get(route('orders.create'))
            ->assertInertia(fn (Assert $page) => $page->has('products', 1));
    }

    public function test_public_price_list_search_does_not_leak_other_shops_products(): void
    {
        $this->product(['name' => 'Our Soap', 'description' => 'herbal']);
        $other = User::factory()->create();
        $otherDokan = Dokan::create(['name' => 'Other', 'owner_id' => $other->id, 'slug' => 'other']);
        $this->product(['dokan_id' => $otherDokan->id, 'name' => 'Their Soap', 'description' => 'herbal']);
        $this->product(['name' => 'Old herbal', 'description' => 'herbal', 'is_active' => false]);

        $this->get(route('dokans.price-list', ['dokan' => $this->dokan->slug, 'search' => 'herbal']))
            ->assertInertia(fn (Assert $page) => $page->has('products', 1)->where('products.0.name', 'Our Soap'));
    }

    public function test_product_list_defaults_to_active_with_inactive_filter(): void
    {
        $this->product(['name' => 'Active Soap']);
        $this->product(['name' => 'Old Soap', 'is_active' => false]);

        $this->actingAs($this->owner)->get(route('products.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.name', 'Active Soap')
                ->where('summary.activeCount', 1)
                ->where('summary.inactiveCount', 1)
                ->where('filters.status', 'active'));

        $this->actingAs($this->owner)->get(route('products.index', ['status' => 'inactive']))
            ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.name', 'Old Soap'));

        $this->actingAs($this->owner)->get(route('products.index', ['status' => 'all']))
            ->assertInertia(fn (Assert $page) => $page->has('products.data', 2));
    }

    public function test_inactive_stock_still_counts_in_inventory_value(): void
    {
        $this->product(['purchased_packets' => 10, 'cost_rate' => 40, 'is_active' => false]);

        $this->actingAs($this->owner)->get(route('products.index'))
            ->assertInertia(fn (Assert $page) => $page->where('summary.totalCostValuation', 400));
    }

    public function test_inactive_product_does_not_raise_low_stock_alert(): void
    {
        $this->product(['name' => 'Low active', 'purchased_packets' => 1]);
        $this->product(['name' => 'Low inactive', 'purchased_packets' => 1, 'is_active' => false]);

        $this->actingAs($this->owner)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('lowStock', 1));
    }

    public function test_purchase_order_rejects_inactive_product_by_id_and_by_name(): void
    {
        $soap = $this->product(['is_active' => false]);

        $this->actingAs($this->owner)->post(route('orders.store'), [
            'order_date' => '2026-11-30', 'status' => 'received',
            'items' => [['product_id' => $soap->id, 'product_name' => 'Soap', 'quantity' => 5, 'unit_cost' => 40]],
        ])->assertSessionHasErrors('items.0.product_id');

        $this->actingAs($this->owner)->post(route('orders.store'), [
            'order_date' => '2026-11-30', 'status' => 'received',
            'items' => [['product_name' => 'Soap', 'quantity' => 5, 'unit_cost' => 40]],
        ])->assertSessionHasErrors('items.0.product_name');

        $this->assertSame(0, Order::count());
        $this->assertSame(10.0, $soap->fresh()->purchased_packets);
    }

    public function test_existing_order_line_can_still_be_edited_after_deactivation(): void
    {
        $soap = $this->product();
        $this->actingAs($this->owner)->post(route('orders.store'), [
            'order_date' => '2026-11-30', 'status' => 'pending',
            'items' => [['product_id' => $soap->id, 'product_name' => 'Soap', 'quantity' => 5, 'unit_cost' => 40]],
        ])->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $soap->update(['is_active' => false]);

        $this->actingAs($this->owner)->put(route('orders.update', $order), [
            'order_date' => '2026-11-30', 'status' => 'pending',
            'items' => [['product_id' => $soap->id, 'product_name' => 'Soap', 'quantity' => 6, 'unit_cost' => 40]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(6.0, $order->fresh()->items()->first()->quantity);
    }

    public function test_product_without_history_can_be_deleted(): void
    {
        $typo = $this->product(['name' => 'Saop']);

        $this->actingAs($this->owner)->delete(route('products.destroy', $typo))->assertSessionHasNoErrors();

        $this->assertNull(Product::find($typo->id));
    }

    public function test_product_with_sales_is_not_deleted_and_user_is_told_to_deactivate(): void
    {
        $soap = $this->product();
        $this->sell($soap, 2);

        $this->actingAs($this->owner)->delete(route('products.destroy', $soap))
            ->assertSessionHasErrors('product');

        $this->assertNotNull(Product::find($soap->id));
    }

    public function test_product_with_adjustments_is_not_deleted_so_past_pnl_is_kept(): void
    {
        $soap = $this->product();
        $this->actingAs($this->owner)->post(route('stock-adjustments.store'), [
            'product_id' => $soap->id, 'type' => 'damage', 'quantity' => 2, 'adjustment_date' => '2026-11-30',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->delete(route('products.destroy', $soap))
            ->assertSessionHasErrors('product');

        $this->assertSame(1, StockAdjustment::count());
    }

    public function test_database_refuses_to_cascade_delete_adjustments(): void
    {
        $soap = $this->product();
        StockAdjustment::create([
            'dokan_id' => $this->dokan->id, 'product_id' => $soap->id, 'type' => 'damage',
            'quantity' => 1, 'adjustment_date' => '2026-11-30', 'total_cost' => 40,
        ]);

        $this->expectException(QueryException::class);
        DB::table('products')->where('id', $soap->id)->delete();
    }
}
