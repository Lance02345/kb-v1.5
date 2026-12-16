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
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TumaWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-webhook-key';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['tuma.api_key' => self::KEY]);
    }

    private function payment(array $attributes = []): MpesaSTK
    {
        $user = User::factory()->create();
        $package = Package::create(['package_name' => 'Gold', 'package_amount' => 1500, 'package_duration' => 60]);
        $listing = Listing::create(['ads_status' => 'Approved', 'user_id' => $user->id]);
        $invoice = Invoice::create([
            'user_id' => $user->id, 'listing_id' => $listing->id, 'package_id' => $package->id,
            'total' => 1500, 'status' => 'UNPAID',
        ]);

        return MpesaSTK::create($attributes + [
            'invoice_id' => $invoice->id, 'amount' => 1500, 'status' => 'pending', 'merchant_request_id' => 'MRQ-7f3c2a9d41',
        ]);
    }

    /** The example body from the Nexura webhook docs. */
    private function body(array $event = [], string $source = 'nexura.tuma.webhook'): array
    {
        return [
            'source' => $source,
            'tenant' => ['id' => 12, 'subdomain' => 'acme', 'business_name' => 'Acme Shop'],
            'event' => $event + [
                'type' => 'tuma.webhook.completed',
                'status' => 'completed',
                'payment_id' => 'PAY-8842013',
                'checkout_request_id' => 'ws_CO_02112026091244123',
                'merchant_request_id' => 'MRQ-7f3c2a9d41',
                'result_code' => '0',
                'result_description' => 'The service request is processed successfully.',
                'failure_reason' => null,
                'status_message' => null,
                'mpesa_receipt_number' => 'SAD3F2K1LM',
                'amount' => 1500,
                'received_at' => '2026-11-02T09:14:31+00:00',
            ],
            'payload' => ['status' => 'success'],
        ];
    }

    private function deliver(array $body, array $headers = [], string $query = ''): TestResponse
    {
        $raw = json_encode($body, JSON_PRETTY_PRINT);
        $time = (string) ($headers['time'] ?? now()->timestamp);

        return $this->call('POST', '/webhook/tuma' . $query, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_NEXURA_TIMESTAMP' => $time,
            'HTTP_X_NEXURA_DELIVERY' => $headers['delivery'] ?? uniqid('d', true),
            'HTTP_X_NEXURA_SIGNATURE_V2' => $headers['signature'] ?? hash_hmac('sha256', $time . '.' . $raw, self::KEY),
        ], $raw);
    }

    private function invoiceStatus(MpesaSTK $payment): string
    {
        return $payment->invoice()->first()->status;
    }

    public function test_completed_payment_marks_the_invoice_paid_and_applies_the_package(): void
    {
        $payment = $this->payment();

        $this->deliver($this->body())->assertOk();

        $invoice = $payment->invoice()->first();
        $this->assertSame('PAID', $invoice->status);
        $this->assertSame((int) $invoice->package_id, (int) $invoice->listing->package_id);
        $this->assertSame('SAD3F2K1LM', $payment->fresh()->mpesa_receipt_number);
        $this->assertSame('PAY-8842013', $payment->fresh()->payment_id);
        Mail::assertSent(JourneyNotification::class, 1);
    }

    public function test_unsigned_forged_old_and_url_key_requests_are_rejected(): void
    {
        $payment = $this->payment();

        $this->postJson('/webhook/tuma', $this->body())->assertStatus(401);
        $this->postJson('/webhook/tuma?api_key=' . self::KEY, $this->body(), ['X-API-Key' => self::KEY])->assertStatus(401);
        $this->deliver($this->body(), ['signature' => str_repeat('a', 64)])->assertStatus(401);
        $this->deliver($this->body(), ['time' => now()->timestamp - 301])->assertStatus(401);
        config(['tuma.api_key' => '']);
        $this->deliver($this->body(), ['signature' => hash_hmac('sha256', now()->timestamp . '.x', '')])->assertStatus(401);

        $this->assertSame('UNPAID', $this->invoiceStatus($payment));
    }

    public function test_failed_and_pending_results_do_not_pay_even_with_code_zero(): void
    {
        $payment = $this->payment();

        $this->deliver($this->body(['status' => 'pending']))->assertOk();
        $this->assertSame('UNPAID', $this->invoiceStatus($payment));

        $this->deliver($this->body(['status' => 'failed', 'result_code' => '1032', 'failure_reason' => 'Cancelled by user']))->assertOk();
        $this->assertSame('UNPAID', $this->invoiceStatus($payment));
        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('1032', $payment->fresh()->result_code);
    }

    public function test_test_events_are_accepted_but_never_count_as_money(): void
    {
        $payment = $this->payment();

        $this->deliver($this->body([], 'nexura.tuma.webhook.test'))->assertOk();
        $this->deliver($this->body(['payment_id' => 'TEST-1']))->assertOk();

        $this->assertSame('UNPAID', $this->invoiceStatus($payment));
    }

    public function test_a_result_without_a_known_id_never_touches_another_payment(): void
    {
        $payment = $this->payment();

        $this->deliver($this->body(['merchant_request_id' => null, 'checkout_request_id' => null]))->assertOk();
        $this->deliver($this->body(['merchant_request_id' => 'MRQ-other', 'checkout_request_id' => 'ws_other']))->assertOk();
        // The ref may not redirect a payment that already has a Nexura ID.
        $this->deliver($this->body(['merchant_request_id' => 'MRQ-other', 'checkout_request_id' => 'ws_other']), [], '?ref=' . $payment->id)->assertOk();

        $this->assertSame('UNPAID', $this->invoiceStatus($payment));
        $this->assertNull($payment->fresh()->payload);
    }

    public function test_ref_finds_the_payment_when_the_prompt_reply_was_lost(): void
    {
        $payment = $this->payment(['merchant_request_id' => null]);

        $this->deliver($this->body(), [], '?ref=' . $payment->id)->assertOk();

        $this->assertSame('PAID', $this->invoiceStatus($payment));
        $this->assertSame('MRQ-7f3c2a9d41', $payment->fresh()->merchant_request_id);
    }

    public function test_repeats_and_late_results_change_nothing(): void
    {
        $payment = $this->payment();

        $this->deliver($this->body(), ['delivery' => 'same'])->assertOk();
        $this->deliver($this->body(), ['delivery' => 'same'])->assertOk()->assertJson(['duplicate' => true]);
        $this->deliver($this->body(['status' => 'failed', 'result_code' => '1']))->assertOk();

        $this->assertSame('PAID', $this->invoiceStatus($payment));
        $this->assertSame('completed', $payment->fresh()->status);
    }

    public function test_short_payment_leaves_the_invoice_unpaid(): void
    {
        $payment = $this->payment();

        $this->deliver($this->body(['amount' => 10]))->assertOk();

        $this->assertSame('UNPAID', $this->invoiceStatus($payment));
        $this->assertSame('SAD3F2K1LM', $payment->fresh()->mpesa_receipt_number);
    }

    public function test_a_crash_is_retried_by_nexura_and_then_succeeds(): void
    {
        $payment = $this->payment();
        $real = app(TumaPaymentSync::class);

        $this->mock(TumaPaymentSync::class)->shouldReceive('sync')->once()->andThrow(new \RuntimeException('database away'));
        $this->deliver($this->body(), ['delivery' => 'retry-me'])->assertStatus(500);

        $this->app->instance(TumaPaymentSync::class, $real);
        $this->deliver($this->body(), ['delivery' => 'retry-me'])->assertOk();

        $this->assertSame('PAID', $this->invoiceStatus($payment));
    }
}
