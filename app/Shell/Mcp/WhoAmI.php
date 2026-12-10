<?php

namespace App\Shell\Mcp;

use App\Shell\Models\User;
use App\Shell\Services\Household;
use App\Shell\Services\Rooms;
use App\Shell\Support\Person;
use App\Shell\Support\Region;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('whoami')]
#[Description('Who you are acting for, the other members of the household (their ids are what other tools take), the rooms you can use, today\'s date and the currency. Call this first.')]
#[IsReadOnly]
class WhoAmI extends Tool
{
    public function handle(Request $request, Household $household, Rooms $rooms): ResponseFactory
    {
        $user = $request->user();
        assert($user instanceof User);

        return Response::structured([
            'you' => Person::short($user),
            'household' => $household->optionsFor($user),
            'rooms' => array_map(fn (array $room): string => (string) $room['name'], $rooms->enterableBy($user)),
            'today' => Region::today()->toDateString(),
            'timezone' => Region::timezone(),
            'currency' => Region::currency(),
        ]);
    }
}
