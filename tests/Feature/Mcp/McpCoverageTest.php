<?php

namespace Tests\Feature\Mcp;

use App\Shell\Mcp\HouseholdServer;
use App\Shell\Mcp\WhoAmI;
use App\Shell\Services\McpTools;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Tool;
use Tests\TestCase;

/**
 * Every room route is something an assistant can do too, or is skipped with a reason. A new page
 * or action fails here until its room registers a tool for it or says why not (Mcp/Tools.php).
 */
class McpCoverageTest extends TestCase
{
    public function test_every_room_route_has_a_tool_or_a_reason(): void
    {
        $coverage = app(McpTools::class)->coverage();
        $missing = [];

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (! collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'room:'))) {
                continue;
            }

            $name = self::key($route);
            if (! isset($coverage[$name])) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, 'These room routes have no MCP tool and no skip: register one in the room\'s Mcp/Tools.php, or skip it with a reason.');
    }

    public function test_every_registered_route_exists(): void
    {
        $keys = collect(app('router')->getRoutes()->getRoutes())->map(self::key(...))->all();

        $this->assertSame([], array_values(array_diff(array_keys(app(McpTools::class)->coverage()), $keys)));
    }

    /** A route's name, or `GET uri` for one that has none of its own. */
    private static function key(Route $route): string
    {
        $name = $route->getName();

        return $name !== null && ! str_ends_with($name, '.') ? $name : $route->methods()[0].' '.$route->uri();
    }

    public function test_every_skip_gives_a_reason(): void
    {
        foreach (app(McpTools::class)->coverage() as $route => $by) {
            $this->assertNotSame('skipped: ', Str::of($by)->trim()->append(' ')->toString(), "{$route} is skipped without a reason.");
        }
    }

    public function test_tools_have_unique_names_and_schemas_that_build(): void
    {
        $names = [];

        foreach ([WhoAmI::class, ...app(McpTools::class)->tools()] as $class) {
            $tool = app($class);
            $this->assertInstanceOf(Tool::class, $tool);
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]{0,63}$/', $tool->name());
            $this->assertNotSame(Str::headline(class_basename($tool)), $tool->description(), "{$class} needs a #[Description].");
            // Builds the input schema from the action's rules: a field whose type can't be told fails.
            $this->assertIsArray($tool->toArray()['inputSchema']);
            $names[] = $tool->name();
        }

        $this->assertSame(array_unique($names), $names);
        $this->assertTrue(class_exists(HouseholdServer::class));
    }
}
