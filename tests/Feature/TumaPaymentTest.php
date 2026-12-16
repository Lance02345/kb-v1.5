<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\MpesaSTK;
use App\Models\User;
use App\Services\Tuma\TumaClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TumaPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config([
            'tuma.api_key' => 'secret-key',
            'tuma.base_url' => 'https://acme.nexuraafrica.biz/api',
            'tuma.callback_url' => 'https://shop.test/webhook/tuma',
        ]);
        $this->user = User::factory()->create();
        $this->invoice = Invoice::create(['user_id' => $this->user->id, 'total' => 1500, 'status' => 'UNPAID']);
    }

    private function pay(string $phone = '0712345678'): TestResponse
    {
        return $this->actingAs($this->user)->postJson(route('user.invoice.pay', $this->invoice), ['phone' => $phone]);
    }

    private function accepted(): array
    {
        return ['success' => true, 'merchant_request_id' => 'MRQ-1', 'payment_status' => 'pending', 'response' => ['x' => 1]];
    }

    public function test_prompt_follows_the_documented_format(): void
    {
        Http::fake(['*' => Http::response($this->accepted())]);

        $this->pay()->assertOk();

        $payment = MpesaSTK::sole();
        $this->assertSame('MRQ-1', $payment->merchant_request_id);
        $this->assertSame('pending', $payment->status);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->url() === 'https://acme.nexuraafrica.biz/api/payments/stk-push'
            && $r->hasHeader('X-API-Key', 'secret-key')
            && $r->hasHeader('Idempotency-Key')
            && $r['amount'] === 1500
            && $r['phone'] === '254712345678'
            && $r['callback_url'] === "https://shop.test/webhook/tuma?ref={$payment->id}"
            && !str_contains($r->body(), 'secret-key'));
    }

    public function test_base_url_works_without_the_api_suffix(): void
    {
        config(['tuma.base_url' => 'https://acme.nexuraafrica.biz/']);
        Http::fake(['*' => Http::response($this->accepted())]);

        $this->pay()->assertOk();

        Http::assertSent(fn ($r) => $r->url() === 'https://acme.nexuraafrica.biz/api/payments/stk-push');
    }

    public function test_double_click_sends_one_prompt(): void
    {
        Http::fake(['*' => Http::response($this->accepted())]);

        $this->pay()->assertOk();
        $this->pay()->assertStatus(409);
        Http::assertSentCount(1);

        $this->travel(21)->seconds();
        $this->pay()->assertOk();
        Http::assertSentCount(2);
    }

    /** @dataProvider refusals */
    public function test_refusals_give_a_clear_message_and_allow_another_try(int $status, array $body, string $expected, int $shown): void
    {
        Http::fakeSequence()->push($body + ['success' => false, 'message' => 'INTERNAL DETAIL'], $status)->push($this->accepted());

        $response = $this->pay()->assertStatus($shown);
        $this->assertStringContainsString($expected, $response->json('message'));
        $this->assertStringNotContainsString('INTERNAL', $response->getContent());
        $this->assertSame('failed', MpesaSTK::sole()->status);

        $this->pay()->assertOk();
    }

    public static function refusals(): array
    {
        return [
            'wrong key' => [401, [], 'not working right now', 503],
            'access blocked' => [402, [], 'not working right now', 503],
            'no POS access' => [403, [], 'not working right now', 503],
            'too soon' => [409, ['retry_after_seconds' => 20], 'wait 20 seconds', 409],
            'bad phone' => [422, ['errors' => ['phone' => ['x']]], 'phone number was not accepted', 422],
            'our M-Pesa setup' => [422, ['message' => 'M-Pesa could not send the prompt: Invalid credentials'], 'You were not charged', 503],
            'our callback address' => [422, ['errors' => ['callback_url' => ['x']]], 'You were not charged', 503],
            'refused' => [422, [], 'could not send the prompt', 422],
            'needs verification' => [423, ['error_code' => 'KYC_REQUIRED'], 'not working right now', 503],
            'too many' => [429, ['retry_after_seconds' => 60], 'Wait 60 seconds', 429],
            'busy' => [503, ['retry_after_seconds' => 10], 'Wait 10 seconds', 503],
        ];
    }

    public function test_unknown_outcomes_stay_pending_and_block_a_second_prompt(): void
    {
        Http::fakeSequence()->push(['message' => 'boom'], 500);
        $this->pay()->assertStatus(502);
        $this->travel(60)->seconds();
        $this->pay()->assertStatus(409);
        $this->assertSame('pending', MpesaSTK::sole()->status);
    }

    public function test_timeout_is_an_unknown_outcome(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $this->pay()->assertStatus(502);
        $this->assertSame('pending', MpesaSTK::sole()->status);
    }

    public function test_missing_settings_send_nothing(): void
    {
        config(['tuma.base_url' => null]);
        Http::fake();

        $this->pay()->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_bad_phone_and_other_peoples_invoices_are_refused(): void
    {
        Http::fake();

        $this->pay('12345')->assertStatus(422);
        $this->pay('')->assertStatus(422);
        $this->user = User::factory()->create();
        $this->pay()->assertStatus(403);
        $this->getJson(route('user.invoice.payment_status', $this->invoice))->assertStatus(403);
        Http::assertNothingSent();
        $this->assertSame(0, MpesaSTK::count());
    }

    public function test_phone_formats(): void
    {
        $client = app(TumaClient::class);

        foreach (['0712345678', '+254 712 345 678', '712345678', '2540712345678'] as $phone) {
            $this->assertSame('254712345678', $client->normalizePhone($phone));
        }
        $this->assertSame('254110345678', $client->normalizePhone('0110345678'));
        $this->assertNull($client->normalizePhone('0201234567'));
    }

    public function test_status_page_says_why_a_payment_failed(): void
    {
        MpesaSTK::create(['invoice_id' => $this->invoice->id, 'amount' => 1500, 'status' => 'failed', 'result_code' => '1032']);

        $this->actingAs($this->user)->getJson(route('user.invoice.payment_status', $this->invoice))
            ->assertOk()
            ->assertJson(['failed' => true, 'paid' => false, 'message' => 'The payment was cancelled on the phone. You were not charged.']);
    }
}
