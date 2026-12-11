<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\ArchiveExpenseGroup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('exchange_archive_group')]
#[Description('Archive a settled expense group (it becomes read-only), or unarchive one (archived: false).')]
#[IsIdempotent]
class ExchangeArchiveGroup extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->integer()->description('The group\'s id.')->required(),
            'archived' => $schema->boolean()->description('false unarchives. Defaults to true.'),
        ];
    }

    public function handle(Request $request, ArchiveExpenseGroup $action): Response
    {
        $viewer = $this->actor($request);
        $archived = $request->get('archived', true) !== false;
        $action($this->group($request->get('group'), $viewer), $archived, $viewer);

        return Response::text($archived ? 'Archived the group.' : 'Unarchived the group.');
    }
}
