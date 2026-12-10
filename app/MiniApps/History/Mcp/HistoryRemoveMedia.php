<?php

namespace App\MiniApps\History\Mcp;

use App\MiniApps\History\Actions\DetachMedia;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('history_remove_media')]
#[Description('Take a photo or video off a moment, for good: the file is deleted. Whoever added the moment or an admin may. Ask the member first.')]
#[IsDestructive]
class HistoryRemoveMedia extends HistoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'moment' => $schema->integer()->description('The moment\'s id.')->required(),
            'media' => $schema->integer()->description('The photo or video\'s id, from history_moment\'s media.')->required(),
        ];
    }

    public function handle(Request $request, DetachMedia $action): Response
    {
        $event = $this->moment($request->get('moment'));
        $media = $event->media
            ->whereIn('collection_name', ['photos', 'videos'])
            ->firstWhere('id', filter_var($request->get('media'), FILTER_VALIDATE_INT))
            ?? throw ValidationException::withMessages(['media' => 'That moment has no photo or video with that id.']);

        $action($event, $media, $this->actor($request));

        return Response::text('Removed the '.($media->collection_name === 'videos' ? 'video' : 'photo').'.');
    }
}
