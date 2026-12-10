<?php

namespace App\MiniApps\History\Mcp;

use App\MiniApps\History\Actions\CreateEvent;
use App\MiniApps\History\Support\EventRules;
use App\Shell\Mcp\RuleSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('history_add_moment')]
#[Description('Add a moment to Our History. The household is told. For photos or videos, give the member history_upload_link.')]
class HistoryAddMoment extends HistoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return RuleSchema::from($schema, self::rules(), self::FIELDS);
    }

    public function handle(Request $request, CreateEvent $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $event = $action(Arr::only($request->all(), array_keys(self::rules())), $viewer);

        return Response::structured($this->present($this->moment($event->id), $viewer));
    }

    /** The page's own place picker fills location_place_id; an assistant has no place id to give. */
    public static function rules(): array
    {
        return Arr::except(EventRules::all(), 'location_place_id');
    }
}
