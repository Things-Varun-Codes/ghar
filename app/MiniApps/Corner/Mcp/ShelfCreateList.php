<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Actions\CreateList;
use App\MiniApps\Corner\Http\Resources\ListResource;
use App\MiniApps\Corner\Support\ListRules;
use App\Shell\Mcp\RuleSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('shelf_create_list')]
#[Description('Start a new Shelf list.')]
class ShelfCreateList extends ShelfTool
{
    public function schema(JsonSchema $schema): array
    {
        return RuleSchema::from($schema, ListRules::all(), self::FIELDS);
    }

    public function handle(Request $request, CreateList $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $list = $action($request->all(), $viewer);

        return Response::structured(app(ListResource::class)($list, $viewer, 0));
    }

    /** What each field means, for this tool and ShelfUpdateList. */
    public const FIELDS = [
        'name' => 'What the list is, like "Films to watch".',
        'icon' => 'A Lucide icon name in kebab case, like "film", "music", "book-open" or "map-pin".',
        'done_label' => 'What a finished one is called, like "Watched".',
        'todo_label' => 'What the rest are called, like "To watch".',
        'done_icon' => 'How done shows: a check or a heart.',
        'notify_on_add' => 'Tell the household when something is added.',
        'done_per_person' => 'Each member marks things done for themselves, rather than once for everyone.',
    ];
}
