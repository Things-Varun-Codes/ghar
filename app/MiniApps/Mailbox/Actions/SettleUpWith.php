<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Expense;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Validator;

/** Everything between the member and one other person, across every group they share. */
class SettleUpWith
{
    public function __construct(private readonly ExpenseLedger $ledger) {}

    /**
     * Only the member's own balances are read, so there is no policy to ask.
     *
     * @param  array<string, mixed>  $input
     * @return list<Expense>
     */
    public function __invoke(User $other, array $input, User $viewer): array
    {
        $data = Validator::make($input, ['expected_net' => ['required', 'integer']])->validate();

        return $this->ledger->settleWith($viewer, $other, (int) $data['expected_net']);
    }
}
