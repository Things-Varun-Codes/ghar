<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Shell\Actions\DisconnectAssistant;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /** @param  array<string, string>  $input */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
        ])->save();

        // Here and in Settings → Password, not on every password write: signing in quietly
        // rehashes it when the hashing cost changes, and that must not disconnect anyone.
        app(DisconnectAssistant::class)($user);
    }
}
