<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Support\EntryTypes;
use App\Shell\Mcp\RoomTool;
use App\Shell\Services\McpTools;
use App\Shell\Services\Rooms;
use App\Shell\Support\CursorList;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Pagination\Cursor;
use Illuminate\Validation\ValidationException;

/**
 * An Exchange tool belongs to one kind of entry, and goes with it when the admin turns that
 * kind off. Mail is private to its sender and recipients: every lookup starts from what the
 * member sent or received, and one they can't see reads as not there.
 */
abstract class ExchangeTool extends RoomTool
{
    protected const TYPE = '';

    protected const PER_PAGE = 20;

    public function shouldRegister(Rooms $rooms, McpTools $tools): bool
    {
        return parent::shouldRegister($rooms, $tools) && EntryTypes::on(static::TYPE);
    }

    protected function recipients(JsonSchema $schema): Type
    {
        return $schema->array()->items($schema->integer())
            ->description('Who it is for: ids of other members, from whoami\'s household. Each gets their own.')
            ->required();
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  already narrowed to the member's own sent or received
     * @param  list<string>  $searchColumns
     * @param  callable(TModel): array<string, mixed>  $present
     * @return array{items: list<array<string, mixed>>, next_cursor: string|null}
     */
    protected function page(Builder $query, string $dateColumn, array $searchColumns, ?string $q, ?string $cursor, callable $present): array
    {
        $q = trim((string) $q);

        $page = $query
            ->when($q !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($searchColumns, $q): void {
                foreach ($searchColumns as $column) {
                    $query->orWhere($column, 'ilike', CursorList::containsPattern($q));
                }
            }))
            ->orderByDesc($dateColumn)
            ->orderByDesc('id')
            ->cursorPaginate(static::PER_PAGE, cursor: $cursor !== null ? Cursor::fromEncoded($cursor) : null);

        return [
            'items' => collect($page->items())->map($present)->values()->all(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ];
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $visible
     * @return TModel
     */
    protected function find(Builder $visible, mixed $id, string $what, string $whose = 'that you sent or received'): Model
    {
        $id = filter_var($id, FILTER_VALIDATE_INT);

        return ($id === false ? null : $visible->find($id))
            ?? throw ValidationException::withMessages([$what => "There is no {$what} with that id {$whose}."]);
    }
}
