<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\DeleteExpenseGroup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('exchange_delete_group')]
#[Description('Delete an expense group that has never had an expense. One that has can only be archived. Ask the member first.')]
#[IsDestructive]
class ExchangeDeleteGroup extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['group' => $schema->integer()->description('The group\'s id.')->required()];
    }

    public function handle(Request $request, DeleteExpenseGroup $action): Response
    {
        $viewer = $this->actor($request);
        $action($this->group($request->get('group'), $viewer), $viewer);

        return Response::text('Deleted the group.');
    }
}
