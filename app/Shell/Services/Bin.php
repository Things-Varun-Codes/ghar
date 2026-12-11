<?php

namespace App\Shell\Services;

use App\Shell\Support\Region;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What rooms have deleted and an admin may restore (Admin → Bin). A room registers each
 * kind it keeps in the bin from its provider's boot(); `describe` is all the admin sees, so
 * for private things it names the people, never the contents.
 */
class Bin
{
    public const DAYS = 30;

    /**
     * @var array<string, array{label: string, model: class-string<Model>, describe: Closure(Model): string, scope: ?Closure(Builder<Model>): mixed, restore: ?Closure(Model): void}>
     */
    private array $kinds = [];

    /**
     * @param  class-string<Model>  $model  a model using KeptInTheBin
     * @param  Closure(Model): string  $describe
     * @param  (Closure(Builder<Model>): mixed)|null  $scope  narrows the binned rows: eager loads, or leaves out rows that come back with another
     * @param  (Closure(Model): void)|null  $restore  defaults to the model's restore()
     */
    public function register(string $kind, string $label, string $model, Closure $describe, ?Closure $scope = null, ?Closure $restore = null): void
    {
        $this->kinds[$kind] = compact('label', 'model', 'describe', 'scope', 'restore');
    }

    /** @return list<array{kind: string, id: int, label: string, description: string, deleted_at: string, gone_on: string}> */
    public function entries(): array
    {
        $entries = [];

        foreach ($this->kinds as $kind => $entry) {
            foreach ($this->trashed($kind)->get() as $row) {
                /** @var Carbon $deletedAt */
                $deletedAt = $row->getAttribute('deleted_at');
                $entries[] = [
                    'kind' => $kind,
                    'id' => (int) $row->getKey(),
                    'label' => $entry['label'],
                    'description' => ($entry['describe'])($row),
                    'deleted_at' => $deletedAt->toIso8601String(),
                    'gone_on' => $deletedAt->copy()->setTimezone(Region::timezone())->addDays(self::DAYS)->toDateString(),
                ];
            }
        }

        usort($entries, fn (array $a, array $b): int => strcmp($b['deleted_at'], $a['deleted_at']));

        return $entries;
    }

    /** @return list<class-string<Model>> */
    public function models(): array
    {
        return array_values(array_unique(array_column($this->kinds, 'model')));
    }

    /** Whether there was such a row to restore. */
    public function restore(string $kind, int $id): bool
    {
        if (! isset($this->kinds[$kind])) {
            return false;
        }

        return DB::transaction(function () use ($kind, $id): bool {
            $row = $this->trashed($kind)->whereKey($id)->lockForUpdate()->first();

            if ($row === null) {
                return false;
            }

            $restore = $this->kinds[$kind]['restore'] ?? fn (Model $model) => $model->forceFill(['deleted_at' => null])->save();
            $restore($row);

            return true;
        });
    }

    /** @return Builder<Model> */
    private function trashed(string $kind): Builder
    {
        $entry = $this->kinds[$kind];
        $query = $entry['model']::query()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->whereNotNull('deleted_at');

        if ($entry['scope'] !== null) {
            ($entry['scope'])($query);
        }

        return $query->latest('deleted_at');
    }
}
