<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Actions\UpdateItem;
use App\MiniApps\Corner\Support\ItemRules;
use App\Shell\Mcp\RuleSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('shelf_update_item')]
#[Description('Change something on a Shelf list. Only what you send changes. Whoever added it or an admin may.')]
#[IsIdempotent]
class ShelfUpdateItem extends ShelfTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'item' => $schema->integer()->description('The item\'s id.')->required(),
            ...RuleSchema::from($schema, ItemRules::all(), ShelfAddItem::FIELDS, partial: true),
        ];
    }

    public function handle(Request $request, UpdateItem $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $item = $this->item($request->get('item'));

        $changes = Arr::except($request->all(), 'item');
        // A new link is read afresh for its name and picture, as on the page.
        $keep = array_key_exists('url', $changes) && $changes['url'] !== $item->url ? ['notes'] : ['title', 'notes', 'url', 'image_url'];
        $action($item, array_merge($item->only($keep), $changes), $viewer);

        return Response::structured($this->present($item, $viewer));
    }
}
