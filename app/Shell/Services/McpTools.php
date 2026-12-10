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

    /**
     * The named rate limiters on the routes a tool stands for (`throttle:corner-mutations`), so a
     * tool spends the same budget as the page it stands in for.
     *
     * @return list<string>
     */
    public function limitersFor(string $tool): array
    {
        $routes = app('router')->getRoutes();
        $limiters = [];

        foreach (array_keys($this->coverage, $tool, true) as $name) {
            foreach ($routes->getByName($name)?->gatherMiddleware() ?? [] as $middleware) {
                if (is_string($middleware) && preg_match('/^throttle:([A-Za-z][\w-]*)$/', $middleware, $m) === 1) {
                    $limiters[] = $m[1];
                }
            }
        }

        return array_values(array_unique($limiters));
    }

    /** @return array<string, string> */
    public function coverage(): array
    {
        return $this->coverage;
    }
}
