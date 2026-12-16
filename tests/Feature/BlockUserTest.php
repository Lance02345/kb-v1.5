<?php

namespace Tests\Feature;

use App\Livewire\LandingVehicleBrowser;
use App\Mail\JourneyNotification;
use App\Models\Carevent;
use App\Models\Carmake;
use App\Models\Carmodel;
use App\Models\Category;
use App\Models\Favourites;
use App\Models\Garage;
use App\Models\Listing;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SparePart;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;
use Tests\TestCase;

class BlockUserTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private Vehicle $car;
    private SparePart $part;
    private Garage $garage;
    private Carevent $event;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(RoleSeeder::class);
        $permission = Permission::forceCreate(['title' => 'user-access']);
        Role::find(1)->permissions()->attach($permission->id);
        Role::find(2)->permissions()->attach($permission->id);
        $this->admin = $this->user(1);
        $this->seller = $this->user(3, ['password' => 'secret-pass-1']);

        Category::forceCreate(['id' => 2, 'category_name' => 'Cars']);
        $make = Carmake::forceCreate(['make' => 'Toyota']);
        $listing = Listing::create([
            'ads_status' => 'Approved', 'category_id' => 2, 'user_id' => $this->seller->id, 'ads_duration' => now()->addDays(20)->format('Y-m-d'),
        ]);
        $this->car = new Vehicle(['title' => 'ZedCar', 'price' => '100000', 'views' => 0]);
        $this->car->listing_id = $listing->id;
        $this->car->model_id = Carmodel::forceCreate(['model' => 'Impreza', 'make_id' => $make->id])->id;
        $this->car->save();
        $this->part = SparePart::create([
            'category' => 'Brakes', 'make' => 'Toyota', 'item_name' => 'ZedPart', 'item_description' => 'x',
            'condition' => 'Used', 'location' => 'Nairobi', 'price' => 1, 'user_id' => $this->seller->id,
        ]);
        $this->garage = Garage::create([
            'garage_title' => 'ZedGarage', 'garage_location' => 'Nairobi', 'garage_description' => 'x', 'front_img' => 'x.jpg', 'user_id' => $this->seller->id,
        ]);
        $this->event = Carevent::create([
            'event_title' => 'ZedEvent', 'event_description' => 'x', 'event_location' => 'Nairobi', 'event_date' => '2027-01-01',
            'event_time' => '10:00', 'organizer' => 'x', 'event_image' => 'x.jpg', 'ticket_price' => 1, 'event_duration' => '1', 'user_id' => $this->seller->id,
        ]);
    }

    private function user(int $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->roles()->sync([$role]);

        return $user;
    }

    private function block(bool $blocked = true): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.user.block', $this->seller->id), ['blocked' => (int) $blocked])
            ->assertRedirect(route('admin.user.index'))->assertSessionHas('success');
        $this->seller->refresh();
        Auth::logout();
    }

    private function carPath(): string
    {
        return "/vehicle/{$this->car->listing_id}/{$this->car->id}";
    }

    /** @return array<string, string> address => text that shows the seller's item */
    private function lists(): array
    {
        return [
            route('index') => 'Zed',
            route('index', ['x' => 1]) => $this->carPath(),
            route('marketplace.index') => $this->carPath(),
            route('category') => 'ZedCar',
            route('spareparts') => 'ZedPart',
            route('spare_parts_search', ['item_name' => 'Zed']) => 'ZedPart',
            route('garages.index') => 'ZedGarage',
            route('carevent') => 'ZedEvent',
            route('event') => 'ZedEvent',
            route('compare.index', ['ids' => $this->car->id]) => $this->carPath(),
            route('search.suggestions', ['q' => 'ZedCar']) => 'ZedCar',
        ];
    }

    /** @return string[] */
    private function pages(): array
    {
        return [
            route('vehicle', [$this->car->listing_id, $this->car->id]),
            route('sparepart', $this->part->id),
            route('garage.show', $this->garage->id),
            route('events.show', $this->event->id),
            route('seller.show', $this->seller->id),
        ];
    }

    public function test_everything_a_blocked_seller_posted_is_hidden_and_comes_back(): void
    {
        $before = Listing::find($this->car->listing_id)->getAttributes();

        foreach ([false, true, false] as $step => $blocked) {
            if ($step > 0) {
                $this->block($blocked);
            }
            foreach ($this->lists() as $url => $text) {
                $response = $this->get($url)->assertOk();
                $blocked ? $response->assertDontSee($text) : $response->assertSee($text);
            }
            foreach ($this->pages() as $url) {
                $this->get($url)->assertStatus($blocked ? 404 : 200);
            }
            $browser = Livewire::test(LandingVehicleBrowser::class);
            $blocked ? $browser->assertDontSee($this->carPath()) : $browser->assertSee($this->carPath());
        }

        $this->assertSame($before, Listing::find($this->car->listing_id)->getAttributes());
    }

    public function test_other_sellers_and_admin_access_are_not_affected(): void
    {
        $other = SparePart::create(['item_name' => 'OtherPart', 'user_id' => $this->user(3)->id] + $this->part->only([
            'category', 'make', 'item_description', 'condition', 'location', 'price',
        ]));
        $this->block();

        $this->get(route('spareparts'))->assertSee('OtherPart')->assertDontSee('ZedPart');
        $this->get(route('sparepart', $other->id))->assertOk();

        $this->actingAs($this->admin);
        foreach ($this->pages() as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_blocked_user_cannot_log_in_with_email(): void
    {
        $this->block();
        $login = ['email' => $this->seller->email, 'password' => 'secret-pass-1'];

        $this->post('/login', ['password' => 'wrong'] + $login)->assertSessionHasErrors(['email' => trans('auth.failed')]);
        $this->post('/login', $login)->assertSessionHasErrors(['email' => User::BLOCKED_MESSAGE]);
        $this->assertGuest();

        $this->block(false);
        $this->post('/login', $login);
        $this->assertAuthenticatedAs($this->seller);
    }

    public function test_blocked_user_cannot_log_in_with_google(): void
    {
        $this->block();
        Socialite::shouldReceive('driver->user')->andReturn((new GoogleUser())->map([
            'id' => '1', 'name' => 'x', 'email' => $this->seller->email,
        ]));

        $this->get('/login/google/callback')->assertRedirect(route('login'))->assertSessionHas('google_error', User::BLOCKED_MESSAGE);
        $this->assertGuest();
    }

    public function test_a_signed_in_user_is_logged_out_when_blocked(): void
    {
        $this->seller->forceFill(['blocked_at' => now()])->save();

        $this->actingAs($this->seller)->get(route('user.my_list'))->assertRedirect(route('login'))->assertSessionHas('error', User::BLOCKED_MESSAGE);
        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertSee('has been blocked');

        $this->actingAs($this->seller)->postJson(route('user.sparepartsstore'))->assertForbidden();
        $this->assertGuest();
    }

    public function test_blocked_seller_gets_no_emails_and_cannot_use_email_links(): void
    {
        $url = URL::signedRoute('email.availability', ['listing' => $this->car->listing_id], null, false);
        Listing::whereKey($this->car->listing_id)->update(['created_at' => now()->subDays(60), 'ads_status' => 'Expired']);
        $this->block();

        $this->post($url, ['answer' => 'available']);
        $this->assertSame('Expired', Listing::find($this->car->listing_id)->ads_status);

        Listing::whereKey($this->car->listing_id)->update(['ads_status' => 'Approved']);
        $this->artisan('listings:ask-available')->assertSuccessful();
        \App\Support\JourneyMailer::sendWelcome($this->seller);
        Mail::assertNotSent(JourneyNotification::class);

        $this->block(false);
        $this->artisan('listings:ask-available')->assertSuccessful();
        Mail::assertSent(JourneyNotification::class, 1);
    }

    public function test_buyers_do_not_see_a_blocked_sellers_car_in_favourites(): void
    {
        $buyer = $this->user(3);
        Favourites::create(['user_id' => $buyer->id, 'vehicle_id' => $this->car->id]);
        $this->actingAs($buyer)->get(route('user.favourite_list'))->assertSee($this->carPath());

        $this->block();
        $this->actingAs($buyer)->get(route('user.favourite_list'))->assertOk()->assertDontSee($this->carPath())->assertSee('No favorites yet');
    }

    public function test_admin_page_and_rules(): void
    {
        $this->actingAs($this->admin)->get(route('admin.user.index'))->assertOk()
            ->assertSee(route('admin.user.block', $this->seller->id))
            ->assertDontSee(route('admin.user.block', $this->admin->id));

        $this->put(route('admin.user.block', $this->admin->id), ['blocked' => 1])->assertSessionHas('error');
        $this->assertFalse($this->admin->refresh()->isBlocked());

        $this->block();
        $this->actingAs($this->admin)->get(route('admin.user.index'))->assertSee('Unblock')->assertSee('>Blocked</span>', false);

        $this->actingAs($this->user(2))->put(route('admin.user.block', $this->admin->id), ['blocked' => 1])->assertSessionHas('error');
        $this->assertFalse($this->admin->refresh()->isBlocked());

        $this->actingAs($this->user(3))->put(route('admin.user.block', $this->user(3)->id), ['blocked' => 1]);
        $this->assertSame(1, User::whereNotNull('blocked_at')->count());
    }

    public function test_blocking_needs_the_user_permission(): void
    {
        DB::table('permission_role')->delete();
        $this->actingAs($this->user(2))->put(route('admin.user.block', $this->seller->id), ['blocked' => 1])->assertForbidden();
        $this->assertFalse($this->seller->refresh()->isBlocked());
    }
}
