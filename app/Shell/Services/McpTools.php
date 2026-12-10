<?php

namespace App\Shell\Services;

/**
 * The tools a room offers an assistant (see HouseholdServer), each with the room routes it does
 * the work of. A room route that no tool covers must be skipped with a reason: McpCoverageTest
 * fails on one that is neither, so a new page or action is a decision, not an omission.
 */
class McpTools
{
    /** @var array<class-string, string> tool => room */
    private array $rooms = [];

    /** @var array<string, string> route name => what covers it: a tool class, or why not */
    private array $coverage = [];

    /** @param  class-string  $tool  a RoomTool */
    public function register(string $room, string $tool, string ...$routes): void
    {
        $this->rooms[$tool] = $room;

        foreach ($routes as $route) {
            $this->coverage[$route] = $tool;
        }
    }

    public function skip(string $route, string $reason): void
    {
        $this->coverage[$route] = "skipped: {$reason}";
    }

    /** @return list<class-string> */
    public function tools(): array
    {
        return array_keys($this->rooms);
    }

    public function roomOf(string $tool): ?string
    {
        return $this->rooms[$tool] ?? null;
    }

    /** @return array<string, string> */
    public function coverage(): array
    {
        return $this->coverage;
    }
}
