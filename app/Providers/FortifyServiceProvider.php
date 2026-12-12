<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();

        Fortify::authenticateUsing(function ($request) {
            $user = User::query()->where('email', $request->email)->first();

            if (! $user) {
                return null;
            }

            if (! Hash::check($request->password, $user->password)) {
                return null;
            }

            if (! $user->hasAnyRole(['admin', 'super-admin'])) {
                return null;
            }

            return $user;
        });
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        // Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        // Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn(Request $request) => Inertia::render('auth/login', [
            // 'canResetPassword' => Features::enabled(Features::resetPasswords()),
            // 'canRegister' => Features::enabled(Features::registration()),
            // 'status' => $request->session()->get('status'),
        ]));

        // Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
        //     'email' => $request->email,
        //     'token' => $request->route('token'),
        // ]));

        // Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
        //     'status' => $request->session()->get('status'),
        // ]));

        // Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
        //     'status' => $request->session()->get('status'),
        // ]));

        // Fortify::registerView(fn () => Inertia::render('auth/register'));

        // Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        // Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())) . '|' . $request->ip());
            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('register', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input('email')) . '|' . $request->ip());
            return Limit::perMinute(5)->by($throttleKey);
        });

        // Restricts password reset requests to prevent email spam
        RateLimiter::for('password_reset', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input('email')) . '|' . $request->ip());
            return Limit::perMinute(3)->by($throttleKey);
        });

        // Prevents brute-forcing the 4 or 6 digit OTP code
        RateLimiter::for('otp_verification', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input('email')) . '|' . $request->ip());
            return Limit::perMinute(5)->by($throttleKey);
        });

        // Extremely strict limit to prevent malicious actors from draining your email/SMS quota
        RateLimiter::for('otp_resend', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input('email')) . '|' . $request->ip());
            return Limit::perMinute(2)->by($throttleKey);
        });

        // Limits social login attempts per IP to prevent automated OAuth abuse
        RateLimiter::for('social_login', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });
    }
}
