<?php

namespace App\MiniApps\Mailbox\Models;

use App\MiniApps\Mailbox\Support\ExpenseCategory;
use App\Shell\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * One thing paid for, one repayment (is_settlement: paid_by paid, the single share received), or
 * money that came back for an expense (refund_of_id: paid_by received it; the amount and shares
 * are negative, so every sum over expenses already takes it off). `amount` and every share are
 * whole minor units; the shares always add up to the amount.
 *
 * @property int $id
 * @property int $group_id
 * @property int $paid_by_id
 * @property int $created_by_id
 * @property int|null $updated_by_id
 * @property string $title
 * @property int $amount
 * @property CarbonImmutable $spent_on
 * @property string $split_mode
 * @property ExpenseCategory|null $category
 * @property string|null $notes
 * @property string|null $receipt_key Object key on the media disk; set by the server only, never from input
 * @property bool $is_settlement
 * @property int|null $refund_of_id
 * @property CarbonImmutable|null $deleted_at
 * @property int|null $deleted_by_id
 * @property CarbonImmutable $created_at
 * @property-read ExpenseGroup $group
 * @property-read Collection<int, ExpenseShare> $shares
 * @property-read Expense|null $refundOf
 * @property-read Collection<int, Expense> $refunds
 */
#[Fillable(['title', 'amount', 'spent_on', 'split_mode', 'paid_by_id', 'category', 'notes'])]
class Expense extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const SPLIT_EQUAL = 'equal';

    public const SPLIT_EXACT = 'exact';

    /** Weighted: each person's weight is a number of shares, up to MAX_SHARES. */
    public const SPLIT_SHARES = 'shares';

    /** Weighted: each weight is hundredths of a percent, and they add up to 10000. */
    public const SPLIT_PERCENT = 'percent';

    public const WEIGHTED = [self::SPLIT_SHARES, self::SPLIT_PERCENT];

    public const MAX_SHARES = 1000;

    public const WHOLE_PERCENT = 10_000;

    /** 999,999,999.99 in a two-decimal currency: far below what a JavaScript number holds exactly. */
    public const MAX_AMOUNT = 99_999_999_999;

    public const NOTES_MAX = 1000;

    /** Kilobytes. A phone photo of a long receipt fits well under it. */
    public const RECEIPT_MAX_KB = 10_240;

    /** Pictures every browser shows, and PDFs. Never SVG or HTML: they could run script. */
    public const RECEIPT_TYPES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    public const RECEIPT_DIRECTORY = 'expense-receipts';

    protected $table = 'mailbox_expenses';

    protected static function newFactory(): ExpenseFactory
    {
        return ExpenseFactory::new();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'spent_on' => 'immutable_date',
            'is_settlement' => 'boolean',
            'category' => ExpenseCategory::class,
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ExpenseGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ExpenseGroup::class, 'group_id');
    }

    /** @return BelongsTo<Expense, $this> */
    public function refundOf(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'refund_of_id');
    }

    /** @return HasMany<Expense, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Expense::class, 'refund_of_id');
    }

    public function isRefund(): bool
    {
        return $this->refund_of_id !== null;
    }

    /**
     * What each person can still get back: their share less what live refunds have returned.
     *
     * @return array<int, int> user id => minor units, in id order
     */
    public function refundable(): array
    {
        $back = ExpenseShare::query()
            ->whereIn('expense_id', $this->refunds()->select('id'))
            ->groupBy('user_id')
            ->selectRaw('user_id, -sum(amount)::bigint as back')
            ->pluck('back', 'user_id');

        $left = [];
        foreach ($this->shareMap() as $userId => $share) {
            $left[$userId] = $share - (int) ($back[$userId] ?? 0);
        }

        return $left;
    }

    /** @return HasMany<ExpenseShare, $this> */
    public function shares(): HasMany
    {
        return $this->hasMany(ExpenseShare::class, 'expense_id')->orderBy('user_id');
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        return $query->whereIn($this->qualifyColumn('group_id'), ExpenseGroup::query()->visibleTo($viewer)->select('id'));
    }

    /** @return array<int, int> user id => share, in id order */
    public function shareMap(): array
    {
        return $this->shares()->pluck('amount', 'user_id')->map(intval(...))->all();
    }

    /** @return array<int, int> user id => weight, in id order; empty unless the split is weighted */
    public function weightMap(): array
    {
        return $this->shares()->whereNotNull('weight')->pluck('weight', 'user_id')->map(intval(...))->all();
    }

    /**
     * Replaces the shares. They have a two-column key, so they are written as plain rows.
     *
     * @param  array<int, int>  $shares  user id => share
     * @param  array<int, int>  $weights  user id => weight, for a weighted split
     */
    public function writeShares(array $shares, array $weights = []): void
    {
        $rows = DB::table('mailbox_expense_shares');
        $rows->clone()->where('expense_id', $this->id)->delete();

        $rows->insert(array_map(
            fn (int $userId, int $amount): array => ['expense_id' => $this->id, 'user_id' => $userId, 'amount' => $amount, 'weight' => $weights[$userId] ?? null],
            array_keys($shares),
            $shares,
        ));
    }
}
