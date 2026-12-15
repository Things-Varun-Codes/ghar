<?php

namespace App\Providers;

use App\Shell\Support\Limits;
use App\Shell\Support\Person;
use App\Shell\Support\SignedUrls;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Telescope\TelescopeServiceProvider;
use Sentry\State\Scope;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request: what they hold (signed picture URLs, a model's photo sizes) is for that
        // request only.
        $this->app->scoped(Person::class);
        $this->app->scoped(SignedUrls::class);

        // Local only, registered here rather than auto-discovered, so it can't ship to
        // production.
        if ($this->app->environment('local')) {
            $this->app->register(TelescopeServiceProvider::class);

            // Telescope's tables exist only where Telescope runs, so the package migrations
            // are loaded here rather than published.
            $this->loadMigrationsFrom(base_path('vendor/laravel/telescope/database/migrations'));
        }
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureLimiters();
        $this->forceHttpsInProduction();
        $this->configureQueueFailureReporting();
    }

    /**
     * `failed_jobs` is only an audit trail; nobody watches it. This is what raises the
     * alarm.
     */
    protected function configureQueueFailureReporting(): void
    {
        Event::listen(function (JobFailed $event): void {
            \Sentry\withScope(function (Scope $scope) use ($event): void {
                $scope->setTags([
                    'component' => 'queue.'.$event->job->resolveName(),
                    'action' => 'job.failed',
                    'surface' => 'queue',
                    'connection' => $event->connectionName,
                ]);
                \Sentry\captureException($event->exception);
            });
        });
    }

    /**
     * TLS usually terminates upstream, so PHP may see HTTP while generated URLs must be
     * https. APP_URL says which applies: a plain http:// instance would otherwise be sent to
     * a port with no TLS.
     */
    protected function forceHttpsInProduction(): void
    {
        // isProduction(), not !environment('local'), so tests comparing absolute URLs still
        // see http.
        if (app()->isProduction() && ! str_starts_with((string) config('app.url'), 'http://')) {
            URL::forceScheme('https');
        }
    }

    protected function configureLimiters(): void
    {
        RateLimiter::for('invite-accept', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        RateLimiter::for('oidc', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip());
        });

        RateLimiter::for('admin-mutations', Limits::perUser(30));

        // All of an assistant's calls. Each tool also spends its room route's own limit, shared
        // with the web (CallRoomTool).
        RateLimiter::for('mcp', Limits::perUser(120));
        RateLimiter::for('mcp-register', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('invite-create', Limits::perUser(10));

        RateLimiter::for('settings-profile', Limits::perUser(30));

        RateLimiter::for('password-change', Limits::perUser(10));

        RateLimiter::for('linkable-picker', Limits::perUser(30));

        RateLimiter::for('place-search', Limits::perUser(60));

        // A map view is a few dozen tiles, and panning asks for more.
        RateLimiter::for('map-tiles', Limits::perUser(1200));

        RateLimiter::for('push-subscriptions', Limits::perUser(10));

        // A redirect with an inline error, not a bare 429 page.
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)
                ->by('two-factor|'.$request->session()->get('login.id').'|'.$request->ip())
                ->response(fn () => redirect()->route('two-factor.login')->withErrors([
                    ($request->filled('recovery_code') ? 'recovery_code' : 'code') => 'Too many tries. Wait a minute, then try again.',
                ]));
        });

        RateLimiter::for('healthz', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });
    }

    protected function configureDefaults(): void
    {
        Model::shouldBeStrict(! app()->isProduction());

        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
