<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Actions\UpdateList;
use App\MiniApps\Corner\Http\Resources\ListResource;
use App\MiniApps\Corner\Support\ListRules;
use App\Shell\Mcp\RuleSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('shelf_update_list')]
#[Description('Change a Shelf list\'s name, icon, labels or settings. Only what you send changes. Its maker or an admin may.')]
#[IsIdempotent]
class ShelfUpdateList extends ShelfTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'list' => $schema->string()->description('The list\'s slug, from shelf_lists.')->required(),
            ...RuleSchema::from($schema, ListRules::all(), ShelfCreateList::FIELDS, partial: true),
        ];
    }

    public function handle(Request $request, UpdateList $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $list = $this->list($request->get('list'));

        $current = $list->only(['name', 'icon', 'done_label', 'todo_label', 'done_icon', 'notify_on_add']);
        $action($list, array_merge($current, Arr::except($request->all(), 'list')), $viewer);

        return Response::structured(app(ListResource::class)($list, $viewer, $list->itemsAddedByOthersThan($viewer)));
    }
}
