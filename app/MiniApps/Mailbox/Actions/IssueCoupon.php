<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Coupon;
use App\MiniApps\Mailbox\Support\EntryTypes;
use App\Shell\Models\User;
use App\Shell\Support\Region;
use Illuminate\Support\Collection;

/** @extends IssueToEachRecipient<Coupon> */
class IssueCoupon extends IssueToEachRecipient
{
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'quantity' => ['required', 'integer', 'min:1', 'max:20'],
            // The household's today, not the server's: the coupon is valid through that day.
            'expires_at' => ['nullable', 'date', 'after_or_equal:'.Region::today()->toDateString()],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Collection<int, Coupon>
     */
    public function __invoke(array $input, User $issuer): Collection
    {
        return $this->issue($input, $issuer);
    }

    protected function pushNotice(): array
    {
        return [EntryTypes::COUPONS, 'sent you a coupon'];
    }

    /** @param  array<string, mixed>  $validated */
    protected function issueOne(array $validated, User $issuer, int $recipientId): Coupon
    {
        $coupon = new Coupon([
            'recipient_id' => $recipientId,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'quantity' => $validated['quantity'],
            'expires_at' => $validated['expires_at'] ?? null,
        ]);

        $coupon->issuer_id = $issuer->id;
        $coupon->status = Coupon::STATUS_ISSUED;
        $coupon->redeemed_count = 0;
        $coupon->issued_at = now();
        $coupon->save();

        $coupon->code = sprintf('GC/%d/%06d', $coupon->issued_at->year, $coupon->id);
        $coupon->save();

        return $coupon;
    }
}
