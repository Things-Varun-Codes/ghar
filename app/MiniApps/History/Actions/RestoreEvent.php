<?php

namespace App\MiniApps\History\Actions;

use App\MiniApps\History\Actions\Concerns\ExtractsCornerLinks;
use App\MiniApps\History\Models\Event;
use App\Shell\Services\LinkableEntities;

/** Admin → Bin's restore: deleting a moment dropped its links, so they come back from its text. */
class RestoreEvent
{
    use ExtractsCornerLinks;

    public function __construct(private readonly LinkableEntities $linkable) {}

    public function __invoke(Event $event): void
    {
        $event->restore();

        foreach ($this->extractCornerLinks($event->body_html, $this->linkable) as $ref) {
            [$type, $id] = explode(':', $ref, 2);
            $this->linkable->recordReference('history.event', $event->id, $type, (int) $id);
        }
    }
}
