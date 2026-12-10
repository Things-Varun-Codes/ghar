<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Shell\Support\Sso\Sso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Responses\SuccessfulPasswordResetLinkRequestResponse;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Fortify's own provider may not have bound this before the controller resolves it in
        // tests.
        $this->app->singleton(ResetsUserPasswords::class, ResetUserPassword::class);

        // Answer an unknown address exactly as a known one, so /forgot-password can't probe for
        // accounts.
        $this->app->singleton(
            FailedPasswordResetLinkRequestResponse::class,
            fn () => new SuccessfulPasswordResetLinkRequestResponse(Password::RESET_LINK_SENT)
        );
    }

    public function boot(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('Shell/Pages/Auth/Login', [
            'status' => $request->session()->get('status'),
            'sso' => Sso::label(),
            'passwords' => ! Sso::only(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('Shell/Pages/Auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('Shell/Pages/Auth/ResetPassword', [
            'token' => $request->route('token'),
            'email' => $request->query('email', ''),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('Shell/Pages/Auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('Shell/Pages/Auth/ConfirmPassword'));
    }
}
