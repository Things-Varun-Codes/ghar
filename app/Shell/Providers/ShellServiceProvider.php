<?php

namespace App\Shell\Providers;

use App\Http\Middleware\EnsureRoomIsOn;
use App\Shell\Actions\DisconnectAssistant;
use App\Shell\Auth\ShellLockoutResponse;
use App\Shell\Controllers\AuthorizeAssistantController;
use App\Shell\Listeners\BlockLastAdminDemotion;
use App\Shell\Listeners\ReportFailedPush;
use App\Shell\Listeners\UpdateLastLoginAt;
use App\Shell\Models\User;
use App\Shell\Observers\UserObserver;
use App\Shell\Services\Bin;
use App\Shell\Services\DashboardSummaries;
use App\Shell\Services\Household;
use App\Shell\Services\LinkableEntities;
use App\Shell\Services\McpTools;
use App\Shell\Services\Notify;
use App\Shell\Services\Rooms;
use App\Shell\Services\UserOwnedContent;
use App\Shell\Support\RoomSwitches;
use Carbon\CarbonInterval;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\LockoutResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Passport\Passport;
use NotificationChannels\WebPush\Events\NotificationFailed;
use Spatie\Permission\Events\RoleDetachedEvent;

class ShellServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Notify::class);

        $this->app->scoped(Household::class);

        $this->app->singleton(LinkableEntities::class);

        $this->app->singleton(DashboardSummaries::class);
        $this->app->singleton(UserOwnedContent::class);
        $this->app->singleton(Bin::class);

        $this->app->singleton(Rooms::class);
        $this->app->scoped(RoomSwitches::class);

        $this->app->singleton(LockoutResponse::class, ShellLockoutResponse::class);

        $this->app->singleton(McpTools::class);

        // Its routes (/oauth/*) exist only while assistants may connect: see routes/ai.php.
        // Assistants sign in with a code in the browser, never the device flow.
        Passport::$deviceCodeGrantEnabled = false;
        Passport::$registersRoutes = (bool) config('mcp.enabled');
    }

    public function boot(): void
    {
        // Must register before anything reads from the database.
        $this->loadMigrationsFrom(database_path('migrations/shell'));

        Route::aliasMiddleware('room', EnsureRoomIsOn::class);

        // Login, the session, remember-me and password reset all find people through the user
        // provider, so a former member is turned away at each of them.
        Auth::provider('household', fn ($app, array $config) => (new EloquentUserProvider($app['hash'], $config['model']))
            ->withQuery(fn ($query) => $query->whereNull('removed_at')));

        Gate::define('admin', fn (User $user) => $user->hasRole('admin'));

        User::observe(UserObserver::class);

        Event::listen(RoleDetachedEvent::class, BlockLastAdminDemotion::class);

        Event::listen(Login::class, UpdateLastLoginAt::class);

        Event::listen(NotificationFailed::class, ReportFailedPush::class);

        // Turning two-step sign-in on is how a member locks out whoever else got in: assistants
        // approved before then have to be approved again.
        Event::listen(TwoFactorAuthenticationConfirmed::class, fn (TwoFactorAuthenticationConfirmed $event) => app(DisconnectAssistant::class)($event->user));

        // A connected assistant signs in again each day with its refresh token; one unused for
        // three months has to be approved again.
        Passport::tokensExpireIn(CarbonInterval::day());
        Passport::refreshTokensExpireIn(CarbonInterval::months(3));
        Passport::authorizationView(fn (array $parameters) => AuthorizeAssistantController::show($parameters));
    }
}
