<?php

namespace Tests\Feature;

use App\Models\Coustomer;
use App\Models\CustomerOrder;
use App\Models\Dokan;
use App\Models\MyMoneyConnection;
use App\Models\Order;
use App\Models\OverheadCost;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\MyMoney\MyMoneySync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MyMoneyTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'mm_pk_test';
    private const SECRET = 'mm_sk_test';

    private User $owner;
    private Dokan $dokan;
    private Product $product;
    private Coustomer $customer;

    /** What the stand-in MyMoney holds, and how many changes it was sent. */
    private array $entries = [];
    private int $writes = 0;
    private bool $offline = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-05 10:00:00');

        $this->owner = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->dokan = Dokan::create(['name' => 'TS Medipack', 'owner_id' => $this->owner->id]);
        $this->product = Product::create(['dokan_id' => $this->dokan->id, 'name' => 'Envelope', 'description' => 'x', 'reorder_level' => 1, 'purchased_packets' => 100, 'packet_size' => 1, 'cost_rate' => 70, 'selling_rate' => 100, 'is_active' => true]);
        $this->customer = Coustomer::create(['dokan_id' => $this->dokan->id, 'name' => 'Ravi', 'phone' => '9000000000']);
        $this->actingAs($this->owner);

        Http::preventStrayRequests();
        Http::fake(fn ($request) => $this->myMoney($request));
    }

    private function myMoney($request)
    {
        if ($this->offline) {
            throw new ConnectionException('down');
        }

        $path = parse_url($request->url(), PHP_URL_PATH);
        $signed = implode('.', [$request->header('X-Api-Timestamp')[0], $request->method(), $path, $request->body()]);
        if ($request->header('X-Api-Key')[0] !== self::KEY || ! hash_equals(hash_hmac('sha256', $signed, self::SECRET), $request->header('X-Api-Signature')[0])) {
            return Http::response(['success' => false, 'message' => 'The signature does not match.'], 401);
        }
        if ($path === '/api/accounts') {
            return Http::response(['success' => true, 'business' => 'TS MEDIPACK', 'starts_on' => '2027-01-01', 'accounts' => [
                ['id' => 1, 'name' => 'Cash', 'type' => 'asset'], ['id' => 2, 'name' => 'PNB', 'type' => 'asset'],
            ]]);
        }

        $this->writes++;
        $id = basename($path);
        if ($request->method() === 'DELETE') {
            unset($this->entries[$id]);

            return Http::response(['success' => true, 'deleted' => true]);
        }
        $entry = json_decode($request->body(), true);
        if ($entry['label'] === 'refuse me') {
            return Http::response(['message' => 'x', 'errors' => ['label' => ['That label is not allowed.']]], 422);
        }
        $this->entries[$id] = $entry;

        return Http::response(['success' => true, 'created' => true], 201);
    }

    private function connect(): MyMoneyConnection
    {
        $this->post('/my-money', ['api_key' => self::KEY, 'api_secret' => self::SECRET])->assertSessionHasNoErrors();
        $this->put('/my-money/accounts', ['cash_account_id' => 1, 'bank_account_id' => 2])->assertSessionHasNoErrors();

        return $this->dokan->myMoneyConnection()->first();
    }

    private function sell(array $extra = []): Sale
    {
        $this->post('/sales', [
            'dokan_id' => $this->dokan->id, 'sale_date' => '2027-01-05', 'customer_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'qty' => 3, 'rate' => 100]], ...$extra,
        ])->assertSessionHasNoErrors()->assertRedirect('/sales');

        return Sale::latest('id')->first();
    }

    private function assertSent(array $expected): void
    {
        ksort($expected);
        $actual = array_map(fn ($e) => [$e['type'], (float) $e['amount'], $e['account_id'], $e['transaction_date']], $this->entries);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    public function test_sales_are_added_up_per_day_and_method(): void
    {
        $this->connect();
        $this->sell();
        $this->sell(['paid_by' => 'cash', 'items' => [['product_id' => $this->product->id, 'qty' => 1, 'rate' => 50.5]]]);
        $this->sell(['paid_by' => 'bank']);
        $this->sell(['payment_status' => 'credit']);

        $this->assertSent([
            'sales-2027-01-05-cash' => ['income', 350.5, 1, '2027-01-05'],
            'sales-2027-01-05-bank' => ['income', 300.0, 2, '2027-01-05'],
        ]);
    }

    public function test_a_due_paid_later_counts_on_the_day_it_is_paid(): void
    {
        $this->connect();
        $sale = $this->sell(['payment_status' => 'partially_paid', 'paid_amount' => 100, 'sale_date' => '2027-01-02']);
        $pay = fn (array $data) => $this->patch('/sales/payment-status', ['sale_ids' => [$sale->id], ...$data])->assertSessionHasNoErrors();

        $pay(['payment_status' => 'full_paid', 'paid_by' => 'bank', 'paid_on' => '2027-01-05']);
        $both = [
            'sales-2027-01-02-cash' => ['income', 100.0, 1, '2027-01-02'],
            'sales-2027-01-05-bank' => ['income', 200.0, 2, '2027-01-05'],
        ];
        $this->assertSent($both);

        // Saving again without a change does not merge the two payments.
        $pay(['payment_status' => 'full_paid', 'paid_by' => 'cash', 'paid_on' => '2027-01-05']);
        $this->assertSent($both);

        // Lowering it corrects the latest payment first.
        $pay(['payment_status' => 'partially_paid', 'paid_amount' => 150, 'paid_by' => 'cash', 'paid_on' => '2027-01-05']);
        $this->assertSent([...$both, 'sales-2027-01-05-bank' => ['income', 50.0, 2, '2027-01-05']]);

        $pay(['payment_status' => 'credit']);
        $this->assertSent([]);
        $this->assertDatabaseCount('sale_payments', 0);
    }

    public function test_the_method_of_a_paid_invoice_can_be_corrected(): void
    {
        $this->connect();
        $sale = $this->sell();
        $this->patch('/sales/payment-status', ['sale_ids' => [$sale->id], 'payment_status' => 'full_paid', 'paid_by' => 'bank', 'paid_on' => '2027-01-04']);

        $this->assertSent(['sales-2027-01-04-bank' => ['income', 300.0, 2, '2027-01-04']]);
    }

    public function test_deleting_a_sale_removes_its_money(): void
    {
        $this->connect();
        $sale = $this->sell();
        $this->delete("/sales/{$sale->id}?sale_ids={$sale->id}")->assertRedirect('/sales');

        $this->assertSent([]);
    }

    public function test_editing_a_sale_changes_its_money(): void
    {
        $this->connect();
        $sale = $this->sell();
        $this->put("/sales/{$sale->id}", ['dokan_id' => $this->dokan->id, 'sale_date' => '2027-01-03', 'product_id' => $this->product->id, 'qty' => 2])->assertSessionHasNoErrors();

        $this->assertSent(['sales-2027-01-03-cash' => ['income', 200.0, 1, '2027-01-03']]);
    }

    public function test_an_advance_counts_once_on_its_own_day(): void
    {
        $this->connect();
        $this->post('/customer-orders', [
            'customer_id' => $this->customer->id, 'order_date' => '2027-01-03', 'advance_paid' => 120, 'advance_paid_by' => 'bank',
            'items' => [['product_id' => $this->product->id, 'qty' => 2, 'rate' => 100], ['product_id' => $this->product->id, 'qty' => 1, 'rate' => 100]],
        ])->assertSessionHasNoErrors();
        $advance = ['sales-2027-01-03-bank' => ['income', 120.0, 2, '2027-01-03']];
        $this->assertSent($advance);

        $order = CustomerOrder::sole();
        $this->patch("/customer-orders/{$order->id}/deliver", ['sale_date' => '2027-01-05', 'paid_now' => 100, 'paid_by' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSent([...$advance, 'sales-2027-01-05-cash' => ['income', 100.0, 1, '2027-01-05']]);
        $this->assertEqualsWithDelta(220, SalePayment::sum('amount'), 0.001);

        // Undoing the delivery leaves only the advance; cancelling returns it.
        $ids = Sale::pluck('id')->join(',');
        $this->delete('/sales/'.Sale::first()->id."?sale_ids={$ids}");
        $this->assertSent($advance);
        $this->patch("/customer-orders/{$order->id}/cancel");
        $this->assertSent([]);
    }

    public function test_supplier_orders_are_sent_once_paid(): void
    {
        $this->connect();
        $data = ['order_date' => '2027-01-02', 'status' => 'received', 'items' => [['product_id' => $this->product->id, 'product_name' => 'Envelope', 'quantity' => 10, 'unit_cost' => 70.25]]];
        $this->post('/orders', $data)->assertSessionHasNoErrors();
        $this->assertSent([]);
        $order = Order::sole();
        $this->get('/my-money')->assertInertia(fn (AssertableInertia $page) => $page->where('connection.unrecorded.orders', 1));

        $this->put("/orders/{$order->id}", [...$data, 'paid_by' => 'bank'])->assertSessionHasErrors('paid_on');
        $this->put("/orders/{$order->id}", [...$data, 'paid_by' => 'bank', 'paid_on' => '2027-01-04'])->assertSessionHasNoErrors();
        $this->assertSent(["order-{$order->id}" => ['expense', 702.5, 2, '2027-01-04']]);

        $this->patch("/orders/{$order->id}/status", ['status' => 'cancelled']);
        $this->assertSent([]);
    }

    public function test_overheads_and_staff_pay_are_sent_but_stock_used_in_the_shop_is_not(): void
    {
        $this->connect();
        $this->post('/overhead-costs', ['dokan_id' => $this->dokan->id, 'cost_date' => '2027-01-05', 'description' => 'Petrol', 'amount' => 500, 'paid_by' => 'cash'])->assertSessionHasNoErrors();
        $petrol = OverheadCost::sole();
        $this->post('/staff/pay', ['user_id' => $this->owner->id, 'type' => 'bonus', 'period' => '2027-01', 'payment_date' => '2027-01-05', 'amount' => 90, 'paid_by' => 'bank'])->assertSessionHasNoErrors();
        $pay = OverheadCost::latest('id')->first();
        $this->post('/stock-adjustments', ['product_id' => $this->product->id, 'type' => 'shop_use', 'quantity' => 1, 'adjustment_date' => '2027-01-05', 'create_overhead_expense' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('overhead_costs', 3);

        $this->assertSent([
            "overhead-{$petrol->id}" => ['expense', 500.0, 1, '2027-01-05'],
            "overhead-{$pay->id}" => ['expense', 90.0, 2, '2027-01-05'],
        ]);
        $this->get('/my-money')->assertInertia(fn (AssertableInertia $page) => $page->where('connection.unrecorded.overheads', 0)->where('connection.waiting', 0));
    }

    public function test_only_changes_are_sent_and_nothing_from_before_the_start_date(): void
    {
        $this->sell(['sale_date' => '2026-12-31']);
        $connection = $this->connect();
        $this->assertSame(0, $this->writes);

        $this->sell();
        $this->assertSame(1, $this->writes);
        app(MyMoneySync::class)->run($connection->fresh());
        $this->assertSame(1, $this->writes);

        // MyMoney's start date moved past this entry: it stays there as it is.
        $connection->update(['starts_on' => '2027-01-06']);
        $this->travelTo('2027-01-07 10:00:00');
        app(MyMoneySync::class)->run($connection->fresh());
        $this->assertSame(1, $this->writes);
    }

    public function test_a_sale_is_saved_when_mymoney_is_down_and_sent_later(): void
    {
        $connection = $this->connect();
        $this->offline = true;
        $this->sell();
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame('MyMoney could not be reached.', $connection->fresh()->last_error);

        $this->offline = false;
        $this->post('/my-money/send')->assertSessionHas('success');
        $this->assertCount(1, $this->entries);
        $this->assertNull($connection->fresh()->last_error);
    }

    public function test_one_refused_entry_does_not_hold_up_the_others(): void
    {
        $connection = $this->connect();
        foreach (['refuse me', 'Tea'] as $description) {
            $this->post('/overhead-costs', ['dokan_id' => $this->dokan->id, 'cost_date' => '2027-01-05', 'description' => $description, 'amount' => 10, 'paid_by' => 'cash']);
        }

        $this->assertSame(['Tea'], array_values(array_column($this->entries, 'label')));
        $this->assertStringContainsString('refuse me', $connection->fresh()->last_error);
    }

    public function test_a_wrong_secret_is_not_saved_and_the_right_one_is_encrypted(): void
    {
        $this->post('/my-money', ['api_key' => self::KEY, 'api_secret' => 'mm_sk_wrong'])->assertSessionHasErrors('api_key');
        $this->assertDatabaseCount('my_money_connections', 0);

        $this->connect();
        $this->assertNotSame(self::SECRET, DB::table('my_money_connections')->value('api_secret'));
        $this->get('/my-money')->assertOk()->assertDontSee(self::SECRET);
        $this->put('/my-money/accounts', ['cash_account_id' => 1, 'bank_account_id' => 1])->assertSessionHasErrors('bank_account_id');
        $this->put('/my-money/accounts', ['cash_account_id' => 1, 'bank_account_id' => 99])->assertSessionHasErrors('bank_account_id');
    }

    public function test_only_the_owner_manages_it_but_staff_sales_are_sent_too(): void
    {
        $this->connect();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'dokan_id' => $this->dokan->id]));

        $this->get('/my-money')->assertForbidden();
        $this->post('/my-money/send')->assertForbidden();
        $this->delete('/my-money')->assertForbidden();

        $this->sell(['paid_by' => 'bank']);
        $this->assertCount(1, $this->entries);
    }

    public function test_the_migration_keeps_what_old_sales_had_collected(): void
    {
        $old = $this->sell(['payment_status' => 'partially_paid', 'paid_amount' => 100, 'sale_date' => '2026-12-20']);
        $this->sell(['sale_date' => '2026-12-21']);
        $this->sell(['payment_status' => 'credit', 'sale_date' => '2026-12-22']);
        // Fully paid sales from before paid amounts were stored have 0 there.
        Sale::where('payment_status', 'full_paid')->update(['paid_amount' => 0]);

        $migration = require database_path('migrations/2026_12_31_100000_add_paid_by.php');
        $migration->down();
        $migration->up();
        $this->assertSame([100.0, 300.0], SalePayment::orderBy('id')->pluck('amount')->all());

        // The rest of the old due is new money; the first part is not counted again.
        $this->connect();
        $this->patch('/sales/payment-status', ['sale_ids' => [$old->id], 'payment_status' => 'full_paid', 'paid_by' => 'cash', 'paid_on' => '2027-01-05']);
        $this->assertSent(['sales-2027-01-05-cash' => ['income', 200.0, 1, '2027-01-05']]);
    }
}
