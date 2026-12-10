<?php

namespace App\MiniApps\Corner\Actions;

use App\MiniApps\Corner\Models\CornerList;
use App\MiniApps\Corner\Support\ListRules;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;

class UpdateList
{
    public function __construct(private readonly SwitchDoneMode $switchDoneMode) {}

    /** @param  array<string, mixed>  $input */
    public function __invoke(CornerList $list, array $input, User $actor): CornerList
    {
        Gate::forUser($actor)->authorize('update', $list);
        $data = ListRules::validate($input);

        if (array_key_exists('done_per_person', $data)) {
            ($this->switchDoneMode)($list, (bool) $data['done_per_person']);
            unset($data['done_per_person']);
        }

        $list->update($data);

        return $list;
    }
}
