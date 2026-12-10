<?php

namespace App\MiniApps\Mailbox\Support;

use App\Shell\Models\User;
use App\Shell\Services\Household;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Validates a piece of mail with who it is for. Sending to yourself is refused: every Exchange
 * surface splits into sent and received, and a self-addressed item would sit in both.
 */
final class MailRules
{
    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, array<int, mixed>>  $rules  the rest of the mail's fields
     * @param  array<string, string>  $messages
     * @return array{0: array<string, mixed>, 1: list<int>} the validated fields and the recipients' ids
     */
    public static function validate(array $input, User $sender, array $rules, array $messages = []): array
    {
        $allowed = app(Household::class)->othersThan($sender)->modelKeys();

        $validated = Validator::make($input, [
            'recipient_ids' => ['required', 'array', 'min:1'],
            'recipient_ids.*' => ['required', 'integer', 'distinct', Rule::in($allowed)],
            ...$rules,
        ], [
            'recipient_ids.required' => 'Choose who it is for.',
            'recipient_ids.min' => 'Choose who it is for.',
            'recipient_ids.*.in' => 'You can only send to other people in your household.',
            'recipient_ids.*.distinct' => 'Each person can only be chosen once.',
            ...$messages,
        ])->validate();

        return [$validated, array_values(array_map('intval', (array) $validated['recipient_ids']))];
    }
}
