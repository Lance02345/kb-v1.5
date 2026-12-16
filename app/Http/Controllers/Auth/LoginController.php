<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Support\JourneyMailer;
use App\Providers\RouteServiceProvider;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }
    /** Runs after the password was accepted, so strangers can't find out who is blocked. */
    protected function authenticated(Request $request, $user)
    {
        if ($user->isBlocked()) {
            $this->guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([$this->username() => User::BLOCKED_MESSAGE]);
        }
    }

    public function redirectPath()
    {
        /** 
        *if (auth()->user()->user_type == 'admin') {
        *    return route('admin.dashboard');
       * }
       * if (auth()->user()->user_type == 'user') {
        *    return route('user.dashboard');
       * } return route('index');
        */

        $user = auth()->user();
        if ($user && !$user->roles()->exists()) {
            $this->assignDefaultUserRole($user);
        }

        if (auth()->user()->is_superadmin) {
            return route('admin.dashboard');
        }
        if (auth()->user()->is_manager) {
            return route('index');
        }
        if (auth()->user()->is_admin) {
            return route('admin.dashboard');
        }
        if (auth()->user()->is_user) {
            return route('user.my_list');
        }
        if (auth()->user()->is_business) {
            return route('user.my_list');
        }

        return route('user.my_list');
    }

    //Google login
    public function redirectToGoogle(Request $request)
    {
        // Ties the redirect and the callback together in the log. A "redirect" line with no
        // "callback" line after it means the user was stopped on Google's side.
        $attempt = (string) Str::uuid();
        $request->session()->put('sso_attempt', $attempt);
        $this->ssoLog('info', 'redirect', $attempt, ['redirect_uri' => config('services.google.redirect')]);

        try {
            return Socialite::driver('google')->redirect();
        } catch (\Throwable $e) {
            $this->ssoLog('error', 'redirect failed', $attempt, $this->ssoError($e));

            return redirect()->route('login')->with('google_error', 'Google sign-in failed. Please try again.');
        }
    }

    //Google callbacks
    public function handleGoogleCallback(Request $request)
    {
        $attempt = $request->session()->pull('sso_attempt') ?: 'no-session-' . Str::uuid();
        $stage = 'callback';
        $flow = 'unknown';

        $this->ssoLog('info', 'callback', $attempt, [
            'has_code' => $request->filled('code'),
            'google_error' => $request->query('error'),
            'host' => $request->getHost(),
        ]);

        try {
            $stage = 'fetch google user';
            $googleUser = Socialite::driver('google')->user();

            $stage = 'find user';
            $user = User::where('email', $googleUser->email)->first();
            $flow = $user ? 'sign-in' : 'sign-up';
            $this->ssoLog('info', 'google user received', $attempt, [
                'flow' => $flow,
                'email' => $this->maskEmail($googleUser->email),
                'has_name' => !empty($googleUser->name),
            ]);

            if ($user?->isBlocked()) {
                $this->ssoLog('info', 'refused, user is blocked', $attempt, ['user_id' => $user->id]);

                return redirect()->route('login')->with('google_error', User::BLOCKED_MESSAGE);
            }

            if ($user) {
                $stage = 'assign role';
                $this->assignDefaultUserRole($user);
                $stage = 'login';
                Auth::login($user);
                $this->ssoLog('info', 'completed', $attempt, ['flow' => $flow, 'user_id' => $user->id]);

                return redirect()->route('user.my_list');
            }

            $stage = 'create user';
            $user = User::create([
                'name' => $googleUser->name ?: 'Google User',
                'email' => $googleUser->email,
                'password' => Str::random(32), // hashed by User::setPasswordAttribute()
            ]);
            $this->ssoLog('info', 'user created', $attempt, ['user_id' => $user->id]);

            // The account exists now, so problems in these steps are logged but don't block the user.
            $this->ssoOptionalStep('save google id', $attempt, function () use ($user, $googleUser) {
                User::whereKey($user->id)->update(['provider_id' => $googleUser->id]);
            });
            $this->ssoOptionalStep('assign role', $attempt, fn () => $this->assignDefaultUserRole($user));

            $stage = 'login';
            Auth::login($user);

            // Mail is sent inline; a slow server shows up as "started" without "done".
            $this->ssoOptionalStep('welcome email', $attempt, fn () => JourneyMailer::sendWelcome($user));

            $this->ssoLog('info', 'completed', $attempt, ['flow' => $flow, 'user_id' => $user->id]);

            return redirect()
                ->route('user.user_profile', $user->id)
                ->with('info', 'Your Google account has been created. Please add your phone number and profile details.');
        } catch (\Throwable $e) {
            $this->ssoLog('error', 'failed', $attempt, ['stage' => $stage, 'flow' => $flow] + $this->ssoError($e));

            return redirect()->route('login')->with('google_error', 'Google sign-in failed. Please try again.');
        }
    }

    private function ssoOptionalStep(string $step, string $attempt, callable $callback): void
    {
        $start = microtime(true);
        $this->ssoLog('info', $step . ' started', $attempt);

        try {
            $callback();
            $this->ssoLog('info', $step . ' done', $attempt, ['ms' => (int) ((microtime(true) - $start) * 1000)]);
        } catch (\Throwable $e) {
            $this->ssoLog('error', $step . ' failed', $attempt, $this->ssoError($e));
        }
    }

    private function ssoLog(string $level, string $event, string $attempt, array $context = []): void
    {
        try {
            Log::channel('sso')->log($level, 'Google SSO: ' . $event, ['attempt' => $attempt] + $context);
        } catch (\Throwable $e) {
            // Logging must never stop someone from signing in.
        }
    }

    private function ssoError(\Throwable $e): array
    {
        // For database errors, log the driver's message only: the full one includes the
        // inserted values (email, password hash).
        $message = $e instanceof QueryException && $e->getPrevious()
            ? $e->getPrevious()->getMessage()
            : $e->getMessage();

        return [
            'exception' => get_class($e),
            'message' => Str::limit($message, 500),
            'at' => basename($e->getFile()) . ':' . $e->getLine(),
        ];
    }

    private function maskEmail(?string $email): string
    {
        return $email ? Str::mask($email, '*', 2, max(0, strpos($email, '@') - 2)) : '(none)';
    }

    private function assignDefaultUserRole(User $user): void
    {
        $role = Role::query()
            ->where('title', 'user')
            ->orWhere('id', 3)
            ->first();

        if ($role) {
            $user->roles()->syncWithoutDetaching([$role->id]);
        }
    }
}
