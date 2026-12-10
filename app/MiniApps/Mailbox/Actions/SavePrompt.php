<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Http\Requests\GeneratePostcardRequest;
use App\MiniApps\Mailbox\Models\SavedPrompt;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** A person's own prompts: every query starts from the owner, so nobody reaches another's. */
class SavePrompt
{
    private const LIMIT = 30;

    /** @param  array<string, mixed>  $input */
    public function __invoke(array $input, User $owner): SavedPrompt
    {
        $validated = Validator::make(
            $input,
            ['name' => ['required', 'string', 'max:40'], 'prompt' => GeneratePostcardRequest::PROMPT_RULES],
            ['name.required' => 'Give the prompt a name.', ...GeneratePostcardRequest::PROMPT_MESSAGES],
        )->validate();

        if (SavedPrompt::query()->where('user_id', $owner->id)->count() >= self::LIMIT) {
            throw ValidationException::withMessages(['name' => 'You have '.self::LIMIT.' saved prompts. Remove one first.']);
        }

        return SavedPrompt::create([...$validated, 'user_id' => $owner->id]);
    }

    public static function remove(int $prompt, User $owner): void
    {
        SavedPrompt::query()->where('user_id', $owner->id)->findOrFail($prompt)->delete();
    }
}
