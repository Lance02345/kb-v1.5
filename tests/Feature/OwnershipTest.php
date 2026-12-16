<?php

namespace Tests\Feature;

use App\Models\Carevent;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\MpesaSTK;
use App\Models\Package;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Tuma\TumaPaymentSync;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnershipTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $other;
    private Listing $listing;
    private Vehicle $vehicle;
    private Package $free;
    private Package $gold;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->owner = $this->userWithRole(3);
        $this->other = $this->userWithRole(3);
        $this->free = Package::create(['package_name' => 'Free Plan', 'package_amount' => 0, 'package_duration' => 30]);
        $this->gold = Package::create(['package_name' => 'Gold', 'package_amount' => 5000, 'package_duration' => 60]);
        $this->listing = Listing::create([
            'ads_status' => 'Approved',
            'ads_duration' => now()->addDays(10)->format('Y-m-d'),
            'user_id' => $this->owner->id,
            'package_id' => $this->free->id,
        ]);
        $this->vehicle = $this->vehicleFor($this->listing);
    }

    private function userWithRole(int $roleId): User
    {
        $user = User::factory()->create();
        $user->roles()->sync([$roleId]);

        return $user;
    }

    private function vehicleFor(Listing $listing): Vehicle
    {
        $vehicle = new Vehicle(['price' => '100000', 'description' => 'Nice car', 'views' => 0]);
        $vehicle->listing_id = $listing->id;
        $vehicle->save();

        return $vehicle;
    }

    private function invoiceFor(User $user, array $attributes = []): Invoice
    {
        return Invoice::create($attributes + [
            'user_id' => $user->id,
            'listing_id' => $this->listing->id,
            'package_id' => $this->gold->id,
            'total' => 5000,
            'status' => 'UNPAID',
        ]);
    }

    public function test_user_exports_are_admin_only(): void
    {
        foreach (['/user/export', '/user/exportpackage'] as $url) {
            auth()->logout();
            $this->get($url)->assertRedirect('/login');
            $this->actingAs($this->other)->get($url)->assertForbidden();
            $this->actingAs($this->userWithRole(1))->get($url)->assertOk();
        }
    }

    public function test_sellers_cannot_touch_each_others_listings(): void
    {
        $ids = "{$this->listing->id}/{$this->vehicle->id}";
        $this->actingAs($this->other);

        $this->get("/user/show_vehiclesale/$ids")->assertForbidden();
        $this->get("/user/edit_vehiclesale/$ids")->assertForbidden();
        $this->put("/user/update_vehiclesale/$ids", ['price' => '1'])->assertForbidden();
        $this->delete("/user/delete_vehiclesale/$ids")->assertForbidden();
        $this->get("/user/invoice/$ids")->assertForbidden();
        $this->get("/user/packages/{$this->listing->id}")->assertForbidden();

        $this->assertSame('100000', (string) $this->vehicle->fresh()->price);
    }

    public function test_own_listing_id_cannot_be_paired_with_someone_elses_vehicle(): void
    {
        $mine = Listing::create(['ads_status' => 'Approved', 'user_id' => $this->other->id]);

        $this->actingAs($this->other)
            ->delete("/user/delete_vehiclesale/{$mine->id}/{$this->vehicle->id}")
            ->assertNotFound();

        $this->assertNotNull($this->vehicle->fresh());
    }

    public function test_owner_can_still_manage_their_listing(): void
    {
        $ids = "{$this->listing->id}/{$this->vehicle->id}";
        $this->actingAs($this->owner);

        $this->get("/user/show_vehiclesale/$ids")->assertOk();
        $this->get("/user/edit_vehiclesale/$ids")->assertOk();
        $this->put("/user/update_vehiclesale/$ids", ['price' => '90,000'])->assertRedirect();
        $this->assertSame('90000', (string) $this->vehicle->fresh()->price);
        $this->delete("/user/delete_vehiclesale/$ids")->assertRedirect();
        $this->assertNull($this->vehicle->fresh());
    }

    public function test_users_can_only_update_their_own_profile(): void
    {
        $data = ['name' => 'Changed', 'phone_number' => '0700000000'];

        $this->actingAs($this->other)->put("/user/update_user/{$this->owner->id}", $data)->assertForbidden();
        $this->assertNotSame('Changed', $this->owner->fresh()->name);

        $this->actingAs($this->owner)->put("/user/update_user/{$this->owner->id}", $data)->assertRedirect();
        $this->assertSame('Changed', $this->owner->fresh()->name);
    }

    public function test_invoices_are_private_to_their_owner(): void
    {
        $invoice = $this->invoiceFor($this->owner);

        $this->actingAs($this->other);
        $this->get("/user/invoice/{$invoice->id}")->assertForbidden();
        $this->get("/user/generatePDF/{$invoice->id}")->assertForbidden();

        $this->actingAs($this->owner);
        $this->get('/user/invoice')->assertOk()->assertSee((string) $invoice->id);
        $this->get("/user/invoice/{$invoice->id}")->assertOk();
        $this->get("/user/generatePDF/{$invoice->id}")->assertOk();
    }

    public function test_car_events_can_only_be_changed_by_their_owner(): void
    {
        $event = Carevent::create(['event_title' => 'Meet', 'user_id' => $this->owner->id]);

        $this->actingAs($this->other);
        $this->get("/user/edit_carevent/{$event->id}")->assertForbidden();
        $this->put("/user/update_carevent/{$event->id}", [])->assertForbidden();
        $this->delete("/user/delete_carevent/{$event->id}")->assertForbidden();

        $this->actingAs($this->owner)->delete("/user/delete_carevent/{$event->id}")->assertRedirect();
        $this->assertNull($event->fresh());
    }

    public function test_invoice_price_comes_from_the_package_not_the_browser(): void
    {
        $this->actingAs($this->owner)->post('/user/post_invoice', [
            'listing_id' => $this->listing->id,
            'package_id' => $this->gold->id,
            'user_id' => $this->other->id,
            'total' => 1,
        ])->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        $this->assertSame(5000, (int) $invoice->total);
        $this->assertSame('UNPAID', $invoice->status);
        $this->assertSame($this->owner->id, (int) $invoice->user_id);
    }

    public function test_cannot_invoice_or_choose_package_for_someone_elses_listing(): void
    {
        $data = ['listing_id' => $this->listing->id, 'package_id' => $this->gold->id];
        $this->actingAs($this->other);

        $this->post('/user/post_invoice', $data)->assertForbidden();
        $this->post("/user/packageupdate/{$this->listing->id}", $data)->assertForbidden();
        $this->get('/user/checkout?' . http_build_query($data))->assertForbidden();
    }

    public function test_paid_package_applies_only_after_payment(): void
    {
        $this->actingAs($this->owner);
        $data = ['listing_id' => $this->listing->id, 'package_id' => $this->gold->id];

        $this->followingRedirects()
            ->post("/user/packageupdate/{$this->listing->id}", ['package_id' => $this->gold->id, 'package_duration' => 9999])
            ->assertOk()
            ->assertSee('Gold');
        $this->post('/user/post_invoice', $data);

        $this->assertSame($this->free->id, (int) $this->listing->fresh()->package_id);
        $this->assertSame(now()->addDays(10)->format('Y-m-d'), $this->listing->fresh()->ads_duration);

        $invoice = Invoice::latest('id')->first();
        $stk = MpesaSTK::create(['invoice_id' => $invoice->id, 'order_id' => 'ORD-1', 'amount' => 5000, 'status' => 'pending']);

        app(TumaPaymentSync::class)->sync($stk, ['status' => 'failed', 'result_code' => 1032]);
        $this->assertSame($this->free->id, (int) $this->listing->fresh()->package_id);

        app(TumaPaymentSync::class)->sync($stk->fresh(), ['status' => 'completed']);
        $this->assertSame('PAID', $invoice->fresh()->status);
        $this->assertSame($this->gold->id, (int) $this->listing->fresh()->package_id);
        $this->assertSame(now()->addDays(60)->format('Y-m-d'), $this->listing->fresh()->ads_duration);
    }

    public function test_admin_marking_invoice_paid_applies_the_package(): void
    {
        $invoice = $this->invoiceFor($this->owner);

        $this->actingAs($this->userWithRole(1))
            ->put("/admin/invoice_update/{$invoice->id}", ['invoice_status' => 'PAID'])
            ->assertRedirect();

        $this->assertSame($this->gold->id, (int) $this->listing->fresh()->package_id);
    }

    public function test_free_package_applies_immediately(): void
    {
        $this->actingAs($this->owner)->post('/user/post_invoice', [
            'listing_id' => $this->listing->id,
            'package_id' => $this->free->id,
        ])->assertRedirect();

        $this->assertSame('PAID', Invoice::latest('id')->first()->status);
        $this->assertSame(now()->addDays(30)->format('Y-m-d'), $this->listing->fresh()->ads_duration);
    }

    public function test_vehicle_description_keeps_formatting_but_drops_scripts(): void
    {
        $this->vehicle->description = '<p><strong>Clean</strong></p><img src=x onerror=alert(1)><script>evil()</script>'
            . '<a href="javascript:evil()">x</a>';
        $this->vehicle->save();

        $this->get("/vehicle/{$this->listing->id}/{$this->vehicle->id}")
            ->assertOk()
            ->assertSee('<strong>Clean</strong>', false)
            ->assertDontSee('onerror', false)
            ->assertDontSee('evil()', false);
    }
}
