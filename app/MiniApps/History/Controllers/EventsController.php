<?php

namespace App\MiniApps\History\Controllers;

use App\MiniApps\History\Actions\CreateEvent;
use App\MiniApps\History\Actions\DeleteEvent;
use App\MiniApps\History\Actions\UpdateEvent;
use App\MiniApps\History\Http\Resources\EventResource;
use App\MiniApps\History\Models\Event;
use App\MiniApps\History\Support\LinkedThings;
use App\MiniApps\History\Support\MemberBirthdays;
use App\MiniApps\History\Support\OnThisDay;
use App\MiniApps\History\Support\PollIds;
use App\MiniApps\History\Support\RequestedMoment;
use App\Shell\Models\User;
use App\Shell\Support\CursorPayload;
use App\Shell\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $events = function () use ($direction, $viewer) {
            $events = Event::query()
                ->forResource()
                ->orderBy('occurred_on', $direction)
                ->orderBy('created_at', $direction)
                ->orderBy('id', $direction)
                ->cursorPaginate(20)
                ->withQueryString();
            $links = LinkedThings::forEvents($events->items());

            return Inertia::scroll(
                CursorPayload::make($events, fn (Event $event) => app(EventResource::class)($event, $viewer, $links[$event->id] ?? [])),
                'data',
                ScrollMetadata::fromPaginator($events),
            );
        };

        ListPage::startOverUnlessLoadingMore($request, 'events');

        // Closures, so a partial reload (load-more, polling, opening a moment in the sheet, reacting)
        // works out only what it asked for.
        // yearCounts gives each YearBanner its true total, rather than what has scrolled in so
        // far.
        return Inertia::render('MiniApps/History/Pages/Timeline', [
            'events' => $events,
            'order' => $orderLabel,
            'eventsCount' => fn () => Event::query()->count(),
            'lastEventOccurredOn' => fn () => Event::query()->max('occurred_on'),
            'yearCounts' => fn () => Event::countByYear(Event::query()),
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

    public function store(Request $request, CreateEvent $action): RedirectResponse
    {
        $event = $action($request->all(), $request->user());

        // The client needs the new id to drain uploads staged before the save.
        Inertia::flash('created_event_id', $event->id);

        // Back to the page it was added from: leaving it would drop the photos it has yet to upload.
        return redirect()->back(fallback: route('apps.our-history.timeline'));
    }

    public function update(Event $event, Request $request, UpdateEvent $action): RedirectResponse
    {
        $action($event, $request->all(), $request->user());

        return redirect()->route('apps.our-history.timeline');
    }

    public function destroy(Event $event, Request $request, DeleteEvent $action): RedirectResponse
    {
        $action($event, $request->user());

        return redirect()->route('apps.our-history.timeline');
    }
}
