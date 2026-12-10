<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\MiniApps\Mailbox\Support\ExpenseBalances;
use App\Shell\Support\PersonalOrder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('exchange_expense_groups')]
#[Description('The member\'s shared-expense groups (General is the whole household), each with where the member stands in it: net is positive when they are owed. Money is whole minor units of whoami\'s currency.')]
#[IsReadOnly]
class ExchangeExpenseGroups extends ExpenseTool
{
    public function handle(Request $request): ResponseFactory
    {
        $viewer = $this->actor($request);
        $groups = PersonalOrder::apply(
            ExpenseGroup::query()->visibleTo($viewer)->with('memberRows')->orderByRaw('archived_at is not null'),
            $viewer,
            ExpenseGroup::ORDER_SCOPE,
        )->get();
        $nets = ExpenseBalances::nets($groups->modelKeys());
        $names = $this->names(array_values(array_unique($groups->flatMap(fn (ExpenseGroup $group): array => $group->memberIds())->all())));

        return Response::structured([
            'groups' => $groups->map(fn (ExpenseGroup $group): array => [
                'id' => $group->id,
                'name' => $group->name,
                'is_general' => $group->is_general,
                'archived' => $group->archived_at !== null,
                'members' => array_values(array_intersect_key($names, array_flip($group->is_general ? $group->activeMemberIds() : $group->memberIds()))),
                'net' => $nets[$group->id][$viewer->id] ?? 0,
            ])->values()->all(),
            'overall' => array_sum(ExpenseBalances::overview($viewer)),
        ]);
    }
}
