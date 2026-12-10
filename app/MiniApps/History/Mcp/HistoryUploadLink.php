<?php

namespace App\MiniApps\History\Mcp;

use App\MiniApps\History\Support\RequestedMoment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * An assistant can't hand over a file, so it hands the member a link: the moment opens ready
 * for them to pick photos and videos from their own device.
 */
#[Name('history_upload_link')]
#[Description('A link for the member to add photos or videos to a moment themselves: give it to them to open. You can\'t send files. Whoever added the moment or an admin may.')]
#[IsReadOnly]
class HistoryUploadLink extends HistoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['moment' => $schema->integer()->description('The moment\'s id.')->required()];
    }

    public function handle(Request $request): ResponseFactory
    {
        $event = $this->moment($request->get('moment'));
        Gate::forUser($this->actor($request))->authorize('attachMedia', $event);

        return Response::structured([
            'url' => url(RequestedMoment::url($event->id)).'&add=photos',
            'moment' => $event->id,
        ]);
    }
}
