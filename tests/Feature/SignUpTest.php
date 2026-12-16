<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

class SignUpTest extends TestCase
{
    use RefreshDatabase;

    private TestHandler $ssoLog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        config(['logging.channels.sso' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $this->ssoLog = app('log')->channel('sso')->getLogger()->getHandlers()[0];
    }

    private function fakeGoogleUser(string $email, ?string $name = 'Jane Doe'): void
    {
        $user = (new GoogleUser())->map(['id' => 'google-123', 'name' => $name, 'email' => $email]);
        Socialite::shouldReceive('driver->user')->andReturn($user);
    }

    private function logged(): string
    {
        return collect($this->ssoLog->getRecords())
            ->map(fn ($record) => $record->message . ' ' . json_encode($record->context))
            ->implode("\n");
    }

    public function test_user_can_log_in_again_after_signing_up_by_email(): void
    {
        $this->post('/register', [
            'name' => 'Jane',
            'email' => 'jane@example.com',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect('/user/my_list');

        Auth::logout();

        $this->post('/login', ['email' => 'jane@example.com', 'password' => 'secret-pass-1']);
        $this->assertAuthenticated();
    }

    public function test_visitors_cannot_choose_their_own_role(): void
    {
        $data = [
            'name' => 'Mallory',
            'email' => 'mallory@example.com',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
            'phone_number' => '700000000',
            'role' => 1,
        ];

        $this->post('/storeuser', $data)->assertNotFound();
        $this->post('/register', $data);

        $this->assertSame([3], User::where('email', 'mallory@example.com')->first()->roles->pluck('id')->all());
    }

    public function test_google_sign_up_creates_account_and_profile_page_loads(): void
    {
        $this->fakeGoogleUser('new.person@example.com');

        $response = $this->get('/login/google/callback?code=abc');

        $user = User::where('email', 'new.person@example.com')->firstOrFail();
        $response->assertRedirect(route('user.user_profile', $user->id));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-123', $user->provider_id);
        $this->assertSame([3], $user->roles->pluck('id')->all());
        $this->get(route('user.user_profile', $user->id))->assertOk();

        $this->assertStringContainsString('"flow":"sign-up"', $this->logged());
        $this->assertStringContainsString('Google SSO: completed', $this->logged());
        $this->assertStringNotContainsString('new.person@example.com', $this->logged());
    }

    public function test_google_sign_in_works_for_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        $this->fakeGoogleUser('old@example.com');

        $this->get('/login/google/callback?code=abc')->assertRedirect(route('user.my_list'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
        $this->assertStringContainsString('"flow":"sign-in"', $this->logged());
    }

    public function test_failed_google_sign_up_logs_the_stage_and_cause_without_user_data(): void
    {
        // A real database rejection: the name is longer than the column allows.
        $this->fakeGoogleUser('new.person@example.com', str_repeat('x', 300));

        $this->get('/login/google/callback?code=abc')
            ->assertRedirect(route('login'))
            ->assertSessionHas('google_error');

        $this->assertGuest();
        $this->assertStringContainsString('"stage":"create user"', $this->logged());
        $this->assertStringContainsString('"flow":"sign-up"', $this->logged());
        $this->assertStringContainsString("Data too long for column 'name'", $this->logged());
        $this->assertStringNotContainsString('new.person@example.com', $this->logged());
    }

    public function test_google_fetch_failure_is_logged(): void
    {
        Socialite::shouldReceive('driver->user')->andThrow(new \Laravel\Socialite\Two\InvalidStateException());

        $this->get('/login/google/callback?code=abc')->assertRedirect(route('login'));

        $this->assertStringContainsString('"stage":"fetch google user"', $this->logged());
        $this->assertStringContainsString('InvalidStateException', $this->logged());
    }
}
