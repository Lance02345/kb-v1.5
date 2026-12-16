<?php

namespace Tests\Feature;

use App\Mail\JourneyNotification;
use App\Models\Favourites;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\MpesaSTK;
use App\Models\SavedSearch;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\JourneyMailer;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AutomationsTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(RoleSeeder::class);
        $this->seller = User::factory()->create(['phone_number' => '+254700000000']);
    }

    private function car(array $listing = [], array $vehicle = []): Vehicle
    {
        $listing = Listing::forceCreate($listing + [
            'ads_status' => 'Approved', 'ads_duration' => now()->addDays(10)->format('Y-m-d'), 'user_id' => $this->seller->id,
        ]);

        return Vehicle::forceCreate($vehicle + ['listing_id' => $listing->id, 'price' => '1000000', 'year_of_build' => 2015, 'views' => 0]);
    }

    /** @return JourneyNotification[] */
    private function mails(): array
    {
        return Mail::sent(JourneyNotification::class)->all();
    }

    private function path(string $url): string
    {
        return parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);
    }

    public function test_price_drop_is_emailed_once(): void
    {
        $buyer = User::factory()->create();
        $car = $this->car();
        Favourites::create(['user_id' => $buyer->id, 'vehicle_id' => $car->id]);

        $this->artisan('favourites:price-drops');
        $car->update(['price' => '1200000']);
        $this->artisan('favourites:price-drops');
        Mail::assertNothingSent();

        $car->update(['price' => '900000']);
        $this->artisan('favourites:price-drops');
        $this->artisan('favourites:price-drops');

        $this->assertCount(1, $this->mails());
        $this->assertTrue($this->mails()[0]->hasTo($buyer->email));
        $this->assertContains('Ksh 1,200,000 → Ksh 900,000', $this->mails()[0]->details);
    }

    public function test_weekly_report_counts_new_views(): void
    {
        $car = $this->car([], ['views' => 100]);
        $this->car(['ads_status' => 'Sold']);

        $this->artisan('sellers:weekly-report');
        $car->update(['views' => 130]);
        $this->artisan('sellers:weekly-report');

        $this->assertCount(1, $this->mails()[0]->details);
        $this->assertStringContainsString('100 views so far', current($this->mails()[0]->details));
        $this->assertStringContainsString('30 new views, 130 in total', current($this->mails()[1]->details));
    }

    public function test_availability_email_lets_seller_answer_without_logging_in(): void
    {
        $old = $this->car(['created_at' => now()->subDays(30)]);
        $other = $this->car();

        $this->artisan('listings:ask-available');
        $this->artisan('listings:ask-available');

        $this->assertCount(1, $this->mails());
        $url = $this->path($this->mails()[0]->ctaUrl);
        $listing = fn () => Listing::find($old->listing_id);

        // Opening the link, as email scanners do, changes nothing.
        $this->get($url)->assertOk()->assertSee('still available');
        $this->assertSame('Approved', $listing()->ads_status);

        $this->post($url, ['answer' => 'available'])->assertRedirect();
        $this->assertSame(now()->addDays(30)->format('Y-m-d'), $listing()->ads_duration);

        $this->post($url, ['answer' => 'sold'])->assertRedirect();
        $this->assertSame('Sold', $listing()->ads_status);

        $this->post($url, ['answer' => 'available']);
        $this->assertSame('Sold', $listing()->ads_status);

        $this->post("/email/availability/{$old->listing_id}", ['answer' => 'sold'])->assertForbidden();
        $this->post(str_replace("/{$old->listing_id}?", "/{$other->listing_id}?", $url), ['answer' => 'sold'])->assertForbidden();
    }

    public function test_unsubscribe_stops_updates_but_not_account_emails(): void
    {
        $car = $this->car(['created_at' => now()->subDays(30)]);
        $this->artisan('sellers:weekly-report');
        $mail = $this->mails()[0];
        $this->assertStringContainsString('Stop these updates', $mail->render());

        $url = $this->path($mail->unsubscribeUrl);
        $this->get($url)->assertOk();
        $this->assertNull($this->seller->fresh()->updates_opted_out_at);
        $this->post($url)->assertRedirect();
        $this->assertNotNull($this->seller->fresh()->updates_opted_out_at);

        $this->artisan('sellers:weekly-report');
        $this->artisan('listings:ask-available');
        $this->assertCount(1, $this->mails());

        JourneyMailer::sendListingExpired($car->listing()->first());
        $this->assertCount(2, $this->mails());
        $this->assertNull($this->mails()[1]->unsubscribeUrl);
    }

    public function test_phone_reminder_goes_only_to_recent_sign_ups_without_one(): void
    {
        $missing = User::factory()->create(['created_at' => now()->subDays(2)]);
        User::factory()->create(['created_at' => now()->subDays(2), 'phone_number' => '+254711111111']);
        User::factory()->create(['created_at' => now()->subDays(9)]);

        $this->artisan('users:remind-phone');

        $this->assertCount(1, $this->mails());
        $this->assertTrue($this->mails()[0]->hasTo($missing->email));
    }

    public function test_overdue_invoices_are_reminded_then_cancelled(): void
    {
        $invoice = fn (int $daysAgo) => Invoice::create([
            'user_id' => $this->seller->id, 'status' => 'UNPAID', 'total' => 5000, 'due_date' => now()->subDays($daysAgo)->format('Y-m-d'),
        ]);
        [$remind, $cancel, $paying, $ancient] = [$invoice(2), $invoice(7), $invoice(8), $invoice(90)];
        MpesaSTK::create(['invoice_id' => $paying->id, 'order_id' => 'X', 'status' => 'pending']);

        $this->artisan('invoices:follow-up')->expectsOutputToContain('Overdue reminders: 1. Cancelled: 1.');

        $this->assertSame('UNPAID', $remind->fresh()->status);
        $this->assertSame('CANCELLED', $cancel->fresh()->status);
        $this->assertSame('UNPAID', $paying->fresh()->status);
        $this->assertSame('UNPAID', $ancient->fresh()->status);

        $this->actingAs($this->seller)->get("/user/invoice/{$cancel->id}")->assertOk()->assertDontSee('Pay with M-Pesa');
        $this->postJson("/user/invoice/{$cancel->id}/pay", ['phone' => '0700000000'])->assertStatus(409);
    }

    public function test_admin_summary_goes_to_superadmins(): void
    {
        $admin = User::factory()->create();
        $admin->roles()->sync([1]);
        $this->car(['ads_status' => 'Pending']);

        $this->artisan('admin:daily-summary');

        $this->assertCount(1, $this->mails());
        $this->assertTrue($this->mails()[0]->hasTo($admin->email));
        $this->assertSame('1', $this->mails()[0]->details['Cars waiting for review']);
    }

    public function test_saved_search_alert_is_sent_once(): void
    {
        $search = SavedSearch::forceCreate(['user_id' => $this->seller->id, 'name' => 'Any', 'filters' => [], 'created_at' => now()->subDay()]);
        $this->car();

        $this->artisan('saved-searches:check')->expectsOutputToContain('Notified')->assertSuccessful();
        $this->assertNotNull($search->fresh()->last_notified_at);
        $this->travel(1)->hours();
        $this->artisan('saved-searches:check')->doesntExpectOutputToContain('Notified')->assertSuccessful();
    }
}
