<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\Shell\Models\User;
use App\Shell\Support\PersonalOrder;
use Illuminate\Support\Facades\Validator;

/** The member's own order of their open groups. */
class ReorderExpenseGroups
{
    /** @param  array<string, mixed>  $input */
    public function __invoke(array $input, User $viewer): void
    {
        $validated = Validator::make($input, [
            'ids' => ['required', 'array', 'max:1000'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ])->validate();

        PersonalOrder::save(
            ExpenseGroup::query()->visibleTo($viewer)->whereNull('archived_at'),
            $viewer,
            ExpenseGroup::ORDER_SCOPE,
            array_map(intval(...), $validated['ids']),
        );
    }
}
