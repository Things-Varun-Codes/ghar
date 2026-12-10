<?php

namespace App\MiniApps\History\Actions;

use App\MiniApps\History\Actions\Concerns\ExtractsCornerLinks;
use App\MiniApps\History\Models\Event;
use App\MiniApps\History\Providers\HistoryServiceProvider;
use App\MiniApps\History\Support\EventRules;
use App\MiniApps\History\Support\RequestedMoment;
use App\Shell\Models\User;
use App\Shell\Services\LinkableEntities;
use App\Shell\Services\PushDispatcher;
use Illuminate\Support\Facades\DB;
use Throwable;

class CreateEvent
{
    use ExtractsCornerLinks;

    public function __construct(
        private readonly SanitizeBodyHtml $sanitizeBodyHtml,
        private readonly LinkableEntities $linkable,
        private readonly LogEventChange $logEventChange,
        private readonly PushDispatcher $dispatcher,
    ) {}

    /**
     * Every member may add a moment, so there is no policy to ask.
     *
     * @param  array<string, mixed>  $input
     */
    public function __invoke(array $input, User $actor): Event
    {
        $validated = EventRules::validate($input);

        $bodyHtml = null;
        if (! empty($validated['body_html'])) {
            $bodyHtml = ($this->sanitizeBodyHtml)($validated['body_html']);
        }

        $event = DB::transaction(function () use ($validated, $bodyHtml, $actor): Event {
            /** @var Event $event */
            $event = Event::create([
                'occurred_on' => $validated['occurred_on'],
                'title' => $validated['title'] ?? null,
                'location_freetext' => $validated['location_freetext'] ?? null,
                'location_place_id' => $validated['location_place_id'] ?? null,
                'location_name' => $validated['location_name'] ?? null,
                'location_address' => $validated['location_address'] ?? null,
                'location_lat' => $validated['location_lat'] ?? null,
                'location_lng' => $validated['location_lng'] ?? null,
                'body_html' => $bodyHtml,
                'creator_id' => $actor->id,
                'birthday_user_id' => $validated['birthday_user_id'] ?? null,
            ]);

            ($this->logEventChange)($event, 'create', [
                'user_id' => $actor->id,
                'summary' => 'Moment created',
                'changes' => null,
                'created_at' => now(),
            ]);

            $newRefs = $this->extractCornerLinks($bodyHtml, $this->linkable);
            if ($newRefs !== []) {
                $linkable = $this->linkable;
                DB::afterCommit(function () use ($event, $newRefs, $linkable): void {
                    foreach ($newRefs as $ref) {
                        [$type, $id] = explode(':', $ref, 2);
                        try {
                            $linkable->recordReference(
                                'history.event',
                                $event->id,
                                $type,
                                (int) $id,
                            );
                        } catch (Throwable $e) {
                            report($e);
                        }
                    }
                });
            }

            return $event;
        });

        $this->dispatcher->toHousehold(
            $actor,
            HistoryServiceProvider::SLUG,
            HistoryServiceProvider::SLUG,
            "{$actor->firstName()} added a moment: ".($event->title ?? 'untitled'),
            RequestedMoment::url($event->id),
        );

        return $event;
    }
}
