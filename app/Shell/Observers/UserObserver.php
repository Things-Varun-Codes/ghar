<?php

namespace App\Shell\Observers;

use App\Shell\Actions\ProfilePicture;
use App\Shell\Models\User;
use App\Shell\Services\Household;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * No last-admin check here: only a former member is deleted, and removing them already took
 * their roles (BlockLastAdminDemotion refuses that for the last admin).
 */
class UserObserver
{
    public function saved(): void
    {
        app(Household::class)->forgetMembers();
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
        app(Household::class)->forgetMembers();

        $key = $user->avatar_key;

        // After commit, so a delete that rolls back keeps its picture.
        DB::afterCommit(fn () => app(ProfilePicture::class)->deleteObject($key));
    }
}
