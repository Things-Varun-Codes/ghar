<?php

namespace App\MiniApps\History\Mcp;

use App\MiniApps\History\Models\Event;
use App\Shell\Support\CursorList;
use App\Shell\Support\Person;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('history_moments')]
#[Description('The household\'s moments in Our History, newest first, 20 at a time: a short line each. Narrow by dates or words; pass next_cursor back as cursor for more. history_moment has the whole of one.')]
#[IsReadOnly]
class HistoryMoments extends HistoryTool
{
    private const PER_PAGE = 20;

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->format('date')->description('Only moments on or after this day (YYYY-MM-DD).'),
            'to' => $schema->string()->format('date')->description('Only moments on or before this day (YYYY-MM-DD).'),
            'q' => $schema->string()->description('Words to find in a title, story or place.'),
            'order' => $schema->string()->enum(['newest-first', 'oldest-first'])->description('Defaults to newest-first.'),
            'cursor' => $schema->string()->description('next_cursor from the previous page.'),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $input = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:200'],
            'order' => ['nullable', Rule::in(['newest-first', 'oldest-first'])],
            'cursor' => ['nullable', 'string'],
        ]);
        $direction = ($input['order'] ?? null) === 'oldest-first' ? 'asc' : 'desc';
        $q = trim($input['q'] ?? '');

        $page = Event::query()
            ->with(['creator', 'birthdayOf', 'media'])
            ->withCount('comments')
            ->when($input['from'] ?? null, fn ($query, $from) => $query->whereDate('occurred_on', '>=', $from))
            ->when($input['to'] ?? null, fn ($query, $to) => $query->whereDate('occurred_on', '<=', $to))
            ->when($q !== '', fn ($query) => $query->where(function ($query) use ($q): void {
                foreach (['title', 'body_html', 'location_name', 'location_freetext'] as $column) {
                    $query->orWhere($column, 'ilike', CursorList::containsPattern($q));
                }
            }))
            // The same keyset as the timeline: occurred_on and created_at aren't unique.
            ->orderBy('occurred_on', $direction)
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction)
            ->cursorPaginate(self::PER_PAGE, cursor: isset($input['cursor']) ? Cursor::fromEncoded($input['cursor']) : null);

        return Response::structured([
            'moments' => collect($page->items())->map(fn (Event $event): array => [
                'id' => $event->id,
                'date' => $event->occurred_on->format('Y-m-d'),
                'title' => $event->title,
                'place' => $event->location_name ?? $event->location_freetext,
                'story' => Str::limit(Str::squish(html_entity_decode(strip_tags((string) $event->body_html))), 200),
                'creator' => $event->creator !== null ? Person::short($event->creator) : null,
                'birthday_of' => $event->birthdayOf !== null ? Person::short($event->birthdayOf) : null,
                'photos' => $event->media->where('collection_name', 'photos')->count(),
                'videos' => $event->media->where('collection_name', 'videos')->count(),
                'comments' => $event->comments_count,
            ])->values()->all(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }
}
