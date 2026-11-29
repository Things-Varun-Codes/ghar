<?php

namespace App\MiniApps\Mailbox\Models\Concerns;

use App\Shell\Models\User;
use App\Shell\Services\Household;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One issuer, one recipient, both on the row. Every query a viewer can reach starts with
 * visibleTo(), issuedBy() or receivedBy().
 */
trait IssuedToOne
{
    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issuer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('issuer_id', $viewer->id)
            ->orWhere('recipient_id', $viewer->id));
    }

    public function scopeIssuedBy(Builder $query, User $issuer): Builder
    {
        return $query->where('issuer_id', $issuer->id);
    }

    public function scopeReceivedBy(Builder $query, User $recipient): Builder
    {
        return $query->where('recipient_id', $recipient->id);
    }

    /** What still waits on the recipient: nobody is left to answer to once the issuer is a former member. */
    public function scopeFromAMember(Builder $query): Builder
    {
        return $query->whereIn('issuer_id', app(Household::class)->query()->select('id'));
    }

    /** What still waits on the issuer: the same, for a recipient who is a former member. */
    public function scopeToAMember(Builder $query): Builder
    {
        return $query->whereIn('recipient_id', app(Household::class)->query()->select('id'));
    }

    public function isParty(User $user): bool
    {
        return $user->id === $this->getAttribute('issuer_id') || $user->id === $this->getAttribute('recipient_id');
    }
}
