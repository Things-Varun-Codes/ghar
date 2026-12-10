<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Actions\DeleteList;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('shelf_delete_list')]
#[Description('Delete a Shelf list and everything in it. Its maker may while everything in it is theirs; after that only an admin. Ask the member first.')]
#[IsDestructive]
class ShelfDeleteList extends ShelfTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['list' => $schema->string()->description('The list\'s slug, from shelf_lists.')->required()];
    }

    public function handle(Request $request, DeleteList $action): Response
    {
        $list = $this->list($request->get('list'));
        $action($list, $this->actor($request));

        return Response::text("Deleted {$list->name}.");
    }
}
