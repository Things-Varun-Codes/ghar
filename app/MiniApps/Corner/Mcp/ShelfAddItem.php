<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Actions\AddItem;
use App\MiniApps\Corner\Support\ItemRules;
use App\Shell\Mcp\RuleSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('shelf_add_item')]
#[Description('Add something to a Shelf list. Give a title, or a link to take the title and picture from. The household may be told, if the list says so.')]
class ShelfAddItem extends ShelfTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'list' => $schema->string()->description('The list\'s slug, from shelf_lists.')->required(),
            ...RuleSchema::from($schema, ItemRules::all(), self::FIELDS),
        ];
    }

    public function handle(Request $request, AddItem $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $list = $this->list($request->get('list'));
        $item = $action($list, Arr::except($request->all(), 'list'), $viewer);

        return Response::structured($this->present($item->setRelation('list', $list), $viewer));
    }

    /** What each field means, for this tool and ShelfUpdateItem. */
    public const FIELDS = [
        'title' => 'Its name. Optional when there is a link.',
        'notes' => 'Anything worth remembering about it.',
        'url' => 'A web page about it (http or https).',
        'image_url' => 'A picture of it (http or https), instead of the link\'s own.',
        'no_picture' => 'Show no picture, not even the link\'s.',
    ];
}
