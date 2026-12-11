<?php

namespace App\MiniApps\Mailbox\Support;

use App\MiniApps\Mailbox\Models\Citation;
use App\MiniApps\Mailbox\Models\Coupon;
use App\MiniApps\Mailbox\Models\Postcard;
use App\Shell\Models\User;
use App\Shell\Services\Bin;
use App\Shell\Services\Household;
use Illuminate\Database\Eloquent\Builder;

/** Mail is private: the admin sees who sent it to whom, never what it says. */
class MailBin
{
    public static function register(Bin $bin): void
    {
        $bin->register(
            'exchange.postcard',
            'Postcard',
            Postcard::class,
            fn (Postcard $postcard): string => self::between($postcard->sender, $postcard->recipients->all()),
            scope: fn (Builder $query) => $query->with(['sender', 'recipients']),
        );

        foreach (['exchange.coupon' => [Coupon::class, 'Coupon'], 'exchange.citation' => [Citation::class, 'Citation']] as $kind => [$model, $label]) {
            $bin->register(
                $kind,
                $label,
                $model,
                fn (Coupon|Citation $mail): string => self::between($mail->issuer, [$mail->recipient]),
                scope: fn (Builder $query) => $query->with(['issuer', 'recipient']),
            );
        }
    }

    /** @param  list<User>  $to */
    private static function between(User $from, array $to): string
    {
        $household = app(Household::class);

        return 'From '.$household->shortName($from).' to '
            .collect($to)->map(fn (User $user): string => $household->shortName($user))->join(', ', ' and ');
    }
}
