<?php

namespace App\MiniApps\Mailbox\Support;

use App\Shell\Services\Rooms;

/**
 * The kinds of entry: three of mail, and shared expenses. The admin can turn each off while Mailbox stays on; its rows are
 * kept. Routes are gated by `room:our-exchange,{type}`; anything that reads across types (the
 * landing, Home's door) asks here.
 */
final class EntryTypes
{
    public const ROOM = 'our-exchange';

    public const POSTCARDS = 'postcards';

    public const COUPONS = 'coupons';

    public const CITATIONS = 'citations';

    public const EXPENSES = 'expenses';

    /** Landing order: money first, the mail after it. */
    private const LABELS = [
        self::EXPENSES => ['Expenses', 'Shared costs, who owes whom, and settling up.'],
        self::POSTCARDS => ['Postcards', 'A written note to one or more people, with a picture on the front if you like.'],
        self::CITATIONS => ['Citations', 'Joke tickets for household offences, to be paid in kind.'],
        self::COUPONS => ['Coupons', 'Favours to give and redeem.'],
    ];

    public static function register(Rooms $rooms): void
    {
        foreach (self::LABELS as $type => [$label, $description]) {
            $rooms->registerOption(self::ROOM, $type, $label, $description);
        }
    }

    public static function on(string $type): bool
    {
        return app(Rooms::class)->optionOn(self::ROOM, $type);
    }

    /** @return list<array{key: string, label: string}> */
    public static function enabled(): array
    {
        $enabled = [];

        foreach (self::LABELS as $type => [$label]) {
            if (self::on($type)) {
                $enabled[] = ['key' => $type, 'label' => $label];
            }
        }

        return $enabled;
    }
}
