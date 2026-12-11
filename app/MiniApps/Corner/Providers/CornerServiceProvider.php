<?php

namespace App\MiniApps\Corner\Providers;

use App\MiniApps\Corner\Mcp\Tools;
use App\MiniApps\Corner\Models\CornerList;
use App\MiniApps\Corner\Models\Item;
use App\MiniApps\Corner\Policies\CornerListPolicy;
use App\MiniApps\Corner\Policies\ListItemPolicy;
use App\MiniApps\Corner\Support\CornerBin;
use App\MiniApps\Corner\Support\CornerLinks;
use App\MiniApps\Corner\Support\DashboardFeed;
use App\Shell\Models\User;
use App\Shell\Services\Bin;
use App\Shell\Services\DashboardSummaries;
use App\Shell\Services\LinkableEntities;
use App\Shell\Services\McpTools;
use App\Shell\Services\UserOwnedContent;
use App\Shell\Support\Limits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class CornerServiceProvider extends ServiceProvider
{
    public const SLUG = 'our-shelf';

    public function boot(LinkableEntities $linkable, DashboardSummaries $summaries, UserOwnedContent $ownedContent, McpTools $mcp, Bin $bin): void
    {
        CornerBin::register($bin);

        $ownedContent->register('corner_items', ['added_by_user_id'], 'Shelf items');

        $summaries->registerFeed(self::SLUG, fn (User $user, CarbonImmutable $since): array => DashboardFeed::forUser($user, $since));

        Gate::policy(CornerList::class, CornerListPolicy::class);
        Gate::policy(Item::class, ListItemPolicy::class);

        RateLimiter::for('corner-mutations', Limits::perUser(30));

        CornerLinks::register($linkable);

        Tools::register($mcp);
    }
}
