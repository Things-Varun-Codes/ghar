<?php

namespace App\MiniApps\History\Controllers;

use App\MiniApps\History\Http\Resources\EventResource;
use App\MiniApps\History\Models\Event;
use App\MiniApps\History\Support\LinkedThings;
use App\MiniApps\History\Support\MemberBirthdays;
use App\MiniApps\History\Support\OnThisDay;
use App\MiniApps\History\Support\RequestedMoment;
use App\MiniApps\History\Support\VideoPosterResolver;
use App\Shell\Support\Region;
use App\Shell\Support\SignedUrls;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class CalendarController
{
    public function __construct(private SignedUrls $signedUrls) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $availableYears = array_keys(Event::countByYear(Event::query()));

        // The most recent year with events, not the current one, which is often empty for a
        // backfilled history.
        $year = $request->query('year')
            ? (int) $request->query('year')
            : ($availableYears[0] ?? Region::today()->year);

        // A whole year at once, so only what a day shows: the sheet fetches the full moment
        // through `moment` when one is opened.
        $events = fn (): array => $this->present(Event::query()
            ->with('media')
            ->whereYear('occurred_on', $year)
            ->orderBy('occurred_on')
            ->orderBy('created_at')
            ->get(['id', 'occurred_on', 'title', 'location_name']));

        // Closures, so opening a moment (`only: ['moment']`) works out nothing else.
        return Inertia::render('MiniApps/History/Pages/Calendar', [
            'events' => $events,
            'onThisDay' => function () use ($user): array {
                $onThisDay = OnThisDay::query()->forResource()->get();
                $links = LinkedThings::forEvents($onThisDay);

                return $onThisDay
                    ->map(fn (Event $event) => app(EventResource::class)($event, $user, $links[$event->id] ?? []))
                    ->values()
                    ->all();
            },
            'year' => $year,
            'availableYears' => $availableYears,
            'birthdays' => fn () => MemberBirthdays::forForm(),
            'moment' => fn () => RequestedMoment::from($request),
        ]);
    }

    /**
     * @param  Collection<int, Event>  $events  with their media loaded
     * @return list<array{id: int, date: string, date_label: string, title: string|null, location_name: string|null, thumb: string|null, media_count: int}>
     */
    private function present(Collection $events): array
    {
        $thumbs = $this->signedUrls->covers($events->keyBy('id')->map(self::cover(...))->filter()->all());

        return $events
            ->map(fn (Event $event): array => [
                'id' => $event->id,
                'date' => $event->occurred_on->format('Y-m-d'),
                'date_label' => $event->occurred_on->format('j M Y'),
                'title' => $event->title,
                'location_name' => $event->location_name,
                'thumb' => $thumbs[$event->id] ?? null,
                'media_count' => $event->media->where('collection_name', '!=', 'video-posters')->count(),
            ])
            ->values()
            ->all();
    }

    /** @return array{0: Media, 1: Media|null}|null the first photo that is ready, else the first video with a poster, and that poster */
    private static function cover(Event $event): ?array
    {
        $photo = $event->getMedia('photos')->first(fn (Media $photo): bool => $photo->hasGeneratedConversion('thumb'));

        if ($photo !== null) {
            return [$photo, null];
        }

        $posters = $event->getMedia('video-posters');

        return $event->getMedia('videos')
            ->map(fn (Media $video): array => [$video, VideoPosterResolver::forVideo($video, $posters)])
            ->first(fn (array $pair): bool => $pair[1] !== null);
    }
}
