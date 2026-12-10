<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\UpdateExpenseGroup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('exchange_update_group')]
#[Description('Rename an expense group, change who is in it, or both. Someone on an expense in it can\'t be taken out. General can\'t be changed.')]
#[IsIdempotent]
class ExchangeUpdateGroup extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->integer()->description('The group\'s id.')->required(),
            'name' => $schema->string()->max(60),
            'member_ids' => $schema->array()->items($schema->integer())->description('Everyone who should be in it, the member included unless they are leaving.'),
        ];
    }

    public function handle(Request $request, UpdateExpenseGroup $action): Response
    {
        $viewer = $this->actor($request);
        $stillIn = $action($this->group($request->get('group'), $viewer), Arr::only($request->all(), ['name', 'member_ids']), $viewer);

        return Response::text($stillIn ? 'Updated the group.' : 'Updated the group. The member is no longer in it.');
    }
}
