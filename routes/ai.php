<?php

use App\Shell\Mcp\HouseholdServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

// An assistant a member connected (Settings → Assistants) acts for them here. Passport's own
// routes (/oauth/authorize, /oauth/token) follow the same switch: ShellServiceProvider.
if (config('mcp.enabled')) {
    // Anyone may register a client, so registration has its own small budget.
    Route::middleware('throttle:mcp-register')->group(fn () => Mcp::oauthRoutes());

    Mcp::web('/mcp', HouseholdServer::class)->middleware(['auth:api', 'throttle:mcp']);
}
