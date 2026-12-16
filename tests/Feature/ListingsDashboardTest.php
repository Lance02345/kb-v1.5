<?php

namespace Tests\Feature;

use App\Models\Carevent;
use App\Models\Garage;
use App\Models\Listing;
use App\Models\SparePart;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListingsDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function listing(?User $owner = null): int
    {
        return Listing::create(['ads_status' => 'Approved', 'user_id' => ($owner ?? $this->user)->id])->id;
    }

    private function part(string $name, int $price = 5000, ?User $owner = null): SparePart
    {
        $owner ??= $this->user;

        return SparePart::create([
            'category' => 'Brakes', 'make' => 'Toyota', 'item_name' => $name, 'item_description' => 'x', 'condition' => 'Used',
            'location' => 'Nairobi', 'price' => $price, 'user_id' => $owner->id, 'listing_id' => $this->listing($owner),
        ]);
    }

    public function test_every_kind_of_listing_is_shown_and_counted(): void
    {
        $part = $this->part('Brake pads');
        Garage::create(['garage_title' => 'Best Garage', 'garage_location' => 'Thika', 'garage_description' => 'x', 'user_id' => $this->user->id, 'listing_id' => $this->listing()]);
        Carevent::create(['event_title' => 'Car Meet', 'event_location' => 'Nakuru', 'user_id' => $this->user->id, 'listing_id' => $this->listing()]);
        Vehicle::forceCreate(['listing_id' => $this->listing(), 'price' => '900000', 'year_of_build' => '2015', 'views' => 0]);
        $this->part('Private part', 1, User::factory()->create());

        foreach (['/user/my_list', '/user/active_list'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('Brake pads')->assertSee('Best Garage')->assertSee('Car Meet')->assertSee('2015')
                ->assertSee(route('user.sparepartsedit', $part->id))
                ->assertSee('All 4')->assertSee('Active 4')
                ->assertDontSee('Private part');
        }
        $this->get('/user/sold_list')->assertOk()->assertDontSee('Brake pads')->assertSee('No listings found');
    }

    public function test_deleted_parts_leave_the_list_and_the_count(): void
    {
        $this->part('Brake pads');
        $copy = $this->part('Copy of pads');

        $this->delete(route('user.sparepartsdestroy', $copy->id));

        $this->get('/user/my_list')->assertSee('All 1')->assertSee('Brake pads')->assertDontSee('Copy of pads');
    }

    public function test_search_and_price_sort_include_parts(): void
    {
        $this->part('Cheap pads', 100);
        $this->part('Dear bonnet', 9000);

        $this->get('/user/my_list?q=bonnet')->assertSee('Dear bonnet')->assertDontSee('Cheap pads');
        $this->get('/user/my_list?sort=price_high')->assertSeeInOrder(['Dear bonnet', 'Cheap pads']);
        $this->get('/user/my_list?sort=price_low')->assertSeeInOrder(['Cheap pads', 'Dear bonnet']);
    }
}
