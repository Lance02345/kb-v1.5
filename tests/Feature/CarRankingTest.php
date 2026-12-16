<?php

namespace Tests\Feature;

use App\Livewire\LandingVehicleBrowser;
use App\Models\Carmake;
use App\Models\Carmodel;
use App\Models\Category;
use App\Models\City;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\Package;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\ListingBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class CarRankingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Package $gold;
    private Package $silver;
    private Package $free;
    private int $make;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Category::forceCreate(['id' => 2, 'category_name' => 'Cars']);
        $this->make = Carmake::forceCreate(['make' => 'Toyota'])->id;
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        // Free has the highest number, which used to put free cars on top.
        $this->gold = Package::create(['package_name' => 'Gold', 'package_amount' => 5000, 'package_duration' => 30]);
        $this->silver = Package::create(['package_name' => 'Silver', 'package_amount' => 1000, 'package_duration' => 20]);
        $this->free = Package::create(['package_name' => 'Free Plan', 'package_amount' => 0, 'package_duration' => 30]);
    }

    private function car(string $model, array $listing = []): Listing
    {
        $listing = Listing::create($listing + [
            'ads_status' => 'Approved', 'category_id' => 2, 'user_id' => $this->user->id, 'package_id' => $this->free->id,
            'ads_featured' => '0', 'ads_duration' => now()->addDays(5)->format('Y-m-d'),
        ]);
        $vehicle = new Vehicle(['price' => '100000', 'views' => 0, 'title' => $model]);
        $vehicle->listing_id = $listing->id;
        $vehicle->model_id = Carmodel::forceCreate(['model' => $model, 'make_id' => $this->make])->id;
        $vehicle->save();

        return $listing;
    }

    private function buy(Listing $listing, Package $package): Listing
    {
        ListingBilling::activateInvoicePackage(Invoice::create([
            'listing_id' => $listing->id, 'package_id' => $package->id, 'user_id' => $this->user->id, 'status' => 'PAID',
        ]));

        return $listing->refresh();
    }

    private function daysPromoted(Listing $listing): int
    {
        return $listing->promotedUntil() ? (int) today()->diffInDays($listing->promotedUntil()) : 0;
    }

    private function order(): array
    {
        return Vehicle::promotedFirst()->latest('id')->pluck('title')->all();
    }

    public function test_paid_cars_show_first_by_price_then_featured_then_newest(): void
    {
        $this->buy($this->car('GoldCar'), $this->gold);
        $this->buy($this->car('SilverCar'), $this->silver);
        $this->car('PickedCar', ['ads_featured' => 'Featured']);
        $this->car('FreeCar');

        $expected = ['GoldCar', 'SilverCar', 'PickedCar', 'FreeCar'];
        $this->assertSame($expected, $this->order());
        Livewire::test(LandingVehicleBrowser::class)->assertSeeInOrder(['Toyota GoldCar', 'Toyota SilverCar', 'Toyota PickedCar', 'Toyota FreeCar']);
        $this->get('/')->assertOk()->assertSee('Promoted')->assertSeeInOrder(['Trending Ads', 'GoldCar', 'SilverCar', 'PickedCar', 'Cars near', 'GoldCar', 'SilverCar', 'PickedCar', 'FreeCar']);
    }

    public function test_paid_cars_stay_first_when_the_buyer_prefers_a_city(): void
    {
        $city = City::forceCreate(['city' => 'Nairobi'])->id;
        $this->buy($this->car('GoldCar'), $this->gold);
        $this->car('LocalCar', ['city_id' => $city]);
        $this->car('FarCar');
        session(['preferred_city_id' => $city]);

        Livewire::test(LandingVehicleBrowser::class)->assertSeeInOrder(['Toyota GoldCar', 'Toyota LocalCar', 'Toyota FarCar']);
    }

    public function test_free_renewal_keeps_the_car_listed_but_not_promoted(): void
    {
        $listing = $this->buy($this->car('GoldCar'), $this->gold);
        $this->car('FreeCar');
        $this->post("/user/listing/{$listing->id}/quick-action", ['action' => 'renew_30d']);

        $this->travel(31)->days();

        $listing->refresh();
        $this->assertTrue($listing->endDate()->isFuture());
        $this->assertNull($listing->promotedUntil());
        $this->assertSame(['FreeCar', 'GoldCar'], $this->order());
    }

    public function test_buying_again_never_wastes_or_inflates_paid_days(): void
    {
        $same = $this->buy($this->buy($this->car('A'), $this->gold), $this->gold);
        $this->assertSame(60, $this->daysPromoted($same));

        $upgrade = $this->buy($this->buy($this->car('B'), $this->silver), $this->gold);
        $this->assertSame([34, 5000], [$this->daysPromoted($upgrade), $upgrade->promotion_amount]);

        $cheaper = $this->buy($this->buy($this->car('C'), $this->gold), $this->silver);
        $this->assertSame([34, 5000], [$this->daysPromoted($cheaper), $cheaper->promotion_amount]);

        $this->travel(40)->days();
        $again = $this->buy($cheaper->refresh(), $this->silver);
        $this->assertSame([20, 1000], [$this->daysPromoted($again), $again->promotion_amount]);
    }

    public function test_packages_never_shorten_a_listing_and_free_keeps_the_promotion(): void
    {
        $long = now()->addDays(90)->format('Y-m-d');
        $listing = $this->buy($this->car('A', ['ads_duration' => $long]), $this->gold);
        $this->assertSame($long, $listing->ads_duration);

        $listing = $this->buy($listing, $this->free);
        $this->assertSame(30, $this->daysPromoted($listing));
        $this->assertSame($this->gold->id, (int) $listing->package_id);
    }

    public function test_boost_and_public_package_pages_show_the_real_paid_packages(): void
    {
        $listing = $this->car('GoldCar');

        $this->get(route('user.packages', $listing->id))->assertOk()->assertSee('Toyota GoldCar')->assertSee('Gold')->assertDontSee('Free Plan');
        $this->get('/package')->assertOk()->assertSee('Silver')->assertSee('for 20 days')->assertDontSee('$30');
        $this->buy($listing, $this->gold);
        $this->get('/user/my_list')->assertSee('Promoted until')->assertSee('Extend boost');
    }

    public function test_migration_keeps_running_paid_promotions_only(): void
    {
        $end = now()->addDays(12)->format('Y-m-d');
        $paid = $this->car('A', ['package_id' => $this->gold->id, 'ads_duration' => $end]);
        Invoice::create(['listing_id' => $paid->id, 'package_id' => $this->gold->id, 'user_id' => $this->user->id, 'status' => 'PAID']);
        $neverPaid = $this->car('B', ['package_id' => $this->gold->id, 'ads_duration' => $end]);
        $migration = require database_path('migrations/2026_12_16_100000_add_promotion_to_listings.php');

        try {
            $migration->down();
            $migration->up();
            $this->assertSame($end, $paid->refresh()->promotedUntil()?->format('Y-m-d'));
            $this->assertSame(5000, (int) $paid->promotion_amount);
            $this->assertNull($neverPaid->refresh()->promotedUntil());
        } finally {
            // Schema changes end the test's transaction, so clean up by hand.
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            foreach (['vehicles', 'listings', 'invoices', 'packages', 'carmodels', 'carmakes', 'categories', 'users'] as $table) {
                DB::table($table)->delete();
            }
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }
}
