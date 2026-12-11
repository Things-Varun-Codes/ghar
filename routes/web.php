<?php

use App\Http\Controllers\HealthzController;
use App\Http\Controllers\ManifestController;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsurePasswordSignIn;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ThrottleHealthProbe;
use App\Shell\Controllers\Admin\BinController;
use App\Shell\Controllers\Admin\InvitesController;
use App\Shell\Controllers\Admin\NotificationsController as AdminNotificationsController;
use App\Shell\Controllers\Admin\RoomsController;
use App\Shell\Controllers\Admin\ShortLinksController;
use App\Shell\Controllers\Admin\UsersController;
use App\Shell\Controllers\DashboardController;
use App\Shell\Controllers\InvitationAcceptController;
use App\Shell\Controllers\LinkableSearchController;
use App\Shell\Controllers\MapTilesController;
use App\Shell\Controllers\OidcController;
use App\Shell\Controllers\PlaceSearchController;
use App\Shell\Controllers\Settings\AppearanceController;
use App\Shell\Controllers\Settings\AssistantsController;
use App\Shell\Controllers\Settings\EmailVerificationController;
use App\Shell\Controllers\Settings\NotificationsController;
use App\Shell\Controllers\Settings\PasswordController;
use App\Shell\Controllers\Settings\ProfileController;
use App\Shell\Controllers\Settings\ProfilePictureController;
use App\Shell\Controllers\Settings\SecurityController;
use App\Shell\Controllers\ShortLinkController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Public and stateless: no session row, cookie or Inertia work for anonymous fetches.
$stateless = [
    HandleInertiaRequests::class,
    AddLinkHeadersForPreloadedAssets::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
];

Route::get('/healthz', HealthzController::class)
    ->middleware(ThrottleHealthProbe::using('healthz'))
    ->withoutMiddleware([...$stateless, AddSecurityHeaders::class])
    ->name('healthz');

Route::get('/manifest.webmanifest', ManifestController::class)
    ->middleware('cache.headers:no_cache;must_revalidate;etag')
    ->withoutMiddleware($stateless)
    ->name('manifest');

Route::get('/', function () {
    return redirect()->to(Auth::check() ? '/dashboard' : '/login');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/api/linkable/search', [LinkableSearchController::class, 'search'])
        ->middleware('throttle:linkable-picker')
        ->name('linkable.search');

    Route::get('/api/places/search', [PlaceSearchController::class, 'search'])
        ->middleware('throttle:place-search')
        ->name('places.search');
    Route::get('/api/places/reverse', [PlaceSearchController::class, 'reverse'])
        ->middleware('throttle:place-search')
        ->name('places.reverse');

    Route::get('/api/map/{path}', [MapTilesController::class, 'show'])
        ->where('path', '[A-Za-z0-9 _.,@/-]+')
        ->middleware('throttle:map-tiles')
        ->name('map.tiles');

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::inertia('/', 'Shell/Pages/Settings/Index')->name('index');
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::patch('/profile', [ProfileController::class, 'update'])
            ->middleware('throttle:settings-profile')
            ->name('profile.update');
        Route::post('/profile/picture', [ProfilePictureController::class, 'update'])
            ->middleware('throttle:settings-profile')
            ->name('profile.picture.update');
        Route::delete('/profile/picture', [ProfilePictureController::class, 'destroy'])
            ->middleware('throttle:settings-profile')
            ->name('profile.picture.destroy');
        // Gone when single sign-on is the only way in. First, so it answers before the password
        // is asked for.
        Route::middleware(EnsurePasswordSignIn::class)->group(function () {
            Route::get('/password', [PasswordController::class, 'show'])->name('password.show');
            Route::put('/password', [PasswordController::class, 'update'])
                ->middleware('throttle:password-change')
                ->name('password.update');
            Route::get('/security', [SecurityController::class, 'show'])
                ->middleware('password.confirm')
                ->name('security.show');
            // Single sign-on. Registered even when it is off (they answer 404 then): the image caches
            // its routes before it knows the install's settings.
            Route::post('/security/oidc', [OidcController::class, 'connect'])
                ->middleware(['password.confirm', 'throttle:oidc'])
                ->name('security.oidc.connect');
            Route::delete('/security/oidc', [OidcController::class, 'disconnect'])
                ->middleware(['password.confirm', 'throttle:settings-profile'])
                ->name('security.oidc.disconnect');
        });
        Route::get('/email/verify', [EmailVerificationController::class, 'verify'])->name('email.verify');

        Route::inertia('/appearance', 'Shell/Pages/Settings/Appearance')->name('appearance.show');
        Route::patch('/appearance', AppearanceController::class)
            ->middleware('throttle:settings-profile')
            ->name('appearance.update');

        Route::get('/assistants', [AssistantsController::class, 'show'])->name('assistants.show');
        Route::delete('/assistants/{client}', [AssistantsController::class, 'destroy'])
            ->whereUuid('client')
            ->middleware('throttle:settings-profile')
            ->name('assistants.destroy');

        Route::get('/notifications', [NotificationsController::class, 'show'])->name('notifications.show');
        Route::patch('/notifications/morning-memories', [NotificationsController::class, 'updateMorningMemories'])
            ->middleware('throttle:settings-profile')
            ->name('notifications.morning-memories.update');
        Route::post('/notifications/subscribe', [NotificationsController::class, 'subscribe'])
            ->middleware('throttle:push-subscriptions')
            ->name('notifications.subscribe');
        Route::delete('/notifications/subscribe', [NotificationsController::class, 'unsubscribe'])
            ->middleware('throttle:push-subscriptions')
            ->name('notifications.unsubscribe');
    });
});

Route::middleware(['auth', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::inertia('/', 'Shell/Pages/Admin/Index')->name('index');

    Route::get('/invites', [InvitesController::class, 'index'])->name('invites.index');
    Route::post('/invites', [InvitesController::class, 'store'])
        ->middleware('throttle:invite-create')
        ->name('invites.store');
    Route::post('/invites/{invite}/resend', [InvitesController::class, 'resend'])
        ->middleware('throttle:invite-create')
        ->name('invites.resend');
    Route::delete('/invites/{invite}', [InvitesController::class, 'destroy'])
        ->middleware('throttle:admin-mutations')
        ->name('invites.destroy');

    Route::get('/notifications', [AdminNotificationsController::class, 'show'])->name('notifications.show');
    Route::post('/notifications', [AdminNotificationsController::class, 'send'])
        ->middleware('throttle:admin-mutations')
        ->name('notifications.send');

    Route::get('/rooms', [RoomsController::class, 'index'])->name('rooms.index');
    Route::patch('/rooms/{room}', [RoomsController::class, 'update'])
        ->middleware('throttle:admin-mutations')
        ->name('rooms.update');

    Route::get('/users', [UsersController::class, 'index'])->name('users.index');
    Route::get('/users/{user}/edit', [UsersController::class, 'edit'])->name('users.edit');
    Route::patch('/users/{user}', [UsersController::class, 'update'])
        ->middleware('throttle:admin-mutations')
        ->name('users.update');
    Route::delete('/users/{user}/picture', [UsersController::class, 'destroyPicture'])
        ->middleware('throttle:admin-mutations')
        ->name('users.picture.destroy');
    Route::post('/users/{user}/remove', [UsersController::class, 'remove'])
        ->middleware('throttle:admin-mutations')
        ->name('users.remove');
    Route::post('/users/{user}/restore', [UsersController::class, 'restore'])
        ->middleware('throttle:admin-mutations')
        ->name('users.restore');
    Route::delete('/users/{user}', [UsersController::class, 'destroy'])
        ->middleware('throttle:admin-mutations')
        ->name('users.destroy');

    Route::get('/bin', [BinController::class, 'index'])->name('bin.index');
    Route::post('/bin/{kind}/{id}/restore', [BinController::class, 'restore'])
        ->whereNumber('id')
        ->middleware('throttle:admin-mutations')
        ->name('bin.restore');

    Route::get('/shortlinks', [ShortLinksController::class, 'index'])->name('shortlinks.index');
    Route::post('/shortlinks', [ShortLinksController::class, 'store'])
        ->middleware('throttle:admin-mutations')
        ->name('shortlinks.store');
    Route::patch('/shortlinks/{shortlink}', [ShortLinksController::class, 'update'])
        ->middleware('throttle:admin-mutations')
        ->name('shortlinks.update');
    Route::delete('/shortlinks/{shortlink}', [ShortLinksController::class, 'destroy'])
        ->middleware('throttle:admin-mutations')
        ->name('shortlinks.destroy');
});

Route::get('/go/{code}', ShortLinkController::class)
    ->middleware('auth')
    ->name('go');

Route::middleware(['throttle:oidc'])->prefix('auth/oidc')->name('oidc.')->group(function () {
    Route::get('/redirect', [OidcController::class, 'redirect'])->middleware('guest')->name('redirect');
    // Not guest-only: connecting from Settings comes back here signed in.
    Route::get('/callback', [OidcController::class, 'callback'])->name('callback');
});

Route::middleware(['throttle:invite-accept'])->group(function () {
    Route::get('/invitations/{token}', [InvitationAcceptController::class, 'show'])
        ->name('invitations.accept.show');
    Route::post('/invitations/{token}/accept', [InvitationAcceptController::class, 'store'])
        ->name('invitations.accept.store');
});
