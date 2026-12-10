<?php

namespace App\MiniApps\History\Mcp;

use App\MiniApps\History\Actions\AddReaction;
use App\MiniApps\History\Actions\RemoveReaction;
use App\MiniApps\History\Models\EventReaction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('history_react')]
#[Description('Add or take away the member\'s reaction to a moment. Nobody is told.')]
#[IsIdempotent]
class HistoryReact extends HistoryTool
{
    public function schema(JsonSchema $schema): array
    {
        $emoji = collect(EventReaction::EMOJI)->map(fn (string $emoji, string $key) => "{$key} {$emoji}")->implode(', ');

        return [
            'moment' => $schema->integer()->description('The moment\'s id.')->required(),
            'reaction' => $schema->string()->enum(EventReaction::keys())->description("One of: {$emoji}.")->required(),
            'on' => $schema->boolean()->description('true to react (the default), false to take it away.'),
        ];
    }

    public function handle(Request $request, AddReaction $add, RemoveReaction $remove): ResponseFactory
    {
        $viewer = $this->actor($request);
        $event = $this->moment($request->get('moment'));
        $reaction = (string) $request->get('reaction');

        $request->get('on', true) === false
            ? $remove($event, $reaction, $viewer)
            : $add($event, $reaction, $viewer);

        return Response::structured(['reactions' => $this->present($this->moment($event->id), $viewer)['reactions']]);
    }
}
