<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Support\CornerSummary;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('shelf_lists')]
#[Description('The household\'s Shelf lists (songs, films, places, books…): each with its slug, labels, how many things are in it and how many are done, and a peek at the newest. On a per-person list each member marks things done for themselves.')]
#[IsReadOnly]
class ShelfLists extends ShelfTool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $lists = CornerSummary::build($this->actor($request));

        return $lists === [] ? Response::text('There are no lists yet.') : Response::structured(['lists' => $lists]);
    }
}
