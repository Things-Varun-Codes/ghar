<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\CreateExpenseGroup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('exchange_create_group')]
#[Description('Start an expense group for a trip, a flat or an event. The member is always in it; only its members can see it.')]
class ExchangeCreateGroup extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->max(60)->required(),
            'member_ids' => $schema->array()->items($schema->integer())->description('Who else is in it: ids from whoami\'s household.')->required(),
        ];
    }

    public function handle(Request $request, CreateExpenseGroup $action): ResponseFactory
    {
        $group = $action(Arr::only($request->all(), ['name', 'member_ids']), $this->actor($request));

        return Response::structured(['id' => $group->id, 'name' => $group->name, 'member_ids' => $group->memberIds()]);
    }
}
