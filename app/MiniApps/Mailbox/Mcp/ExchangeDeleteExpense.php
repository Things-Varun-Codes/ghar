<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\DeleteExpense;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('exchange_delete_expense')]
#[Description('Delete an expense or repayment, or bring a deleted one back (restore: true). Balances change for everyone in the group. Ask the member first.')]
#[IsDestructive]
class ExchangeDeleteExpense extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'expense' => $schema->integer()->description('The expense\'s id.')->required(),
            'restore' => $schema->boolean()->description('true brings a deleted one back.'),
        ];
    }

    public function handle(Request $request, DeleteExpense $action): Response
    {
        $restore = $request->get('restore') === true;
        $viewer = $this->actor($request);
        $action($this->expense($request->get('expense'), $viewer, withDeleted: $restore), $viewer, $restore);

        return Response::text($restore ? 'Restored it.' : 'Deleted it. exchange_delete_expense with restore: true brings it back.');
    }
}
