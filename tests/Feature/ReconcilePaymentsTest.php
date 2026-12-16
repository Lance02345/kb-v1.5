<?php

namespace Tests\Feature;

use App\Mail\JourneyNotification;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\MpesaSTK;
use App\Models\Package;
use App\Models\User;
use App\Services\Tuma\TumaPaymentSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReconcilePaymentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(now()->startOfHour()->addMinutes(2));
        config(['tuma.api_key' => 'k', 'tuma.bearer_token' => 't', 'tuma.base_url' => 'https://tuma.test']);
    }

    private function payment(int $minutesAgo = 10, array $attributes = []): MpesaSTK
    {
        $user = User::factory()->create();
        $package = Package::create(['package_name' => 'Gold', 'package_amount' => 5000, 'package_duration' => 60]);
        $listing = Listing::create(['ads_status' => 'Approved', 'user_id' => $user->id]);
        $invoice = Invoice::create([
            'user_id' => $user->id, 'listing_id' => $listing->id, 'package_id' => $package->id,
            'total' => 5000, 'status' => 'UNPAID',
        ]);
        $payment = MpesaSTK::create($attributes + [
            'invoice_id' => $invoice->id, 'order_id' => 'ORD-' . $invoice->id, 'amount' => 5000, 'status' => 'pending',
        ]);
        MpesaSTK::whereKey($payment->id)->update(['created_at' => now()->subMinutes($minutesAgo)]);

        return $payment;
    }

    public function test_missed_payment_is_confirmed_and_package_applied_once(): void
    {
        $payment = $this->payment();
        Http::fake(['*' => Http::response(['status' => 'success', 'data' => ['status' => 'completed']])]);

        $this->artisan('payments:reconcile')->expectsOutputToContain('Confirmed: 1.');
        $this->artisan('payments:reconcile')->expectsOutputToContain('Checked: 0.');

        $invoice = $payment->invoice()->first();
        $this->assertSame('PAID', $invoice->status);
        $this->assertSame((int) $invoice->package_id, (int) $invoice->listing->package_id);
        Mail::assertSent(JourneyNotification::class, 1);
    }

    /** @dataProvider unpaidReplies */
    public function test_unpaid_replies_never_mark_an_invoice_paid(array $reply): void
    {
        $payment = $this->payment();
        Http::fake(['*' => Http::response($reply)]);

        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame('UNPAID', $payment->invoice()->first()->status);
    }

    public static function unpaidReplies(): array
    {
        return [
            'pending inside a success wrapper' => [['status' => 'success', 'data' => ['status' => 'pending']]],
            'pending with accepted code' => [['status' => 'pending', 'result_code' => 0]],
            'text result code' => [['data' => ['result_code' => 'PENDING']]],
            'failed' => [['data' => ['status' => 'failed', 'result_code' => 1032]]],
            'empty' => [[]],
        ];
    }

    public function test_mpesa_callback_format_still_confirms(): void
    {
        $payment = $this->payment();

        app(TumaPaymentSync::class)->sync($payment, ['Body' => ['stkCallback' => [
            'ResultCode' => 0, 'ResultDesc' => 'The service request is processed successfully.',
        ]]]);

        $this->assertSame('PAID', $payment->invoice()->first()->status);
    }

    public function test_a_stale_copy_cannot_apply_the_same_payment_twice(): void
    {
        $payment = $this->payment();
        $stale = MpesaSTK::with('invoice')->find($payment->id);

        app(TumaPaymentSync::class)->sync($payment, ['status' => 'completed']);
        app(TumaPaymentSync::class)->sync($stale, ['status' => 'completed']);

        Mail::assertSent(JourneyNotification::class, 1);
    }

    public function test_one_error_does_not_stop_the_rest(): void
    {
        $bad = $this->payment();
        $good = $this->payment();
        Http::fake([
            "*{$bad->order_id}*" => Http::response('down', 500),
            '*' => Http::response(['status' => 'completed']),
        ]);

        $this->artisan('payments:reconcile')->expectsOutputToContain('Could not check: 1.');

        $this->assertSame('UNPAID', $bad->invoice()->first()->status);
        $this->assertSame('PAID', $good->invoice()->first()->status);
    }

    public function test_skips_too_new_too_old_and_failed_payments(): void
    {
        $this->payment(1);
        $this->payment(60 * 72);
        $this->payment(10, ['status' => 'failed']);
        Http::fake();

        $this->artisan('payments:reconcile')->expectsOutputToContain('Checked: 0.');
        Http::assertNothingSent();
    }
}
