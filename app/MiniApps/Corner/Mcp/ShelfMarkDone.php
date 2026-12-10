<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Actions\ToggleListItemDone;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('shelf_mark_done')]
#[Description('Mark something on a Shelf list done (watched, read, visited…) or not done. On a per-person list this is your own mark only.')]
#[IsIdempotent]
class ShelfMarkDone extends ShelfTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'item' => $schema->integer()->description('The item\'s id.')->required(),
            'done' => $schema->boolean()->description('True for done, false for not.')->required(),
        ];
    }

    public function handle(Request $request, ToggleListItemDone $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $item = $this->item($request->get('item'));

        if ($this->present($item, $viewer)['is_done'] !== (bool) $request->get('done')) {
            $action($item, $viewer);
            $item->refresh()->unsetRelation('markers');
        }

        return Response::structured($this->present($item, $viewer));
    }
}
