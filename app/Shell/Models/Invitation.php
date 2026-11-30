<?php

namespace App\Shell\Models;

use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $email
 * @property string $role_name
 * @property string $token_hash
 * @property \Carbon\CarbonInterface $expires_at
 * @property int $invited_by_user_id
 * @property \Carbon\CarbonInterface|null $accepted_at
 * @property \Carbon\CarbonInterface|null $revoked_at
 * @property \Carbon\CarbonInterface $created_at
 * @property \Carbon\CarbonInterface $updated_at
 */
// token_hash, accepted_at and revoked_at decide whether a token is valid, so they must never
// be reachable from request-shaped input.
#[Fillable(['email', 'role_name', 'expires_at', 'invited_by_user_id'])]
#[Hidden(['token_hash'])]
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    public const UNUSABLE = "This invite link doesn't work anymore. It may have expired, been used, or been revoked. Ask whoever invited you to send a new one.";

    protected static function newFactory(): Factory
    {
        return InvitationFactory::new();
    }

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function scopePending($query)
    {
        return $query
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }

    /**
     * Makes the invited person's account. The address is verified because the invite was mailed
     * to it. A provider's issuer and subject link the account as it is made.
     *
     * @return User|string the new member, or what to tell them when the invite can't be used
     */
    public static function accept(string $token, string $name, string $password, ?string $issuer = null, ?string $subject = null): User|string
    {
        return DB::transaction(function () use ($token, $name, $password, $issuer, $subject) {
            // Under a row lock, so two requests at once can't both create a user.
            $invitation = self::pending()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();

            if (! $invitation) {
                return self::UNUSABLE;
            }

            if (User::where('email', $invitation->email)->exists()) {
                return "There's already an account with this email. Try signing in instead.";
            }

            $user = new User(['name' => $name, 'email' => $invitation->email, 'password' => $password]);
            $user->forceFill(['email_verified_at' => now(), 'oidc_issuer' => $issuer, 'oidc_sub' => $subject])->save();
            $user->assignRole($invitation->role_name);

            $invitation->accepted_at = now();
            $invitation->save();

            return $user;
        });
    }

    /** @return BelongsTo<User, $this> */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }
}
