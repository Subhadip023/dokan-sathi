<?php

namespace Tests\Feature;

use App\Models\Dokan;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Runs the real migration over rows shaped like production data from before units existed.
 * Migrates without a wrapping test transaction so the migration runs as it would on deploy.
 * (Not DatabaseMigrations: its teardown rolls back every migration, and an older, unrelated
 * migration — add_slug_to_dokans_table — cannot roll back on SQLite.)
 */
class LooseUnitsMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
    }

    public function test_migration_keeps_existing_rows_unchanged(): void
    {
        $owner = User::factory()->create();
        $dokan = Dokan::create(['name' => 'Old Dokan', 'owner_id' => $owner->id]);

        $migration = require database_path('migrations/2026_11_28_100000_add_units_and_decimal_quantities.php');
        $migration->down();

        // Rows shaped exactly like production data before this change.
        $productId = DB::table('products')->insertGetId([
            'dokan_id' => $dokan->id, 'name' => 'Old Soap', 'reorder_level' => 5,
            'purchased_packets' => 37, 'packet_size' => 12, 'cost_rate' => 100, 'selling_rate' => 120,
        ]);
        DB::table('sales')->insert([
            'dokan_id' => $dokan->id, 'sale_date' => '2026-10-01', 'product_id' => $productId,
            'qty' => 3, 'packet_size' => 12, 'rate' => 120, 'cost_rate' => 100, 'discount' => 0,
        ]);

        $migration->up();

        $product = Product::find($productId);
        $this->assertSame('pcs', $product->unit);
        $this->assertSame(37.0, $product->purchased_packets);
        $this->assertSame(12, (int) $product->packet_size);
        $this->assertFalse($product->isLoose());

        $sale = Sale::where('product_id', $productId)->first();
        $this->assertSame('pcs', $sale->unit);
        $this->assertSame(3.0, $sale->qty);
        $this->assertSame(360.0, $sale->total_amount);
        $this->assertSame(36.0, $sale->total_pieces);
    }

    public function test_migration_runs_cleanly_through_artisan_rollback_and_back(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('products', 'unit'));
    }
}
