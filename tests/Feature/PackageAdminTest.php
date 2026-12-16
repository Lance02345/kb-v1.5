<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Listing;
use App\Models\Package;
use App\Models\User;
use App\Support\ListingBilling;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PackageAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Package $gold;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->roles()->sync([1]);
        $this->actingAs($this->admin);
        $this->gold = Package::create(['package_name' => 'Gold', 'package_amount' => 5000, 'package_duration' => 30]);
    }

    public function test_a_package_in_use_cannot_be_deleted(): void
    {
        $listing = Listing::create(['ads_status' => 'Approved', 'user_id' => $this->admin->id, 'package_id' => $this->gold->id]);
        $silver = Package::create(['package_name' => 'Silver', 'package_amount' => 1000, 'package_duration' => 30]);
        $invoice = Invoice::create(['user_id' => $this->admin->id, 'package_id' => $silver->id, 'status' => 'UNPAID', 'total' => 1000]);

        foreach ([$this->gold, $silver] as $package) {
            $this->delete(route('admin.package.destroy', $package->id))->assertRedirect()->assertSessionHas('error');
            Package::destroy($package->id);
            $this->assertNotNull($package->fresh());
        }

        $this->assertNotNull($listing->fresh());
        $this->assertNotNull($invoice->fresh());
        $this->get('/admin/package')->assertOk()->assertSee("In use, can't be deleted", false)->assertSee('Turn off');
    }

    public function test_an_unused_package_can_be_deleted(): void
    {
        $this->get('/admin/package')->assertSee('Delete this package?');
        $this->delete(route('admin.package.destroy', $this->gold->id))->assertSessionHas('success');

        $this->assertNull($this->gold->fresh());
    }

    public function test_a_package_that_is_off_cannot_be_bought_but_running_promotions_continue(): void
    {
        $listing = ListingBilling::createFreeForUser($this->admin->id)['listing'];
        ListingBilling::activateInvoicePackage(Invoice::create([
            'listing_id' => $listing->id, 'package_id' => $this->gold->id, 'user_id' => $this->admin->id, 'status' => 'PAID',
        ]));
        $this->get('/package')->assertSee('for 30 days');

        $this->put(route('admin.package.toggle', $this->gold->id))->assertSessionHas('success');

        $this->assertNotNull($listing->refresh()->promotedUntil());
        $this->get('/package')->assertDontSee('for 30 days')->assertSee('No paid packages');
        $this->get(route('user.packages', $listing->id))->assertOk()->assertDontSee('KES 5,000')->assertSee('No packages are available');
        $count = Invoice::count();
        $this->post(route('user.post_invoice'), ['listing_id' => $listing->id, 'package_id' => $this->gold->id])
            ->assertRedirect(route('user.packages', $listing->id))->assertSessionHas('error');
        $this->assertSame($count, Invoice::count());

        $this->put(route('admin.package.toggle', $this->gold->id));
        $this->get('/package')->assertSee('for 30 days');
    }

    public function test_only_admins_can_turn_packages_off(): void
    {
        $seller = User::factory()->create();
        $seller->roles()->sync([3]);

        $this->actingAs($seller)->put(route('admin.package.toggle', $this->gold->id))->assertForbidden();
        $this->assertTrue($this->gold->fresh()->is_active);
    }
}
