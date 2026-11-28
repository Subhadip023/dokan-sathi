<?php

namespace Tests\Feature;

use App\Models\Dokan;
use App\Models\Order;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LooseUnitsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Dokan $dokan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->dokan = Dokan::create(['name' => 'Test Dokan', 'owner_id' => $this->owner->id]);
    }

    private function product(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'dokan_id' => $this->dokan->id,
            'name' => 'Rice',
            'unit' => 'kg',
            'reorder_level' => 5,
            'purchased_packets' => 20,
            'packet_size' => 1,
            'cost_rate' => 40,
            'selling_rate' => 50,
        ], $attributes));
    }

    private function sell(Product $product, $qty)
    {
        return $this->actingAs($this->owner)->post(route('sales.store'), [
            'dokan_id' => $this->dokan->id,
            'sale_date' => '2026-11-28',
            'payment_status' => 'full_paid',
            'items' => [['product_id' => $product->id, 'qty' => $qty]],
        ]);
    }

    public function test_rollback_refuses_when_fractional_quantities_exist(): void
    {
        $this->product(['purchased_packets' => 2.5]);
        $migration = require database_path('migrations/2026_11_28_100000_add_units_and_decimal_quantities.php');

        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_owner_can_create_a_loose_product_with_decimal_stock(): void
    {
        $this->actingAs($this->owner)->post(route('products.store'), [
            'dokan_id' => $this->dokan->id,
            'name' => 'Sugar',
            'unit' => 'kg',
            'purchased_packets' => '12.75',
            'packet_size' => 5, // ignored for loose goods
            'cost_rate' => 42,
            'selling_rate' => 48,
            'reorder_level' => 2,
        ])->assertSessionHasNoErrors();

        $product = Product::where('name', 'Sugar')->firstOrFail();
        $this->assertSame('kg', $product->unit);
        $this->assertSame(12.75, $product->purchased_packets);
        $this->assertSame(1, (int) $product->packet_size);
    }

    public function test_product_without_unit_defaults_to_pieces_and_rejects_decimals(): void
    {
        $payload = [
            'dokan_id' => $this->dokan->id,
            'name' => 'Pen',
            'purchased_packets' => '2.5',
            'packet_size' => 10,
            'cost_rate' => 5,
            'selling_rate' => 8,
            'reorder_level' => 2,
        ];

        $this->actingAs($this->owner)->post(route('products.store'), $payload)
            ->assertSessionHasErrors('purchased_packets');

        $this->actingAs($this->owner)->post(route('products.store'), [...$payload, 'purchased_packets' => 3])
            ->assertSessionHasNoErrors();
        $this->assertSame('pcs', Product::where('name', 'Pen')->value('unit'));
    }

    public function test_selling_loose_quantity_deducts_exact_stock_and_charges_per_kg(): void
    {
        $rice = $this->product();

        $this->sell($rice, '2.5')->assertSessionHasNoErrors();

        $this->assertSame(17.5, $rice->fresh()->purchased_packets);
        $sale = Sale::firstOrFail();
        $this->assertSame('kg', $sale->unit);
        $this->assertSame(2.5, $sale->qty);
        $this->assertSame(125.0, $sale->total_amount);
        $this->assertSame(25.0, $sale->profit);
    }

    public function test_pieces_product_rejects_fractional_sale_and_keeps_stock(): void
    {
        $soap = $this->product(['name' => 'Soap', 'unit' => 'pcs', 'purchased_packets' => 10]);

        $this->sell($soap, '1.5')->assertSessionHasErrors('items.0.qty');

        $this->assertSame(10.0, $soap->fresh()->purchased_packets);
        $this->assertSame(0, Sale::count());
    }

    public function test_deleting_a_loose_sale_restores_the_exact_quantity(): void
    {
        $rice = $this->product();
        $this->sell($rice, '2.5');
        $sale = Sale::firstOrFail();

        $this->actingAs($this->owner)
            ->delete(route('sales.destroy', $sale), ['sale_ids' => [$sale->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame(20.0, $rice->fresh()->purchased_packets);
    }

    public function test_unit_is_locked_once_the_product_has_sales(): void
    {
        $soap = $this->product(['name' => 'Soap', 'unit' => 'pcs', 'purchased_packets' => 10]);
        $this->sell($soap, 2);

        $this->actingAs($this->owner)->put(route('products.update', $soap), [
            'id' => $soap->id,
            'name' => 'Soap',
            'unit' => 'kg',
            'purchased_packets' => 8,
            'packet_size' => 1,
            'cost_rate' => 40,
            'selling_rate' => 50,
            'reorder_level' => 5,
        ])->assertSessionHasErrors('unit');

        $this->assertSame('pcs', $soap->fresh()->unit);
    }

    public function test_update_without_unit_keeps_the_current_unit(): void
    {
        $rice = $this->product();

        $this->actingAs($this->owner)->put(route('products.update', $rice), [
            'id' => $rice->id,
            'name' => 'Rice',
            'purchased_packets' => '19.25',
            'packet_size' => 1,
            'cost_rate' => 40,
            'selling_rate' => 50,
            'reorder_level' => 5,
        ])->assertSessionHasNoErrors();

        $this->assertSame('kg', $rice->fresh()->unit);
        $this->assertSame(19.25, $rice->fresh()->purchased_packets);
    }

    public function test_stock_adjustment_accepts_loose_quantity(): void
    {
        $rice = $this->product();

        $this->actingAs($this->owner)->post(route('stock-adjustments.store'), [
            'product_id' => $rice->id,
            'type' => 'damage',
            'quantity' => '0.75',
            'adjustment_date' => '2026-11-28',
        ])->assertSessionHasNoErrors();

        $this->assertSame(19.25, $rice->fresh()->purchased_packets);
        $adjustment = StockAdjustment::firstOrFail();
        $this->assertSame('kg', $adjustment->unit);
        $this->assertSame(30.0, $adjustment->total_cost);
    }

    public function test_received_purchase_order_adds_loose_stock(): void
    {
        $rice = $this->product();

        $this->actingAs($this->owner)->post(route('orders.store'), [
            'order_date' => '2026-11-28',
            'status' => 'received',
            'items' => [[
                'product_id' => $rice->id,
                'product_name' => 'Rice',
                'quantity' => '10.5',
                'unit_cost' => 40,
                'packet_size' => 25, // ignored for loose goods
            ]],
        ])->assertSessionHasNoErrors();

        $fresh = $rice->fresh();
        $this->assertSame(30.5, $fresh->purchased_packets);
        $this->assertSame(1, (int) $fresh->packet_size);
        $this->assertSame('kg', Order::firstOrFail()->items()->first()->unit);
    }

    public function test_purchase_order_rejects_fractional_pieces(): void
    {
        $soap = $this->product(['name' => 'Soap', 'unit' => 'pcs', 'purchased_packets' => 10]);

        $this->actingAs($this->owner)->post(route('orders.store'), [
            'order_date' => '2026-11-28',
            'status' => 'received',
            'items' => [['product_id' => $soap->id, 'product_name' => 'Soap', 'quantity' => '1.5', 'unit_cost' => 40]],
        ])->assertSessionHasErrors('items.0.quantity');

        $this->assertSame(10.0, $soap->fresh()->purchased_packets);
        $this->assertSame(0, Order::count());
    }
}
