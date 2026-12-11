<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Http\Resources\ExpenseResource;
use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\MiniApps\Mailbox\Support\EntryTypes;
use App\Shell\Models\User;
use App\Shell\Services\Household;
use App\Shell\Support\Person;

/**
 * A group is seen only by its members, admins included. Money is whole minor units of the
 * household's currency (whoami's currency): 12.50 is 1250.
 */
abstract class ExpenseTool extends ExchangeTool
{
    protected const TYPE = EntryTypes::EXPENSES;

    protected const MONEY = 'Whole minor units of whoami\'s currency: 12.50 is 1250.';

    protected function group(mixed $id, User $viewer): ExpenseGroup
    {
        return $this->find(ExpenseGroup::query()->visibleTo($viewer), $id, 'group', 'that you are in');
    }

    protected function expense(mixed $id, User $viewer, bool $withDeleted = false): Expense
    {
        $query = Expense::query()->visibleTo($viewer)->with(['group', 'shares']);

        return $this->find($withDeleted ? $query->withTrashed() : $query, $id, 'expense', 'in a group you are in');
    }

    /**
     * Names for the ids in a group's books, former members included.
     *
     * @param  list<int>  $ids
     * @return array<int, string> id => first name
     */
    protected function names(array $ids): array
    {
        return app(Household::class)->everyone()->whereKey($ids)->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => Person::short($user)['name']])
            ->all();
    }

    /** @return array<string, mixed> */
    protected function presentExpense(Expense $expense): array
    {
        return app(ExpenseResource::class)($expense->loadMissing('shares')) + ['deleted' => $expense->trashed()];
    }
}
