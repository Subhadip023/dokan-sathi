<?php

namespace Tests\Feature;

use App\Models\Dokan;
use App\Models\OverheadCost;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StaffPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffPayTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $ravi;

    private Dokan $dokan;

    private Product $envelope;

    protected function setUp(): void
    {
        parent::setUp();

        // Pay set without a "Pay from" month starts in the current month; the tests use December 2026.
        $this->travelTo('2026-12-15');
        $this->owner = User::factory()->create();
        $this->dokan = Dokan::create(['name' => 'Test Dokan', 'owner_id' => $this->owner->id]);
        $this->ravi = User::factory()->create([
            'role' => User::ROLE_EMPLOYEE, 'dokan_id' => $this->dokan->id,
            'salary_type' => 'monthly', 'salary_amount' => 8000,
            'commission_type' => 'profit', 'commission_rate' => 10,
        ]);
        $this->envelope = Product::create([
            'dokan_id' => $this->dokan->id, 'name' => 'Envelope', 'reorder_level' => 1,
            'purchased_packets' => 1000, 'packet_size' => 100, 'cost_rate' => 60, 'selling_rate' => 100,
        ]);
    }

    private function sellAs(User $user, int $qty, string $date = '2026-12-05'): void
    {
        $this->actingAs($user)->post(route('sales.store'), [
            'dokan_id' => $this->dokan->id,
            'sale_date' => $date,
            'payment_status' => 'full_paid',
            'items' => [['product_id' => $this->envelope->id, 'qty' => $qty, 'rate' => 100, 'discount' => 0]],
        ])->assertSessionHasNoErrors();
    }

    public function test_sale_records_who_sold_it(): void
    {
        $this->sellAs($this->ravi, 2);

        $this->assertSame($this->ravi->id, (int) Sale::latest('id')->first()->sold_by);
    }

    public function test_owner_can_credit_a_sale_to_staff_who_does_not_log_in(): void
    {
        $this->actingAs($this->owner)->post(route('sales.store'), [
            'dokan_id' => $this->dokan->id, 'sale_date' => '2026-12-05', 'payment_status' => 'full_paid',
            'sold_by' => $this->ravi->id,
            'items' => [['product_id' => $this->envelope->id, 'qty' => 10, 'rate' => 100, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $sale = Sale::latest('id')->firstOrFail();
        $this->assertSame($this->ravi->id, (int) $sale->sold_by);

        // Commission goes to Ravi: 10% of 400 profit.
        $this->actingAs($this->owner)->get(route('staff.pay', ['month' => '2026-12']))
            ->assertInertia(fn (Assert $page) => $page->where('statement.rows.0.commission_due', 40));

        // Owner can move the credit back to themselves: stored as NULL (= owner).
        $this->actingAs($this->owner)->patch(route('sales.sold-by'), ['sale_ids' => [$sale->id], 'sold_by' => $this->owner->id])
            ->assertSessionHasNoErrors();
        $this->assertNull($sale->fresh()->sold_by);
    }

    public function test_owner_earns_salary_and_commission_on_sales_without_sold_by(): void
    {
        // Owner sets pay for themselves: salary and commission.
        $this->actingAs($this->owner)->put(route('staff.update', $this->owner), [
            'name' => $this->owner->name, 'email' => $this->owner->email, 'role' => User::ROLE_ADMIN,
            'salary_type' => 'monthly', 'salary_amount' => 10000,
            'commission_type' => 'profit', 'commission_rate' => 20,
        ])->assertSessionHasNoErrors();
        $this->assertSame('profit', $this->owner->fresh()->commission_type);

        // Owner's own sale (no Sold by) + an old sale with no seller: both are the owner's.
        $this->sellAs($this->owner, 2);                         // 200 revenue, 80 profit
        $this->assertNull(Sale::latest('id')->first()->sold_by);
        Sale::latest('id')->first()->replicate()->fill(['sold_by' => null])->save(); // another 80 profit
        // Ravi's sale is not the owner's.
        $this->sellAs($this->ravi, 10);                         // 400 profit

        $this->actingAs($this->owner)->get(route('staff.pay', ['month' => '2026-12']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('statement.rows', 2)
                ->where('statement.rows.0.id', $this->owner->id)
                ->where('statement.rows.0.sales_profit', 160)
                ->where('statement.rows.0.salary_due', 10000)
                ->where('statement.rows.0.commission_due', 32) // 20% of 160
                ->where('statement.rows.1.id', $this->ravi->id)
                ->where('statement.rows.1.commission_due', 40));

        // Owner is the empty option in the picker, not listed again.
        $this->actingAs($this->owner)->get(route('sales.create'))
            ->assertInertia(fn (Assert $page) => $page->has('staff', 1)->where('staff.0.id', $this->ravi->id));
    }

    public function test_cleanup_migration_uncredits_owner_sales(): void
    {
        $this->sellAs($this->ravi, 1);
        $this->sellAs($this->owner, 1);
        $ownerSale = Sale::latest('id')->first();
        $ownerSale->update(['sold_by' => $this->owner->id]); // as recorded before this fix
        $this->owner->update(['commission_type' => 'profit', 'commission_rate' => 20]);

        (require database_path('migrations/2026_12_02_200000_owner_sales_earn_no_commission.php'))->up();

        $this->assertNull($ownerSale->fresh()->sold_by);
        $this->assertSame($this->ravi->id, (int) Sale::where('sold_by', $this->ravi->id)->value('sold_by'));
        $this->assertSame('none', $this->owner->fresh()->commission_type);
    }

    public function test_employee_cannot_credit_someone_else_and_strangers_are_rejected(): void
    {
        $colleague = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'dokan_id' => $this->dokan->id]);

        // An employee's sale is always theirs, whatever they send.
        $this->actingAs($this->ravi)->post(route('sales.store'), [
            'dokan_id' => $this->dokan->id, 'sale_date' => '2026-12-05', 'payment_status' => 'full_paid',
            'sold_by' => $colleague->id,
            'items' => [['product_id' => $this->envelope->id, 'qty' => 1, 'rate' => 100, 'discount' => 0]],
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->ravi->id, (int) Sale::latest('id')->first()->sold_by);

        // Employees can't change sold-by on invoices.
        $this->actingAs($this->ravi)->patch(route('sales.sold-by'), ['sale_ids' => [Sale::latest('id')->first()->id], 'sold_by' => $colleague->id])
            ->assertForbidden();

        // Owner can't credit someone from another store.
        $otherOwner = User::factory()->create();
        $other = Dokan::create(['name' => 'Other', 'owner_id' => $otherOwner->id]);
        $stranger = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'dokan_id' => $other->id]);
        $this->actingAs($this->owner)->post(route('sales.store'), [
            'dokan_id' => $this->dokan->id, 'sale_date' => '2026-12-05', 'payment_status' => 'full_paid',
            'sold_by' => $stranger->id,
            'items' => [['product_id' => $this->envelope->id, 'qty' => 1, 'rate' => 100, 'discount' => 0]],
        ])->assertSessionHasErrors('sold_by');
    }

    public function test_statement_commission_payments_and_overheads(): void
    {
        // Ravi sells 10 x 100 = 1000 revenue, 400 gross profit -> 10% commission = 40.
        $this->sellAs($this->ravi, 10);
        // Owner's own sale earns Ravi nothing; a November sale is outside the month.
        $this->sellAs($this->owner, 5);
        $this->sellAs($this->ravi, 3, '2026-11-20');

        // Advance 3000, then salary 5000 (the rest).
        foreach ([['advance', 3000], ['salary', 5000]] as [$type, $amount]) {
            $this->actingAs($this->owner)->post(route('staff.pay.store'), [
                'user_id' => $this->ravi->id, 'type' => $type, 'period' => '2026-12',
                'payment_date' => '2026-12-28', 'amount' => $amount, 'note' => 'cash',
            ])->assertSessionHasNoErrors();
        }

        // Every payment is an overhead, so the P&L includes it.
        $this->assertSame(2, OverheadCost::where('dokan_id', $this->dokan->id)->count());
        $this->assertSame(8000.0, (float) OverheadCost::sum('amount'));
        $this->assertStringContainsString('Staff advance: '.$this->ravi->name.' (Dec 2026)', OverheadCost::first()->description);

        $this->actingAs($this->owner)->get(route('staff.pay', ['month' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/pay')
                ->has('statement.rows', 1) // owner hidden: no pay set up
                ->where('statement.rows.0.name', $this->ravi->name)
                ->where('statement.rows.0.sales_count', 1)
                ->where('statement.rows.0.sales_revenue', 1000)
                ->where('statement.rows.0.sales_profit', 400)
                ->where('statement.rows.0.salary_due', 8000)
                ->where('statement.rows.0.commission_due', 40)
                ->where('statement.rows.0.advance', 3000)
                ->where('statement.rows.0.salary_paid', 5000)
                ->where('statement.rows.0.balance', 40) // 8000 + 40 - 5000 - 3000
                ->where('statement.rows.0.total_cost', 8040) // salary + commission
                ->where('statement.totals.total_cost', 8040)
                ->has('statement.payments', 2)
            );
    }

    public function test_unpaid_salary_and_commission_carry_forward(): void
    {
        $this->ravi->update(['pay_start_month' => '2026-10']);
        $pay = fn (string $period, float $amount) => $this->actingAs($this->owner)->post(route('staff.pay.store'), [
            'user_id' => $this->ravi->id, 'type' => 'salary', 'period' => $period,
            'payment_date' => $period.'-28', 'amount' => $amount,
        ])->assertSessionHasNoErrors();

        $pay('2026-10', 8000);                 // October paid in full
        $this->sellAs($this->ravi, 10, '2026-11-10'); // November: 40 commission, nothing paid

        $row = fn (string $month) => $this->actingAs($this->owner)->get(route('staff.pay', ['month' => $month]));

        // December: November's 8040 is carried forward.
        $row('2026-12')->assertInertia(fn (Assert $page) => $page
            ->where('statement.rows.0.previous_balance', 8040)
            ->where('statement.rows.0.month_balance', 8000)
            ->where('statement.rows.0.balance', 16040)
            ->where('statement.totals.balance', 16040));

        // Paying everything in December clears it; January starts fresh.
        $pay('2026-12', 16040);
        $row('2026-12')->assertInertia(fn (Assert $page) => $page->where('statement.rows.0.balance', 0));
        $row('2027-01')->assertInertia(fn (Assert $page) => $page
            ->where('statement.rows.0.previous_balance', 0)
            ->where('statement.rows.0.balance', 8000));

        // Nothing is owed before "Pay from".
        $row('2026-09')->assertInertia(fn (Assert $page) => $page
            ->where('statement.rows.0.salary_due', null)
            ->where('statement.rows.0.balance', 0));
    }

    public function test_pay_from_defaults_to_this_month_when_pay_is_set(): void
    {
        $helper = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'dokan_id' => $this->dokan->id]);

        $this->actingAs($this->owner)->put(route('staff.update', $helper), [
            'name' => 'Helper', 'email' => $helper->email, 'role' => User::ROLE_EMPLOYEE,
            'salary_type' => 'monthly', 'salary_amount' => 5000, 'commission_type' => 'none',
        ])->assertSessionHasNoErrors();
        $this->assertSame(now()->format('Y-m'), $helper->fresh()->pay_start_month);

        $this->actingAs($this->owner)->put(route('staff.update', $helper), [
            'name' => 'Helper', 'email' => $helper->email, 'role' => User::ROLE_EMPLOYEE,
            'salary_type' => 'monthly', 'salary_amount' => 5000, 'commission_type' => 'none', 'pay_start_month' => '2026-08',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-08', $helper->fresh()->pay_start_month);
    }

    public function test_total_cost_for_daily_wage_with_bonus(): void
    {
        $this->ravi->update(['salary_type' => 'daily', 'salary_amount' => 400, 'commission_type' => 'none', 'commission_rate' => 0]);

        foreach ([['salary', 2000, '5 days'], ['bonus', 500, null], ['advance', 300, null]] as [$type, $amount, $note]) {
            $this->actingAs($this->owner)->post(route('staff.pay.store'), [
                'user_id' => $this->ravi->id, 'type' => $type, 'period' => '2026-12',
                'payment_date' => '2026-12-28', 'amount' => $amount, 'note' => $note,
            ])->assertSessionHasNoErrors();
        }

        $this->actingAs($this->owner)->get(route('staff.pay', ['month' => '2026-12']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('statement.rows.0.salary_earned', 2000)   // daily: what was paid
                ->where('statement.rows.0.total_cost', 2500)      // 2000 salary + 500 bonus; advance isn't extra
                ->where('statement.rows.0.total_paid', 2800)
                ->where('statement.rows.0.balance', -300));       // advance not yet covered by days worked
    }

    public function test_deleting_payment_or_its_overhead_keeps_both_in_step(): void
    {
        $pay = fn () => $this->actingAs($this->owner)->post(route('staff.pay.store'), [
            'user_id' => $this->ravi->id, 'type' => 'salary', 'period' => '2026-12',
            'payment_date' => '2026-12-28', 'amount' => 1000,
        ]);

        $pay();
        $payment = StaffPayment::firstOrFail();
        $this->actingAs($this->owner)->delete(route('staff.pay.destroy', $payment))->assertSessionHasNoErrors();
        $this->assertSame(0, StaffPayment::count());
        $this->assertSame(0, OverheadCost::count());

        // Deleting the overhead from the Overheads page removes the payment too;
        // editing it updates the payment.
        $pay();
        $overhead = OverheadCost::firstOrFail();
        $overhead->update(['amount' => 1200]);
        $this->assertSame(1200.0, StaffPayment::firstOrFail()->amount);
        $overhead->delete();
        $this->assertSame(0, StaffPayment::count());
    }

    public function test_staff_form_saves_pay_settings(): void
    {
        $this->actingAs($this->owner)->put(route('staff.update', $this->ravi), [
            'name' => 'Ravi', 'email' => $this->ravi->email, 'role' => User::ROLE_EMPLOYEE,
            'salary_type' => 'daily', 'salary_amount' => 400,
            'commission_type' => 'none', 'commission_rate' => 15,
        ])->assertSessionHasNoErrors();

        $this->ravi->refresh();
        $this->assertSame('daily', $this->ravi->salary_type);
        $this->assertSame(400.0, $this->ravi->salary_amount);
        $this->assertSame('none', $this->ravi->commission_type);
        $this->assertSame(0.0, $this->ravi->commission_rate); // cleared when type is none
    }

    public function test_only_owner_and_only_own_staff(): void
    {
        $this->actingAs($this->ravi)->get(route('staff.pay'))->assertForbidden();

        $otherOwner = User::factory()->create();
        $other = Dokan::create(['name' => 'Other', 'owner_id' => $otherOwner->id]);
        $stranger = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'dokan_id' => $other->id]);

        $this->actingAs($this->owner)->post(route('staff.pay.store'), [
            'user_id' => $stranger->id, 'type' => 'bonus', 'period' => '2026-12',
            'payment_date' => '2026-12-28', 'amount' => 500,
        ])->assertForbidden();
        $this->assertSame(0, OverheadCost::count());
    }
}
