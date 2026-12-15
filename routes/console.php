<?php

use App\Shell\Jobs\RecordQueueHeartbeat;
use App\Shell\Services\Bin;
use App\Shell\Support\Heartbeat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Laravel\Passport\Passport;

/**
 * Retention only, 90 days. Off-peak, and clear of the bin's prune.
 */
Schedule::command('queue:prune-failed --hours=2160')
    ->weeklyOn(0, '03:30')
    ->onOneServer()
    ->runInBackground();

// Empties the bin of what has been there longer than Bin::DAYS, files included. Add --pretend
// to see what it would remove.
Schedule::command('model:prune', ['--model' => app(Bin::class)->models()])
    ->dailyAt('03:00')
    ->onOneServer()
    ->runInBackground();

// Laravel removes an expired cache row only when its key is read again, so on the Postgres cache a
// search nobody repeats, or where a photo was taken, would stay for good. Valkey expires its own.
Schedule::call(function (): void {
    $store = config('cache.stores.'.config('cache.default'));
    if ($store['driver'] !== 'database') {
        return;
    }

    DB::connection($store['connection'])->table($store['table'])->where('expiration', '<=', time())->delete();
    DB::connection($store['lock_connection'] ?? $store['connection'])->table($store['lock_table'] ?? 'cache_locks')->where('expiration', '<=', time())->delete();
})
    ->name('cache:prune-expired')
    ->dailyAt('03:15')
    ->onOneServer();

Schedule::call(fn () => Heartbeat::record(Heartbeat::SCHEDULER))
    ->name('health:scheduler-heartbeat')
    ->everyMinute();

Schedule::job(new RecordQueueHeartbeat)->everyMinute();

// Assistants: expired and revoked tokens and codes, then clients any site registered that
// nobody has connected for a month (an assistant registers again when it next connects).
Schedule::command('passport:purge')->dailyAt('03:45')->onOneServer();
Schedule::call(fn () => Passport::client()->newQuery()
    ->where('created_at', '<', now()->subDays(30))
    ->whereDoesntHave('tokens')
    ->delete())
    ->name('passport:prune-clients')
    ->dailyAt('03:50')
    ->onOneServer();
