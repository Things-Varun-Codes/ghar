<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Actions\DeleteItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('shelf_delete_item')]
#[Description('Delete something from a Shelf list. Whoever added it or an admin may. Ask the member first.')]
#[IsDestructive]
class ShelfDeleteItem extends ShelfTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['item' => $schema->integer()->description('The item\'s id.')->required()];
    }

    public function handle(Request $request, DeleteItem $action): Response
    {
        $item = $this->item($request->get('item'));
        $action($item, $this->actor($request));

        return Response::text("Deleted {$item->title} from {$item->list->name}.");
    }
}
