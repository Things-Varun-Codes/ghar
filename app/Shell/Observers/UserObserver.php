<?php

namespace App\Shell\Observers;

use App\Shell\Actions\DisconnectAssistant;
use App\Shell\Actions\ProfilePicture;
use App\Shell\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * No last-admin check here: only a former member is deleted, and removing them already took
 * their roles (BlockLastAdminDemotion refuses that for the last admin).
 */
class UserObserver
{
    /**
     * A new password (changed or reset) ends every way in but this device, connected assistants
     * included: one approved with a stolen password would otherwise keep acting for months.
     */
    public function updated(User $user): void
    {
        if ($user->wasChanged('password')) {
            app(DisconnectAssistant::class)($user);
        }
    }

    public function deleting(User $user): void
    {
        /** @var User|null $actingUser */
        $actingUser = auth()->user();

        if ($actingUser && $actingUser->id === $user->id) {
            throw new AuthorizationException('You cannot delete your own account.');
        }
    }

    public function deleted(User $user): void
    {
        $key = $user->avatar_key;

        // After commit, so a delete that rolls back keeps its picture.
        DB::afterCommit(fn () => app(ProfilePicture::class)->deleteObject($key));
    }
}
