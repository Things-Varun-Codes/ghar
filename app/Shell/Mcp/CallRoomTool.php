<?php

namespace App\Shell\Mcp;

use App\Shell\Services\McpTools;
use Generator;
use Illuminate\Cache\RateLimiting\Unlimited;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Server\Methods\CallTool;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;

/**
 * tools/call, with each tool held to the rate limits of the room routes it stands for. The keys
 * are the ones ThrottleRequests uses, so the web and the assistant share one budget.
 */
class CallRoomTool extends CallTool
{
    public function handle(JsonRpcRequest $request, ServerContext $context): Generator|JsonRpcResponse
    {
        $tool = $context->tools()->first(fn ($tool): bool => $tool->name() === ($request->params['name'] ?? null));

        if ($tool !== null && ($wait = $this->throttled($tool::class)) !== null) {
            return JsonRpcResponse::result($request->id, [
                'content' => [['type' => 'text', 'text' => "Too many changes at once. Try again in {$wait} seconds."]],
                'isError' => true,
            ]);
        }

        return parent::handle($request, $context);
    }

    /** Seconds to wait, or null after spending one attempt of each limit. */
    private function throttled(string $tool): ?int
    {
        $limits = [];
        // The limiters key by $request->user(): make sure that is the assistant's member.
        $http = request()->duplicate();
        $http->setUserResolver(fn () => Auth::user());

        foreach (app(McpTools::class)->limitersFor($tool) as $name) {
            $limiter = RateLimiter::limiter($name);
            $limit = $limiter === null ? null : $limiter($http);

            foreach ($limit instanceof Unlimited || $limit === null ? [] : Arr::wrap($limit) as $one) {
                $limits[] = [md5($name.$one->key), $one->maxAttempts, $one->decaySeconds];
            }
        }

        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return max(1, RateLimiter::availableIn($key));
            }
        }

        foreach ($limits as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }

        return null;
    }
}
