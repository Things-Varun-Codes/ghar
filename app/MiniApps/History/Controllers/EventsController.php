<?php

namespace App\MiniApps\History\Controllers;

use App\MiniApps\History\Actions\CreateEvent;
use App\MiniApps\History\Actions\DeleteEvent;
use App\MiniApps\History\Actions\UpdateEvent;
use App\MiniApps\History\Http\Requests\StoreEventRequest;
use App\MiniApps\History\Http\Requests\UpdateEventRequest;
use App\MiniApps\History\Http\Resources\EventResource;
use App\MiniApps\History\Models\Event;
use App\MiniApps\History\Providers\HistoryServiceProvider;
use App\MiniApps\History\Support\LinkedThings;
use App\MiniApps\History\Support\MemberBirthdays;
use App\MiniApps\History\Support\OnThisDay;
use App\MiniApps\History\Support\PollIds;
use App\MiniApps\History\Support\RequestedMoment;
use App\Shell\Models\User;
use App\Shell\Services\PushDispatcher;
use App\Shell\Support\CursorPayload;
use App\Shell\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\ScrollMetadata;

class EventsController
{
    public function index(Request $request): Response
    {
        $direction = $request->query('order') === 'oldest-first' ? 'asc' : 'desc';
        $orderLabel = $direction === 'asc' ? 'oldest-first' : 'newest-first';

        // The id tiebreaker makes the keyset a stable total order; occurred_on and created_at
        // aren't unique.
        $viewer = $request->user();
        $events = Event::query()
            ->forResource()
            ->orderBy('occurred_on', $direction)
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction)
            ->cursorPaginate(20)
            ->withQueryString();

        $links = LinkedThings::forEvents($events->items());

        ListPage::startOverUnlessLoadingMore($request, 'events');

        // yearCounts gives each YearBanner its true total, rather than what has scrolled in so
        // far.
        return Inertia::render('MiniApps/History/Pages/Timeline', [
            'events' => Inertia::scroll(
                CursorPayload::make($events, fn (Event $event) => app(EventResource::class)($event, $viewer, $links[$event->id] ?? [])),
                'data',
                ScrollMetadata::fromPaginator($events),
            ),
            'order' => $orderLabel,
            'eventsCount' => Event::query()->count(),
            'lastEventOccurredOn' => Event::query()->max('occurred_on'),
            'yearCounts' => Event::query()
                ->toBase()
                ->pluck('occurred_on')
                ->groupBy(fn (string $date) => (int) substr($date, 0, 4))
                ->map->count(),
            // Closures, so the load-more, polling and sheet partial reloads skip them.
            'onThisDay' => fn () => self::onThisDay($viewer),
            'birthdays' => fn () => MemberBirthdays::forForm(),
            'moment' => fn () => RequestedMoment::from($request),
            // Only when the photo poll asks: the moments it names, fresh.
            'converting' => Inertia::optional(fn () => self::converting($request, $viewer)),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private static function converting(Request $request, ?User $viewer): array
    {
        $events = Event::query()->forResource()->whereKey(PollIds::from($request))->get();
        $links = LinkedThings::forEvents($events);

        return $events
            ->map(fn (Event $event) => app(EventResource::class)($event, $viewer, $links[$event->id] ?? []))
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private static function onThisDay(?User $viewer): array
    {
        $events = OnThisDay::query()->forResource()->get();
        $links = LinkedThings::forEvents($events);

        return $events
            ->map(fn (Event $event) => app(EventResource::class)($event, $viewer, $links[$event->id] ?? []))
            ->values()
            ->all();
    }

    public function store(StoreEventRequest $request, CreateEvent $action): RedirectResponse
    {
        $event = $action($request, $request->user());

        $actor = $request->user();
        $firstName = $actor->firstName();
        app(PushDispatcher::class)->toHousehold(
            $actor,
            HistoryServiceProvider::SLUG,
            HistoryServiceProvider::SLUG,
            "{$firstName} added a moment: ".($event->title ?? 'untitled'),
            RequestedMoment::url($event->id),
        );

        // The client needs the new id to drain uploads staged before the save.
        Inertia::flash('created_event_id', $event->id);

        // Back to the page it was added from: leaving it would drop the photos it has yet to upload.
        return redirect()->back(fallback: route('apps.our-history.timeline'));
    }

    public function update(Event $event, UpdateEventRequest $request, UpdateEvent $action): RedirectResponse
    {
        Gate::authorize('update', $event);

        $action($event, $request, $request->user());

        return redirect()->route('apps.our-history.timeline');
    }

    public function destroy(Event $event, Request $request, DeleteEvent $action): RedirectResponse
    {
        Gate::authorize('delete', $event);

        $action($event, $request->user());

        return redirect()->route('apps.our-history.timeline');
    }
}
