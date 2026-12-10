<?php

namespace App\Shell\Mcp;

use App\Shell\Services\McpTools;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * What an assistant connected by a member sees: the shell's own tools and every room's (see
 * McpTools). It acts as that member, with their permissions, in the household's time zone.
 */
#[Version('1.0.0')]
#[Instructions('You act for one member of a private household app. Call whoami first: it names the member, the other members (whose ids other tools take) and today\'s date. Everything you do is done as this member, and others in the household see it and may be notified. Ask before deleting anything.')]
class HouseholdServer extends Server
{
    // Every tool in one tools/list page: not every client follows the cursor.
    public int $defaultPaginationLength = 100;

    public int $maxPaginationLength = 100;

    protected function boot(): void
    {
        $this->name = (string) config('app.name');
        $this->tools = [WhoAmI::class, ...app(McpTools::class)->tools()];
        $this->addMethod('tools/call', CallRoomTool::class);
    }
}
