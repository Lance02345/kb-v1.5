<?php

namespace Tests\Feature;

use App\Models\Favourites;
use App\Models\Listing;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FavouritesTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_save_view_and_remove_a_favourite(): void
    {
        $user = User::factory()->create();
        $listing = Listing::create(['ads_status' => 'Approved', 'user_id' => $user->id]);
        $vehicle = new Vehicle(['price' => '100000', 'year_of_build' => 2015, 'views' => 0]);
        $vehicle->listing_id = $listing->id;
        $vehicle->save();

        $this->actingAs($user);

        // Saving twice must not create a duplicate.
        $this->post('/add-to-favorites', ['vehicle_id' => $vehicle->id])->assertSessionHas('success');
        $this->post('/add-to-favorites', ['vehicle_id' => $vehicle->id])->assertSessionHas('info');
        $this->assertSame(1, Favourites::where('user_id', $user->id)->count());

        $this->get('/user/favourite_list')
            ->assertOk()
            ->assertSee(route('vehicle', [$listing->id, $vehicle->id]));

        $this->post('/user/favorites/remove', ['vehicle_id' => $vehicle->id])->assertSessionHas('success');
        $this->assertSame(0, Favourites::count());
    }

    public function test_guests_are_sent_to_login_then_back_to_favourites(): void
    {
        $this->post('/add-to-favorites', ['vehicle_id' => 1])->assertRedirect('/login');
        $this->assertSame(0, Favourites::count());

        $this->get('/favourite_list')->assertRedirect('/login');

        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/favourite_list');
        $this->get('/favourite_list')->assertOk();
    }
}
