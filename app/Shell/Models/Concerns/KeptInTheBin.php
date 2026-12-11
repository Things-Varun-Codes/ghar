<?php

namespace App\Shell\Models\Concerns;

use App\Shell\Services\Bin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Deleting moves a row to the bin, where an admin can restore it (Admin → Bin) for
 * Bin::DAYS days; `model:prune` then removes it for good. Prunable, not MassPrunable: the
 * per-row force delete fires the model's own forceDeleting hooks (stored files).
 */
trait KeptInTheBin
{
    use Prunable;
    use SoftDeletes;

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return static::onlyTrashed()->where('deleted_at', '<', now()->subDays(Bin::DAYS));
    }
}
