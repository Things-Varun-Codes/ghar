<?php

namespace App\Shell\Mcp;

use App\Shell\Models\User;
use App\Shell\Services\McpTools;
use App\Shell\Services\Rooms;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;

/**
 * A tool that belongs to a room: listed and callable only while its member may enter the room,
 * the same rule as the room's pages. A tool is a thin wrapper: the action it calls checks the
 * policy, validates and sends the push, exactly as for the web.
 */
abstract class RoomTool extends Tool
{
    public function shouldRegister(Rooms $rooms, McpTools $tools): bool
    {
        $room = $tools->roomOf(static::class);
        $user = Auth::user();

        return $room !== null && $user instanceof User && $rooms->canEnter($user, $room);
    }

    protected function actor(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
