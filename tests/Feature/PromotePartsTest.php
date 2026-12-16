<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\MpesaSTK;
use App\Models\Package;
use App\Models\SparePart;
use App\Models\User;
use App\Services\Tuma\TumaPaymentSync;
use App\Support\ListingBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PromotePartsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Package $silver;
    private Package $gold;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->gold = Package::create(['package_name' => 'Gold', 'package_amount' => 5000, 'package_duration' => 30]);
        $this->silver = Package::create(['package_name' => 'Silver', 'package_amount' => 1000, 'package_duration' => 10]);
    }

    private function part(string $name): SparePart
    {
        return SparePart::create([
            'category' => 'Brakes', 'make' => 'Toyota', 'item_name' => $name, 'item_description' => 'x', 'condition' => 'Used',
            'location' => 'Nairobi', 'price' => 5000, 'user_id' => $this->user->id,
            'listing_id' => ListingBilling::createFreeForUser($this->user->id)['listing']->id,
        ]);
    }

    private function buy(SparePart $part, Package $package): Invoice
    {
        $this->post(route('user.post_invoice'), ['listing_id' => $part->listing_id, 'package_id' => $package->id])->assertRedirect();

        return Invoice::latest('id')->first();
    }

    private function pay(Invoice $invoice): void
    {
        $payment = MpesaSTK::create(['invoice_id' => $invoice->id, 'amount' => $invoice->total, 'status' => 'pending']);
        app(TumaPaymentSync::class)->sync($payment, ['event' => ['status' => 'completed', 'amount' => $invoice->total]]);
    }

    public function test_seller_can_promote_a_part_from_start_to_finish(): void
    {
        $part = $this->part('Old pads');
        $this->part('New bonnet');
        $link = route('user.packages', $part->listing_id);

        foreach (['/user/my_list', '/user/myspareparts', "/sparepart/{$part->id}"] as $page) {
            $this->get($page)->assertOk()->assertSee($link);
        }
        $this->get($link)->assertOk()->assertSee('Old pads')->assertSee('Gold')->assertDontSee('Free Plan');
        $this->post(route('user.packageupdate', $part->listing_id), ['package_id' => $this->gold->id])->assertRedirect();
        $this->get(route('user.checkout', ['listing_id' => $part->listing_id, 'package_id' => $this->gold->id]))->assertSee('Featured for 30 days');

        $invoice = $this->buy($part, $this->gold);
        $this->assertNull($part->fresh()->promotedUntil(), 'An unpaid invoice must not promote.');
        $this->get('/spareparts')->assertSeeInOrder(['New bonnet', 'Old pads'])->assertDontSee('>Promoted<', false);

        $this->pay($invoice);
        $this->assertSame(now()->addDays(30)->format('Y-m-d'), $part->fresh()->promotedUntil()->format('Y-m-d'));
        foreach (['/spareparts', '/sparepartssearch?make=Toyota', '/'] as $page) {
            $this->get($page)->assertOk()->assertSee('>Promoted<', false)->assertSeeInOrder(['Old pads', 'New bonnet']);
        }
        $this->get('/user/my_list')->assertSee('Promoted until')->assertDontSee($link . '"', false);
        $this->get($link)->assertRedirect(route('user.myspareparts'));
    }

    public function test_dearer_packages_rank_higher_and_promotion_ends(): void
    {
        $gold = $this->part('Gold part');
        $silver = $this->part('Silver part');
        $this->part('Plain part');
        $this->pay($this->buy($gold, $this->gold));
        $this->pay($this->buy($silver, $this->silver));

        $this->get('/spareparts')->assertSeeInOrder(['Gold part', 'Silver part', 'Plain part']);

        $this->travel(10)->days();
        $this->assertNotNull($silver->fresh()->promotedUntil(), 'The last day still counts.');
        $this->travel(1)->days();
        $this->assertNull($silver->fresh()->promotedUntil());
        $this->get('/spareparts')->assertSeeInOrder(['Gold part', 'Plain part', 'Silver part']);

        $this->travel(30)->days();
        $this->get('/spareparts')->assertSeeInOrder(['Plain part', 'Silver part', 'Gold part'])->assertDontSee('>Promoted<', false);
        $this->get('/user/myspareparts')->assertSee(route('user.packages', $gold->listing_id));
    }

    public function test_a_promotion_cannot_be_extended_free_or_bought_for_someone_else(): void
    {
        $part = $this->part('Pads');
        $this->pay($this->buy($part, $this->silver));
        $this->post(route('user.listing.quick_action', $part->listing_id), ['action' => 'renew_30d'])->assertNotFound();

        $this->actingAs(User::factory()->create());
        $this->get(route('user.packages', $part->listing_id))->assertForbidden();
        $this->get("/sparepart/{$part->id}")->assertDontSee(route('user.packages', $part->listing_id));
    }

    public function test_old_number_style_durations_do_not_count_as_promoted(): void
    {
        $part = $this->part('Pads');
        $this->part('Newer');
        $part->listing->update(['package_id' => $this->gold->id, 'ads_duration' => '30']);

        $this->assertNull($part->fresh()->promotedUntil());
        $this->get('/spareparts')->assertSeeInOrder(['Newer', 'Pads']);
    }

    public function test_deleting_a_part_cancels_its_unpaid_invoice(): void
    {
        $part = $this->part('Pads');
        $invoice = $this->buy($part, $this->gold);

        $this->delete(route('user.sparepartsdestroy', $part->id))->assertRedirect();

        $this->assertSame('CANCELLED', $invoice->fresh()->status);
    }
}
