<?php

namespace App\MiniApps\Mailbox\Controllers;

use App\MiniApps\Mailbox\Actions\ExpenseLedger;
use App\MiniApps\Mailbox\Http\Resources\ExpenseResource;
use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseActivity;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\MiniApps\Mailbox\Models\ExpenseShare;
use App\MiniApps\Mailbox\Support\ExpenseBalances;
use App\MiniApps\Mailbox\Support\ExpenseCategory;
use App\MiniApps\Mailbox\Support\ExpenseExport;
use App\MiniApps\Mailbox\Support\ExpenseMath;
use App\MiniApps\Mailbox\Support\ExpenseSpending;
use App\Shell\Models\User;
use App\Shell\Services\Household;
use App\Shell\Support\FlashToast;
use App\Shell\Support\ListPage;
use App\Shell\Support\Person;
use App\Shell\Support\PersonalOrder;
use App\Shell\Support\Region;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ExpensesController
{
    private const ACTIVITY_LIMIT = 100;

    public function index(Request $request, Household $household): Response
    {
        $viewer = $request->user();

        $groups = PersonalOrder::apply(
            ExpenseGroup::query()
                ->visibleTo($viewer)
                ->with('memberRows')
                ->withExists(['expenses as has_expenses' => fn ($query) => $query->withTrashed()])
                ->orderByRaw('archived_at is not null'),
            $viewer,
            ExpenseGroup::ORDER_SCOPE,
        )->get();

        $nets = ExpenseBalances::nets($groups->modelKeys());
        $everyone = $household->members();

        return Inertia::render('MiniApps/Mailbox/Pages/Expenses/Index', [
            'groups' => $groups->map(fn (ExpenseGroup $group): array => [
                ...self::group($group),
                'can' => self::abilities($group, $nets[$group->id], (bool) $group->getAttribute('has_expenses')),
                'net' => $nets[$group->id][$viewer->id] ?? 0,
            ])->all(),
            // Minor units: positive when the viewer is owed overall. Who owes whom is on its own page.
            'overall' => array_sum(ExpenseBalances::overview($viewer)),
            'members' => $everyone->map(fn (User $member): array => Person::short($member))->all(),
        ]);
    }

    /** What stands between the viewer and each person, across every group, and settling it. */
    public function balances(Request $request, Household $household): Response
    {
        $overview = ExpenseBalances::overview($request->user());
        // Former members too: what is owed between them and the viewer can still be settled.
        $owing = $household->everyone()->whereKey(array_keys($overview))->orderBy('name')->orderBy('id')->get();

        return Inertia::render('MiniApps/Mailbox/Pages/Expenses/Balances', [
            'overall' => array_sum($overview),
            'overview' => $owing
                ->map(fn (User $member): array => ['person' => Person::short($member), 'net' => $overview[$member->id]])
                ->values()
                ->all(),
        ]);
    }

    /** One expense or repayment: what it was, who shares it, and what has happened to it. */
    public function expense(Request $request, Expense $expense, Household $household): Response
    {
        Gate::authorize('view', $expense);

        $group = $expense->group;
        $expense->load('shares', 'refunds.shares', 'refundOf');
        $named = [$expense->paid_by_id, ...$expense->shares->pluck('user_id')->all(), ...$expense->refunds->pluck('paid_by_id')->all()];
        $everyone = self::onTheBooks($group, $household, $named);
        $open = $group->archived_at === null;
        $refundable = $expense->is_settlement || $expense->isRefund() || $expense->trashed() ? [] : $expense->refundable();

        return Inertia::render('MiniApps/Mailbox/Pages/Expenses/Show', [
            'expense' => app(ExpenseResource::class)($expense),
            'deleted' => $expense->trashed(),
            'group' => ['id' => $group->id, 'name' => $group->name],
            'members' => $everyone->whereIn('id', $group->memberIds())->map(fn (User $member): array => Person::short($member))->values()->all(),
            'household' => $everyone->map(fn (User $member): array => Person::short($member))->all(),
            'categories' => ExpenseCategory::forPage(),
            'activity' => self::activity($group, $expense),
            'refund_of' => $expense->refundOf === null ? null : ['id' => $expense->refundOf->id, 'title' => $expense->refundOf->title],
            'refunds' => $expense->refunds->sortBy([['spent_on', 'asc'], ['id', 'asc']])->map(app(ExpenseResource::class))->values()->all(),
            // Minor units each person who shared it can still get back.
            'refundable' => array_map(fn (int $userId, int $amount): array => ['user_id' => $userId, 'amount' => $amount], array_keys($refundable), $refundable),
            'can' => [
                // A repayment or a refund is deleted and recorded again, never edited.
                'edit' => $open && ! $expense->trashed() && ! $expense->is_settlement && ! $expense->isRefund(),
                'delete' => $open && ! $expense->trashed(),
                'refund' => $open && array_sum($refundable) > 0,
            ],
        ]);
    }

    public function show(Request $request, ExpenseGroup $group, Household $household): Response
    {
        Gate::authorize('view', $group);

        $tab = in_array($request->query('tab'), ['activity', 'spending'], true) ? $request->query('tab') : 'expenses';
        $focus = $request->query('focus');
        $memberIds = $group->memberIds();
        $nets = ExpenseBalances::netsIn($group);
        $everyone = self::onTheBooks($group, $household, array_keys($nets));
        // General is the whole household, past and present: a former member is only offered for a
        // payment while its books still name them.
        $payable = $group->is_general ? [...$group->activeMemberIds(), ...array_keys($nets)] : $memberIds;
        $used = Expense::query()->where('group_id', $group->id)->whereNotNull('category')->distinct()->pluck('category')
            ->map(fn (ExpenseCategory $category): string => $category->value)->all();
        // A category, or "none" for the expenses with none: either way, repayments drop out.
        $category = $request->query('category');
        $category = $category === 'none' || in_array($category, $used, true) ? $category : null;
        // Whoever paid for something here, repayments included. A refund's paid_by got money back.
        $payers = Expense::query()->where('group_id', $group->id)->whereNull('refund_of_id')->distinct()->orderBy('paid_by_id')->pluck('paid_by_id')->all();
        $paidBy = $request->query('paid_by');
        $paidBy = is_string($paidBy) && ctype_digit($paidBy) && in_array((int) $paidBy, $payers, true) ? (int) $paidBy : null;
        // Every row that moves the viewer's balance: paid, shared, repaid, refunded.
        $involving = $request->query('involving') === 'me';
        $viewerId = $request->user()->id;
        // The list shows everything until a period is chosen, from the same choices as Spending.
        $dates = $tab === 'expenses' ? ExpenseSpending::period($group, $request->query('period', 'all'), $request->query('from'), $request->query('to')) : null;
        $dated = $dates !== null && $dates['period'] !== 'all';
        $expenses = Expense::query()->where('group_id', $group->id)->with('shares')
            // A refund goes with its expense's day, as Spending counts it, so a tapped category lists the same rows.
            ->when($dated, fn ($query) => $query->whereRaw(ExpenseSpending::DAY.' between ? and ?', [$dates['from'], $dates['to']]))
            ->when($category === 'none', fn ($query) => $query->whereNull('category')->where('is_settlement', false))
            ->when($category !== null && $category !== 'none', fn ($query) => $query->where('category', $category))
            ->when($paidBy !== null, fn ($query) => $query->where('paid_by_id', $paidBy)->whereNull('refund_of_id'))
            ->when($involving, fn ($query) => $query->where(fn ($query) => $query->where('paid_by_id', $viewerId)
                // A refund's shares are negative; only a zero share leaves someone out.
                ->orWhereHas('shares', fn ($share) => $share->where('user_id', $viewerId)->where('amount', '<>', 0))));

        return Inertia::render('MiniApps/Mailbox/Pages/Expenses/Group', [
            ...ListPage::make($request, $expenses, [
                ...ListPage::chronological('spent_on'),
                'largest' => [['amount', 'desc'], ['id', 'desc']],
                'smallest' => [['amount', 'asc'], ['id', 'asc']],
            ])
                ->searchable(['title', 'notes'])
                ->props('expenses', 50, fn (Expense $expense): array => app(ExpenseResource::class)($expense)),
            'categories' => ExpenseCategory::forPage(),
            'used_categories' => $used,
            'category' => $category,
            'payers' => $payers,
            'paid_by' => $paidBy,
            'involving' => $involving,
            'group' => [
                ...self::group($group),
                'can' => self::abilities($group, $nets, $group->expenses()->withTrashed()->exists()),
            ],
            'members' => $everyone->whereIn('id', $payable)->map(fn (User $member): array => Person::short($member))->values()->all(),
            'household' => $everyone->map(fn (User $member): array => Person::short($member))->all(),
            'nets' => array_map(
                fn (int $userId): array => ['user_id' => $userId, 'net' => $nets[$userId] ?? 0],
                array_values(array_unique([...$memberIds, ...array_keys($nets)])),
            ),
            'totals' => self::totals($group, $request->user()),
            'suggestions' => array_map(
                fn (array $payment): array => ['from_id' => $payment['from'], 'to_id' => $payment['to'], 'amount' => $payment['amount']],
                ExpenseMath::simplify($nets),
            ),
            'tab' => $tab,
            'activity' => $tab === 'activity' ? self::activity($group) : null,
            'dates' => $dates,
            'spending' => $tab === 'spending' ? ExpenseSpending::for($group, $request->user(), $request->query('period'), $request->query('from'), $request->query('to'), $request->query('whose')) : null,
            'focus' => is_string($focus) && ctype_digit($focus) ? (int) $focus : null,
        ]);
    }

    public function export(ExpenseGroup $group, Household $household): StreamedResponse
    {
        Gate::authorize('view', $group);

        $named = Expense::query()->where('group_id', $group->id)->distinct()->pluck('paid_by_id')
            ->merge(ExpenseShare::query()->whereIn('expense_id', Expense::query()->where('group_id', $group->id)->select('id'))->distinct()->pluck('user_id'))
            ->all();
        $people = self::onTheBooks($group, $household, $named)->whereIn('id', [...$group->memberIds(), ...$named])->values();
        $export = new ExpenseExport($group, $people, $household);
        $name = (Str::slug($group->name) ?: 'group').'-expenses-'.Region::today()->toDateString().'.csv';

        return response()->streamDownload(function () use ($export): void {
            $out = fopen('php://output', 'w');

            foreach ($export->rows() as $row) {
                fputcsv($out, $row, escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request, ExpenseGroup $group, ExpenseLedger $ledger): RedirectResponse
    {
        Gate::authorize('view', $group);

        $input = self::input($request);
        $input['receipt_key'] = self::storeReceipt($request);

        try {
            $ledger->create($group, $request->user(), $input);
        } catch (Throwable $e) {
            self::deleteReceipt($input['receipt_key']);

            throw $e;
        }

        FlashToast::success('Expense added.');

        return redirect()->back();
    }

    public function update(Request $request, Expense $expense, ExpenseLedger $ledger): RedirectResponse
    {
        Gate::authorize('update', $expense);

        $input = self::input($request);
        $input['receipt_key'] = self::storeReceipt($request);
        $before = $expense->receipt_key;

        try {
            $ledger->update($expense, $request->user(), $input);
        } catch (Throwable $e) {
            self::deleteReceipt($input['receipt_key']);

            throw $e;
        }

        // After the commit: a replaced or removed receipt's file is no longer anyone's.
        if ($before !== null && $before !== $expense->fresh()?->receipt_key) {
            self::deleteReceipt($before);
        }

        FlashToast::success('Expense updated.');

        return redirect()->back();
    }

    public function destroy(Request $request, Expense $expense, ExpenseLedger $ledger): RedirectResponse
    {
        Gate::authorize('update', $expense);

        $ledger->delete($expense, $request->user());

        FlashToast::success($expense->is_settlement ? 'Payment deleted.' : 'Expense deleted.');

        // Deleted from its own page, which has nothing left to show.
        return redirect()->route('apps.our-exchange.expenses.groups.show', $expense->group_id);
    }

    public function restore(Request $request, Expense $expense, ExpenseLedger $ledger): RedirectResponse
    {
        Gate::authorize('update', $expense);

        $ledger->restore($expense, $request->user());

        FlashToast::success($expense->is_settlement ? 'Payment restored.' : 'Expense restored.');

        return redirect()->back();
    }

    public function refund(Request $request, Expense $expense, ExpenseLedger $ledger): RedirectResponse
    {
        Gate::authorize('view', $expense);

        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:'.Expense::MAX_AMOUNT],
            'received_by_id' => ['required', 'integer'],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Region::today()->toDateString()],
            'notes' => ['nullable', 'string', 'max:'.Expense::NOTES_MAX],
            'user_ids' => ['nullable', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'distinct'],
        ]);

        $ledger->refund($expense, $request->user(), [
            'amount' => (int) $data['amount'],
            'received_by_id' => (int) $data['received_by_id'],
            'spent_on' => $data['spent_on'],
            'notes' => $data['notes'] ?? null,
            'user_ids' => isset($data['user_ids']) ? array_map(intval(...), $data['user_ids']) : null,
        ]);

        FlashToast::success('Refund added.');

        return redirect()->back();
    }

    public function settle(Request $request, ExpenseGroup $group, ExpenseLedger $ledger): RedirectResponse
    {
        Gate::authorize('view', $group);

        $data = $request->validate([
            'from_id' => ['required', 'integer'],
            'to_id' => ['required', 'integer', 'different:from_id'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.Expense::MAX_AMOUNT],
            'notes' => ['nullable', 'string', 'max:'.Expense::NOTES_MAX],
        ]);

        $ledger->settle($group, $request->user(), (int) $data['from_id'], (int) $data['to_id'], (int) $data['amount'], $data['notes'] ?? null);

        FlashToast::success('Payment recorded.');

        return redirect()->back();
    }

    public function settleWith(Request $request, User $user, ExpenseLedger $ledger): RedirectResponse
    {
        $data = $request->validate(['expected_net' => ['required', 'integer']]);

        $ledger->settleWith($request->user(), $user, (int) $data['expected_net']);

        FlashToast::success('Settled up.');

        return redirect()->back();
    }

    /**
     * @param  array<int, int>  $nets
     * @return array{write: bool, manage: bool, archive: bool, delete: bool}
     */
    private static function abilities(ExpenseGroup $group, array $nets, bool $hasExpenses): array
    {
        $manage = ! $group->is_general;

        return [
            'write' => $group->archived_at === null,
            'manage' => $manage,
            'archive' => $manage && $group->archived_at === null && array_filter($nets) === [],
            'delete' => $manage && ! $hasExpenses,
        ];
    }

    /**
     * Current members, and any former member the group's books still name.
     *
     * @param  list<int>  $named
     * @return Collection<int, User>
     */
    private static function onTheBooks(ExpenseGroup $group, Household $household, array $named): Collection
    {
        $onTheBooks = [...$group->memberIds(), ...$named];

        return $household->everyone()->orderBy('name')->orderBy('id')->get()
            ->filter(fn (User $person): bool => ! $person->isFormer() || in_array($person->id, $onTheBooks, true))
            ->values();
    }

    /** @return array{id: int, name: string, is_general: bool, archived: bool, member_ids: list<int>} */
    private static function group(ExpenseGroup $group): array
    {
        return [
            'id' => $group->id,
            'name' => $group->name,
            'is_general' => $group->is_general,
            'archived' => $group->archived_at !== null,
            // General is everyone in the household now; a custom group still lists a former member
            // in it, so the group sheet keeps them when the group is edited.
            'member_ids' => $group->is_general ? $group->activeMemberIds() : $group->memberIds(),
        ];
    }

    /**
     * shortcut: the newest ACTIVITY_LIMIT rows with no paging; give it a cursor when a group
     * outgrows that.
     *
     * @return list<array<string, mixed>>
     */
    private static function activity(ExpenseGroup $group, ?Expense $only = null): array
    {
        // Only the latest deletion of an expense that is still deleted offers to restore it.
        $restorable = $group->archived_at !== null ? [] : ExpenseActivity::query()
            ->where('group_id', $group->id)
            ->where('action', 'expense.deleted')
            ->whereIn('expense_id', Expense::onlyTrashed()->where('group_id', $group->id)->select('id'))
            ->groupBy('expense_id')
            ->selectRaw('max(id) as id')
            ->toBase()
            ->pluck('id')
            ->all();

        return ExpenseActivity::query()
            ->where('group_id', $group->id)
            ->when($only !== null, fn ($query) => $query->where('expense_id', $only?->id))
            ->with('actor')
            ->latest('id')
            ->limit(self::ACTIVITY_LIMIT)
            ->get()
            ->map(fn (ExpenseActivity $row): array => [
                'id' => $row->id,
                'action' => $row->action,
                'actor' => Person::short($row->actor),
                'expense_id' => $row->expense_id,
                'data' => $row->data,
                'at' => $row->created_at->toIso8601String(),
                'can_restore' => in_array($row->id, $restorable, true),
            ])
            ->all();
    }

    /**
     * What the group has spent, and the viewer's part of it: repayments move money, they don't spend it.
     *
     * @return array{spent: int, yours: int}
     */
    private static function totals(ExpenseGroup $group, User $viewer): array
    {
        $spent = Expense::query()->where('group_id', $group->id)->where('is_settlement', false);

        return [
            'spent' => (int) $spent->clone()->sum('amount'),
            'yours' => (int) ExpenseShare::query()
                ->where('user_id', $viewer->id)
                ->whereIn('expense_id', $spent->clone()->select('id'))
                ->sum('amount'),
        ];
    }

    /** @return array{title: string, amount: int, spent_on: string, paid_by_id: int, split_mode: string, category: string|null, notes: string|null, participant_ids: list<int>, shares: array<int, int>, weights: array<int, int>, receipt_key: string|null, remove_receipt: bool} */
    private static function input(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.Expense::MAX_AMOUNT],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Region::today()->toDateString()],
            'paid_by_id' => ['required', 'integer'],
            'split_mode' => ['required', Rule::in([Expense::SPLIT_EQUAL, Expense::SPLIT_EXACT, ...Expense::WEIGHTED])],
            'category' => ['nullable', Rule::enum(ExpenseCategory::class)],
            'notes' => ['nullable', 'string', 'max:'.Expense::NOTES_MAX],
            'receipt' => ['nullable', 'file', 'mimes:'.implode(',', Expense::RECEIPT_TYPES), 'max:'.Expense::RECEIPT_MAX_KB],
            'remove_receipt' => ['sometimes', 'boolean'],
            'participant_ids' => ['required_if:split_mode,'.Expense::SPLIT_EQUAL, 'nullable', 'array', 'min:1'],
            'participant_ids.*' => ['integer', 'distinct'],
            'shares' => ['required_if:split_mode,'.Expense::SPLIT_EXACT, 'nullable', 'array', 'min:1'],
            'shares.*.user_id' => ['required', 'integer', 'distinct'],
            'shares.*.amount' => ['required', 'integer', 'min:1', 'max:'.Expense::MAX_AMOUNT],
            'weights' => ['required_if:split_mode,'.implode(',', Expense::WEIGHTED), 'nullable', 'array', 'min:1'],
            'weights.*.user_id' => ['required', 'integer', 'distinct'],
            'weights.*.weight' => ['required', 'integer', 'min:1', 'max:'.($request->input('split_mode') === Expense::SPLIT_PERCENT ? Expense::WHOLE_PERCENT : Expense::MAX_SHARES)],
        ], [
            'spent_on.before_or_equal' => 'The date can\'t be in the future.',
            'participant_ids.required_if' => 'Choose who shares it.',
            'shares.required_if' => 'Enter what each person owes.',
            'weights.required_if' => 'Give at least one person a share.',
            'receipt.mimes' => 'Choose a photo (JPEG, PNG or WebP) or a PDF.',
            'receipt.max' => 'That file is too big. Keep receipts under 10 MB.',
        ]);

        $exact = $data['split_mode'] === Expense::SPLIT_EXACT;
        $shares = $exact ? array_map(intval(...), array_column($data['shares'], 'amount', 'user_id')) : [];

        if ($exact && array_sum($shares) !== (int) $data['amount']) {
            ExpenseLedger::refuse('shares', 'The amounts must add up to the total.');
        }

        $weighted = in_array($data['split_mode'], Expense::WEIGHTED, true);
        $weights = $weighted ? array_map(intval(...), array_column($data['weights'], 'weight', 'user_id')) : [];
        ksort($weights);

        if ($data['split_mode'] === Expense::SPLIT_PERCENT && array_sum($weights) !== Expense::WHOLE_PERCENT) {
            ExpenseLedger::refuse('weights', 'The percentages must add up to 100%.');
        }

        return [
            'title' => $data['title'],
            'amount' => (int) $data['amount'],
            'spent_on' => $data['spent_on'],
            'paid_by_id' => (int) $data['paid_by_id'],
            'split_mode' => $data['split_mode'],
            'category' => $data['category'] ?? null,
            'notes' => $data['notes'] ?? null,
            'participant_ids' => $data['split_mode'] === Expense::SPLIT_EQUAL ? array_values(array_map(intval(...), $data['participant_ids'])) : [],
            'shares' => $shares,
            'weights' => $weights,
            'receipt_key' => null,
            'remove_receipt' => (bool) ($data['remove_receipt'] ?? false),
        ];
    }

    /** The uploaded receipt, stored under a name of the server's choosing; null when none came. */
    private static function storeReceipt(Request $request): ?string
    {
        $file = $request->file('receipt');

        if (! $file instanceof UploadedFile) {
            return null;
        }

        $key = $file->storeAs(Expense::RECEIPT_DIRECTORY, Str::uuid7().'.'.strtolower($file->extension()), config('shell.media_disk'));

        return $key === false ? throw new \RuntimeException('The receipt could not be stored.') : $key;
    }

    private static function deleteReceipt(?string $key): void
    {
        if ($key !== null) {
            Storage::disk(config('shell.media_disk'))->delete($key);
        }
    }
}
