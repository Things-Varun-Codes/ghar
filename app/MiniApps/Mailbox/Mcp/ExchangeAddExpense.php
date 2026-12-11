<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\AddExpense;
use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Support\ExpenseCategory;
use App\MiniApps\Mailbox\Support\ExpenseInput;
use App\Shell\Mcp\RuleSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('exchange_add_expense')]
#[Description('Add a shared expense to a group the member is in; whoever paid and everyone sharing it are told. Split it equally (participant_ids), by exact amounts (shares, adding up to amount), by shares (weights) or by percent (weights in hundredths, adding up to 10000). Receipts are added on the page.')]
class ExchangeAddExpense extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->integer()->description('The group\'s id, from exchange_expense_groups.')->required(),
            ...self::fields($schema),
        ];
    }

    public function handle(Request $request, AddExpense $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $expense = $action($this->group($request->get('group'), $viewer), Arr::only($request->all(), self::NAMES), $viewer);

        return Response::structured($this->presentExpense($expense));
    }

    /** What an assistant may send: everything the page takes but the receipt file. */
    public const NAMES = ['title', 'amount', 'spent_on', 'paid_by_id', 'split_mode', 'category', 'notes', 'participant_ids', 'shares', 'weights'];

    /** @return array<string, \Illuminate\JsonSchema\Types\Type> */
    public static function fields(JsonSchema $schema, bool $partial = false): array
    {
        $person = 'A member of the group, by id from exchange_expense_group.';

        return [
            ...RuleSchema::from($schema, Arr::only(ExpenseInput::rules(), ['title', 'amount', 'spent_on', 'paid_by_id', 'split_mode', 'notes', 'participant_ids', 'participant_ids.*']), [
                'title' => 'What it was for.',
                'amount' => self::MONEY,
                'spent_on' => 'The day it was paid (YYYY-MM-DD), not after today.',
                'paid_by_id' => 'Who paid. '.$person,
                'split_mode' => 'equal, exact, shares or percent.',
                'participant_ids' => 'For equal: who shares it.',
            ], $partial),
            'category' => $schema->string()->enum(array_map(fn (ExpenseCategory $category): string => $category->value, ExpenseCategory::cases()))->nullable(),
            'shares' => $schema->array()->items($schema->object([
                'user_id' => $schema->integer()->required(),
                'amount' => $schema->integer()->min(1)->required(),
            ]))->description('For exact: what each person owes, adding up to amount. '.self::MONEY),
            'weights' => $schema->array()->items($schema->object([
                'user_id' => $schema->integer()->required(),
                'weight' => $schema->integer()->min(1)->required(),
            ]))->description('For shares: how many shares each person takes (up to '.Expense::MAX_SHARES.'). For percent: hundredths of a percent, adding up to 10000.'),
        ];
    }
}
