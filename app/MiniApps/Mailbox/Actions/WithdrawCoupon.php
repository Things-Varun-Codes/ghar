<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Coupon;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;

class WithdrawCoupon
{
    public function __invoke(Coupon $coupon, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $coupon);

        $coupon->delete();
    }
}
