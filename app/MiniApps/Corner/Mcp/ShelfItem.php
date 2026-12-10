<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Support\CornerLinks;
use App\Shell\Services\LinkableEntities;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('shelf_item')]
#[Description('One thing on a Shelf list, with who added it, who has done it and where else in the app it is mentioned.')]
#[IsReadOnly]
class ShelfItem extends ShelfTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['item' => $schema->integer()->description('The item\'s id.')->required()];
    }

    public function handle(Request $request, LinkableEntities $linkable): ResponseFactory
    {
        $item = $this->item($request->get('item'));

        return Response::structured($this->present($item, $this->actor($request)) + [
            'mentioned_in' => CornerLinks::mentionsOf($item, $linkable)->values()->all(),
        ]);
    }
}
