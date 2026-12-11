<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\ExpenseActivity;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\Shell\Models\User;
use App\Shell\Services\Household;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Anyone may start a group; they are always in it. */
class CreateExpenseGroup
{
    public function __construct(private readonly Household $household) {}

    /** @param  array<string, mixed>  $input */
    public function __invoke(array $input, User $creator): ExpenseGroup
    {
        $data = Validator::make($input, ['name' => ['required', 'string', 'max:60'], ...self::memberRules('required', $this->household)])->validate();

        return DB::transaction(function () use ($data, $creator): ExpenseGroup {
            $memberIds = self::ids([...$data['member_ids'], $creator->id]);

            $group = new ExpenseGroup(['name' => $data['name']]);
            $group->created_by_id = $creator->id;
            $group->save();
            $group->memberRows()->attach($memberIds);

            ExpenseActivity::log($group->id, $creator, 'group.created', data: ['name' => $group->name, 'member_ids' => $memberIds]);

            return $group;
        });
    }

    /**
     * Anyone in the household, plus whoever is already in the group: a former member stays in
     * it until they're taken out, but can't be put back.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function memberRules(string $presence, Household $household, ?ExpenseGroup $group = null): array
    {
        return [
            'member_ids' => [$presence, 'array', 'min:1'],
            'member_ids.*' => ['integer', 'distinct', Rule::in([...$household->query()->pluck('id')->all(), ...($group?->memberIds() ?? [])])],
        ];
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    public static function ids(array $ids): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $ids)));
        sort($ids);

        return $ids;
    }
}
