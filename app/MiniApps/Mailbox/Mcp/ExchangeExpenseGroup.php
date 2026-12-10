<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Support\ExpenseBalances;
use App\MiniApps\Mailbox\Support\ExpenseMath;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('exchange_expense_group')]
#[Description('One expense group: who is in it, each person\'s net (positive: owed), the simplest payments that would settle it, and its expenses and repayments, newest first, 20 at a time. People are ids; people names them. Money is whole minor units of whoami\'s currency.')]
#[IsReadOnly]
class ExchangeExpenseGroup extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->integer()->description('The group\'s id, from exchange_expense_groups.')->required(),
            'q' => $schema->string()->description('Words to find in a title or notes.'),
            'cursor' => $schema->string()->description('next_cursor from the previous page.'),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $input = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'cursor' => ['nullable', 'string']]);
        $group = $this->group($request->get('group'), $this->actor($request));
        $nets = ExpenseBalances::netsIn($group);
        $members = $group->is_general ? $group->activeMemberIds() : $group->memberIds();

        $page = $this->page(Expense::query()->where('group_id', $group->id)->with('shares'), 'spent_on', ['title', 'notes'],
            $input['q'] ?? null, $input['cursor'] ?? null, fn (Expense $expense): array => $this->presentExpense($expense));
        $ids = [...$members, ...array_keys($nets)];
        foreach ($page['items'] as $expense) {
            $ids = [...$ids, $expense['paid_by_id'], ...array_column($expense['shares'], 'user_id')];
        }

        return Response::structured([
            'group' => ['id' => $group->id, 'name' => $group->name, 'is_general' => $group->is_general, 'archived' => $group->archived_at !== null],
            'member_ids' => $members,
            'people' => $this->names(array_values(array_unique($ids))),
            'nets' => $nets,
            'suggested_payments' => ExpenseMath::simplify($nets),
            'expenses' => $page['items'],
            'next_cursor' => $page['next_cursor'],
        ]);
    }
}
