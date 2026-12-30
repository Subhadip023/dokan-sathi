<?php

namespace Tests\Feature;

use App\Models\Dokan;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StaffPayRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffPayRateTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $ravi;

    private Dokan $dokan;

    private Product $soap;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15');
        $this->owner = User::factory()->create();
        $this->dokan = Dokan::create(['name' => 'Test Dokan', 'owner_id' => $this->owner->id]);
        $this->ravi = User::factory()->create([
            'role' => User::ROLE_EMPLOYEE, 'dokan_id' => $this->dokan->id, 'pay_start_month' => '2026-10',
            'salary_type' => 'monthly', 'salary_amount' => 8000, 'commission_type' => 'profit', 'commission_rate' => 10,
        ]);
        $this->soap = Product::create([
            'dokan_id' => $this->dokan->id, 'name' => 'Soap', 'reorder_level' => 1,
            'purchased_packets' => 1000, 'packet_size' => 1, 'cost_rate' => 60, 'selling_rate' => 100,
        ]);
    }

    /** Each unit sold makes ₹40 profit. */
    private function sale(string $date, int $qty, ?User $seller = null): void
    {
        Sale::create([
            'dokan_id' => $this->dokan->id, 'sale_date' => $date, 'product_id' => $this->soap->id, 'sold_by' => $seller?->id,
            'qty' => $qty, 'packet_size' => 1, 'rate' => 100, 'cost_rate' => 60, 'discount' => 0,
        ]);
    }

    private function save(User $u, array $pay)
    {
        $u = $u->fresh();

        return $this->actingAs($this->owner)->put(route('staff.update', $u), $pay + [
            'name' => $u->name, 'email' => $u->email, 'role' => $u->role,
            'salary_type' => $u->salary_type, 'salary_amount' => $u->salary_amount,
            'commission_type' => $u->commission_type, 'commission_rate' => $u->commission_rate,
            'pay_start_month' => $u->pay_start_month,
        ]);
    }

    private function row(User $u, string $month): ?array
    {
        $rows = $this->actingAs($this->owner)->get(route('staff.pay', ['month' => $month]))->viewData('page')['props']['statement']['rows'];

        return collect(json_decode(json_encode($rows), true))->firstWhere('id', $u->id);
    }

    public function test_raise_does_not_change_earlier_months(): void
    {
        $this->sale('2026-11-05', 10, $this->ravi); // 400 profit, 10% = 40
        $this->sale('2026-12-05', 10, $this->ravi);
        $this->assertEquals(16040, $this->row($this->ravi, '2026-12')['previous_balance']);

        $this->save($this->ravi, ['salary_amount' => 10000, 'commission_rate' => 20])->assertSessionHasNoErrors();

        $december = $this->row($this->ravi, '2026-12');
        $this->assertEquals(16040, $december['previous_balance']);
        $this->assertEquals(10000, $december['salary_due']);
        $this->assertEquals(80, $december['commission_due']);

        $november = $this->row($this->ravi, '2026-11');
        $this->assertEquals(8000, $november['salary_amount']);
        $this->assertEquals(40, $november['commission_due']);
    }

    public function test_change_can_be_backdated_and_then_corrected(): void
    {
        $this->save($this->ravi, ['salary_amount' => 10000]);
        // Same pay, but it should have started in November.
        $this->save($this->ravi, ['pay_change_month' => '2026-11'])->assertSessionHasNoErrors();

        $this->assertEquals(8000, $this->row($this->ravi, '2026-10')['salary_due']);
        $this->assertEquals(10000, $this->row($this->ravi, '2026-11')['salary_due']);
        $this->assertEquals(10000, $this->row($this->ravi, '2026-12')['salary_due']);
        $this->assertSame(['2026-10', '2026-11'], $this->ravi->payRates()->pluck('from_month')->all());
    }

    public function test_future_month_is_rejected(): void
    {
        $this->save($this->ravi, ['salary_amount' => 10000, 'pay_change_month' => '2027-01'])->assertSessionHasErrors('pay_change_month');
        $this->assertSame(8000.0, $this->ravi->fresh()->salary_amount);
    }

    public function test_editing_other_details_or_setting_first_pay_records_no_history(): void
    {
        $this->save($this->ravi, ['name' => 'Ravi K'])->assertSessionHasNoErrors();
        $new = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'dokan_id' => $this->dokan->id]);
        $this->save($new, ['salary_type' => 'monthly', 'salary_amount' => 5000])->assertSessionHasNoErrors();

        $this->assertSame(0, StaffPayRate::count());
        $this->assertEquals(5000, $this->row($new, '2026-12')['balance']);
    }

    public function test_stopping_pay_keeps_what_is_still_owed(): void
    {
        $this->save($this->ravi, ['salary_type' => 'none', 'commission_type' => 'none']);

        $row = $this->row($this->ravi, '2026-12');
        $this->assertNull($row['salary_due']);
        $this->assertEquals(16000, $row['balance']); // October and November
    }

    public function test_owner_commission_on_all_shop_sales_starts_from_the_chosen_month(): void
    {
        $this->owner->update(['commission_type' => 'profit', 'commission_rate' => 5, 'pay_start_month' => '2026-11']);
        foreach (['2026-11-05', '2026-12-05'] as $date) {
            $this->sale($date, 10);              // owner's own: 400 profit
            $this->sale($date, 20, $this->ravi); // Ravi's: 800 profit
        }
        $this->assertEquals(20, $this->row($this->owner, '2026-12')['commission_due']);

        $this->save($this->owner, ['commission_scope' => 'all'])->assertSessionHasNoErrors();

        $december = $this->row($this->owner, '2026-12');
        $this->assertEquals(60, $december['commission_due']); // 5% of 1200
        $this->assertEquals(1200, $december['sales_profit']);
        $this->assertEquals(20, $december['previous_balance']); // November unchanged
        // Staff commission is not reduced.
        $this->assertEquals(80, $this->row($this->ravi, '2026-12')['commission_due']);
    }

    public function test_staff_cannot_be_given_commission_on_all_shop_sales(): void
    {
        $this->sale('2026-12-05', 10);
        $this->save($this->ravi, ['commission_scope' => 'all']);

        $this->assertSame('own', $this->ravi->fresh()->commission_scope);
        $this->assertEquals(0, $this->row($this->ravi, '2026-12')['commission_due']);
    }

    public function test_partner_can_earn_on_all_shop_sales_alongside_the_owner(): void
    {
        $this->owner->update(['commission_type' => 'profit', 'commission_rate' => 20, 'pay_start_month' => '2026-12']);
        $partner = User::factory()->create([
            'role' => User::ROLE_ADMIN, 'dokan_id' => $this->dokan->id, 'pay_start_month' => '2026-12',
            'commission_type' => 'profit', 'commission_rate' => 15,
        ]);
        $this->sale('2026-12-05', 10); // 400 profit, credited to the owner
        $this->assertEquals(0, $this->row($partner, '2026-12')['commission_due']);

        $this->save($partner, ['commission_scope' => 'all'])->assertSessionHasNoErrors();
        $this->assertEquals(60, $this->row($partner, '2026-12')['commission_due']);
        $this->assertEquals(80, $this->row($this->owner, '2026-12')['commission_due']);

        // No longer a partner: back to own sales only.
        $this->save($partner, ['role' => User::ROLE_EMPLOYEE]);
        $this->assertSame('own', $partner->fresh()->commission_scope);
        $this->assertEquals(0, $this->row($partner, '2026-12')['commission_due']);
    }

    public function test_another_shops_sales_never_count(): void
    {
        $this->owner->update(['commission_type' => 'profit', 'commission_rate' => 5, 'commission_scope' => 'all', 'pay_start_month' => '2026-12']);
        $other = Dokan::create(['name' => 'Other', 'owner_id' => User::factory()->create()->id]);
        $this->sale('2026-12-05', 10);
        Sale::latest('id')->first()->update(['dokan_id' => $other->id]);

        $this->assertEquals(0, $this->row($this->owner, '2026-12')['commission_due']);
    }
}
