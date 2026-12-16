<?php

namespace Tests\Feature;

use App\Mail\JourneyNotification;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\Package;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\ListingBilling;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ListingExpiryTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(RoleSeeder::class);
        $this->seller = User::factory()->create(['phone_number' => '+254700000000']);
        $this->seller->roles()->sync([3]);
    }

    private function listing(?string $endDate, string $status = 'Approved', bool $withVehicle = true): Listing
    {
        $listing = Listing::create(['ads_status' => $status, 'ads_duration' => $endDate, 'user_id' => $this->seller->id]);

        if ($withVehicle) {
            $vehicle = new Vehicle(['price' => '100000', 'year_of_build' => 2015, 'views' => 0]);
            $vehicle->listing_id = $listing->id;
            $vehicle->save();
        }

        return $listing;
    }

    private function day(int $offset): string
    {
        return now()->addDays($offset)->format('Y-m-d');
    }

    public function test_car_expires_the_day_after_its_end_date_and_seller_is_emailed(): void
    {
        $ended = $this->listing($this->day(-1));
        $lastDay = $this->listing($this->day(0));
        $future = $this->listing($this->day(5));

        $this->artisan('listings:expire')->assertSuccessful();

        $this->assertSame('Expired', $ended->fresh()->ads_status);
        $this->assertSame('Approved', $lastDay->fresh()->ads_status);
        $this->assertSame('Approved', $future->fresh()->ads_status);
        Mail::assertSent(JourneyNotification::class, 1);

        $this->artisan('listings:expire');
        Mail::assertSent(JourneyNotification::class, 1);
    }

    public function test_old_and_undated_cars_get_notice_instead_of_vanishing(): void
    {
        foreach ([$this->day(-400), null, '30'] as $endDate) {
            $listing = $this->listing($endDate);
            $this->artisan('listings:expire');
            $this->assertSame('Approved', $listing->fresh()->ads_status);
            $this->assertSame($this->day(14), $listing->fresh()->ads_duration);
        }
        Mail::assertNothingSent();

        // They are warned before the new date, then expire for real.
        $this->travel(11)->days();
        $this->artisan('journey:send-reminders');
        Mail::assertSent(JourneyNotification::class, 3);

        $this->travel(4)->days();
        $this->artisan('listings:expire');
        $this->assertSame(3, Listing::where('ads_status', 'Expired')->count());
    }

    public function test_other_statuses_and_non_car_listings_are_left_alone(): void
    {
        $sold = $this->listing($this->day(-1), 'Sold');
        $pending = $this->listing($this->day(-1), 'Pending');
        $garage = $this->listing($this->day(-1), 'Approved', false);

        $this->artisan('listings:expire');

        $this->assertSame('Sold', $sold->fresh()->ads_status);
        $this->assertSame('Pending', $pending->fresh()->ads_status);
        $this->assertSame('Approved', $garage->fresh()->ads_status);
    }

    public function test_dry_run_changes_nothing(): void
    {
        $ended = $this->listing($this->day(-1));
        $old = $this->listing($this->day(-400));

        $this->artisan('listings:expire --dry-run')->expectsOutputToContain('Expired: 1.');

        $this->assertSame('Approved', $ended->fresh()->ads_status);
        $this->assertSame($this->day(-400), $old->fresh()->ads_duration);
        Mail::assertNothingSent();
    }

    public function test_renewing_puts_an_expired_car_back(): void
    {
        $this->actingAs($this->seller);

        foreach (['renew_30d', 'mark_active'] as $action) {
            $listing = $this->listing($this->day(-1), 'Expired');
            $this->post("/user/listing/{$listing->id}/quick-action", ['action' => $action])->assertRedirect();
            $this->assertSame('Approved', $listing->fresh()->ads_status);
            $this->assertSame($this->day(30), $listing->fresh()->ads_duration);
        }

        // Renewing early adds to the time left, and doesn't publish a pending car.
        $pending = $this->listing($this->day(5), 'Pending');
        $this->post("/user/listing/{$pending->id}/quick-action", ['action' => 'renew_30d']);
        $this->assertSame('Pending', $pending->fresh()->ads_status);
        $this->assertSame($this->day(35), $pending->fresh()->ads_duration);
    }

    public function test_paid_package_puts_an_expired_car_back(): void
    {
        $listing = $this->listing($this->day(-1), 'Expired');
        $package = Package::create(['package_name' => 'Gold', 'package_amount' => 5000, 'package_duration' => 60]);

        ListingBilling::activateInvoicePackage(Invoice::create([
            'listing_id' => $listing->id, 'package_id' => $package->id, 'user_id' => $this->seller->id, 'status' => 'PAID',
        ]));

        $this->assertSame('Approved', $listing->fresh()->ads_status);
        $this->assertSame($this->day(60), $listing->fresh()->ads_duration);
    }

    public function test_expired_car_page_hides_contact_and_is_not_suggested(): void
    {
        $category = Category::find(2) ?? Category::forceCreate(['id' => 2]);
        $live = $this->listing($this->day(5));
        $expired = $this->listing($this->day(-1), 'Expired');
        Listing::query()->update(['category_id' => $category->id]);
        $liveUrl = "/vehicle/{$live->id}/{$live->vehicles()->value('id')}";
        $expiredUrl = "/vehicle/{$expired->id}/{$expired->vehicles()->value('id')}";

        $this->actingAs($this->seller);
        $this->get($expiredUrl)->assertOk()->assertSee('This listing has expired')->assertDontSee('Call Seller');
        $this->get($liveUrl)->assertOk()->assertSee('Call Seller')
            ->assertDontSee('This listing has expired')->assertDontSee($expiredUrl);
        $this->get('/user/expired_list')->assertOk()->assertSee('Ended')->assertDontSee('Mark Active');
    }

    public function test_admin_duration_is_saved_as_an_end_date(): void
    {
        $admin = User::factory()->create();
        $admin->roles()->sync([1]);
        $listing = $this->listing($this->day(5));

        $this->actingAs($admin)
            ->put("/admin/update_listing/{$listing->id}", ['ads_status' => 'Approved', 'ads_duration' => '30'])
            ->assertRedirect();

        $this->assertSame($this->day(30), $listing->fresh()->ads_duration);
    }
}
