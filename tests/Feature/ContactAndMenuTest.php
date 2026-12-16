<?php

namespace Tests\Feature;

use App\Mail\JourneyNotification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactAndMenuTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = ['name' => 'Asha', 'email' => 'asha@example.com', 'phone' => '0712345678', 'message' => "First line here\n<b>second</b>"];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(RoleSeeder::class);
        config(['automation.summary_email' => 'owner@example.com']);
    }

    private function user(int $role): User
    {
        $user = User::factory()->create();
        $user->roles()->sync([$role]);

        return $user;
    }

    public function test_contact_message_reaches_the_admin_and_can_be_replied_to(): void
    {
        $this->get('/contact_us')->assertOk()->assertDontSee('Lorem')->assertSee('Send message');
        $this->post('/contact_us', self::MESSAGE)->assertRedirect(route('contact_us'))->assertSessionHas('success');

        Mail::assertSent(JourneyNotification::class, fn ($mail) => $mail->hasTo('owner@example.com')
            && $mail->hasReplyTo('asha@example.com')
            && str_contains($mail->render(), '&lt;b&gt;second'));
    }

    public function test_bad_messages_and_bots_send_nothing(): void
    {
        $this->post('/contact_us', ['email' => 'nope'] + self::MESSAGE)->assertSessionHasErrors('email');
        $this->post('/contact_us', ['message' => 'short'] + self::MESSAGE)->assertSessionHasErrors('message');
        $this->post('/contact_us', self::MESSAGE + ['website' => 'x'])->assertSessionHas('success');
        Mail::assertNothingSent();
    }

    public function test_sender_is_told_when_nobody_could_receive_it(): void
    {
        config(['automation.summary_email' => null]);
        $this->post('/contact_us', self::MESSAGE)->assertSessionHas('error')->assertSessionMissing('success');
    }

    public function test_contact_form_is_rate_limited(): void
    {
        foreach (range(1, 5) as $try) {
            $this->post('/contact_us', self::MESSAGE)->assertRedirect();
        }
        $this->post('/contact_us', self::MESSAGE)->assertStatus(429);
    }

    public function test_signed_in_people_opening_login_land_on_a_page_they_may_see(): void
    {
        $this->actingAs($this->user(3))->get('/login')->assertRedirect(route('user.my_list'));
        $this->get(route('user.my_list'))->assertOk();
        $this->actingAs($this->user(1))->get('/login')->assertRedirect(route('admin.dashboard'));
    }

    public function test_menu_has_every_section(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        foreach (['marketplace.index', 'spareparts', 'garages.index', 'carevent', 'about_us'] as $route) {
            $this->assertMatchesRegularExpression('#<a href="' . preg_quote(route($route), '#') . '"[^>]*class="block#', $html);
        }
    }
}
