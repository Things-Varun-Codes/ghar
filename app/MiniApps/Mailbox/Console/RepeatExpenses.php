<?php

namespace App\MiniApps\Mailbox\Console;

use App\MiniApps\Mailbox\Actions\ExpenseLedger;
use App\MiniApps\Mailbox\Models\Expense;
use App\Shell\Support\Region;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

class RepeatExpenses extends Command
{
    protected $signature = 'mailbox:repeat-expenses';

    protected $description = 'Add the repeating expenses that have come due';

    public function handle(ExpenseLedger $ledger): int
    {
        $today = Region::today();
        $added = 0;

        foreach (Expense::query()->whereNotNull('repeats')->orderBy('id')->pluck('id') as $id) {
            try {
                $added += $ledger->repeatDue($id, $today);
            } catch (ValidationException) {
                // An archived group: its series waits until it is unarchived.
            } catch (Throwable $e) {
                // One bad series must not stop the others.
                report($e);
            }
        }

        $this->info("Added {$added} repeating ".($added === 1 ? 'expense' : 'expenses').'.');

        return self::SUCCESS;
    }
}
