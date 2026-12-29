<?php

namespace Tests\Feature;

use App\Models\Coustomer;
use App\Models\CoustomerGroup;
use App\Models\Dokan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerFormTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Dokan $dokan;

    private Coustomer $rahim;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->dokan = Dokan::create(['name' => 'Test Dokan', 'owner_id' => $this->owner->id]);
        $group = CoustomerGroup::create([
            'dokan_id' => $this->dokan->id, 'name' => 'Dealer', 'discount_type' => 3, 'discount_value' => 5, 'is_active' => true,
        ]);
        $this->rahim = Coustomer::create(['dokan_id' => $this->dokan->id, 'name' => 'Rahim', 'coustomer_group_id' => $group->id]);
    }

    public function test_pages_open_and_expose_contact_details_only(): void
    {
        $this->actingAs($this->owner)->get(route('coustomers.create'))->assertOk();
        $this->actingAs($this->owner)->get(route('coustomers.edit', $this->rahim))
            ->assertInertia(fn (Assert $page) => $page->component('coustomer/form')
                ->where('customer', ['id' => $this->rahim->id, 'name' => 'Rahim', 'shop_name' => null, 'phone' => null, 'email' => null]));
    }

    public function test_another_shop_cannot_open_the_customer(): void
    {
        $other = User::factory()->create();
        Dokan::create(['name' => 'Other', 'owner_id' => $other->id]);

        $this->actingAs($other)->get(route('coustomers.edit', $this->rahim))->assertForbidden();
    }

    public function test_saving_from_the_bill_stays_on_the_page_and_keeps_the_group(): void
    {
        $this->actingAs($this->owner)->put(route('coustomers.update', $this->rahim), [
            'dokan_id' => $this->dokan->id, 'from_bill' => true, 'name' => 'Rahim Khan', 'phone' => '98300',
        ])->assertRedirect(route('coustomers.edit', $this->rahim));

        $this->rahim->refresh();
        $this->assertSame('Rahim Khan', $this->rahim->name);
        $this->assertNotNull($this->rahim->coustomer_group_id);

        $this->post(route('coustomers.store'), ['dokan_id' => $this->dokan->id, 'from_bill' => true, 'name' => 'Karim'])
            ->assertRedirect(route('coustomers.edit', Coustomer::firstWhere('name', 'Karim')));
    }

    public function test_saving_from_the_customers_page_still_returns_there(): void
    {
        $this->actingAs($this->owner)
            ->post(route('coustomers.store'), ['dokan_id' => $this->dokan->id, 'name' => 'Karim'])
            ->assertRedirect(route('coustomers.index'));
    }
}
