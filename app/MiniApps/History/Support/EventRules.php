<?php

namespace App\MiniApps\History\Support;

use App\MiniApps\History\Models\Event;
use App\Shell\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/** What a moment may hold, for adding one ($event null) and changing one (only what is sent). */
final class EventRules
{
    /** @return array<string, array<int, mixed>> */
    public static function all(?Event $event = null): array
    {
        return [
            'occurred_on' => $event !== null ? ['sometimes', 'required', 'date'] : ['required', 'date'],
            'title' => ['nullable', 'string', 'max:200'],
            'location_freetext' => ['nullable', 'string', 'max:200'],
            'location_place_id' => ['nullable', 'string', 'max:255'],
            'location_name' => ['nullable', 'string', 'max:255'],
            'location_address' => ['nullable', 'string', 'max:255'],
            'location_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'location_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'body_html' => ['nullable', 'string', 'max:50000'],
            // Someone in the household, or a former member the moment already names.
            'birthday_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where(fn ($query) => $query->whereNull('removed_at')
                ->when($event?->birthday_user_id !== null, fn ($query) => $query->orWhere('id', $event?->birthday_user_id)))],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function validate(array $input, ?Event $event = null): array
    {
        $validator = Validator::make($input, self::all($event), [
            'occurred_on.required' => 'Pick a date.',
            'occurred_on.date' => "That date doesn't look valid.",
        ]);

        $validator->after(function ($validator) use ($input, $event): void {
            if ($validator->errors()->hasAny(['occurred_on', 'birthday_user_id'])) {
                return;
            }

            $memberId = $input['birthday_user_id'] ?? null;
            $date = self::momentDate($input['occurred_on'] ?? null, $event);

            if ($memberId === null || $date === null) {
                return;
            }

            $member = User::query()->find((int) $memberId);

            if ($member !== null && ($member->birthday === null || ! OnThisDay::sameDayOfYear($member->birthday, $date))) {
                $validator->errors()->add('birthday_user_id', "That date isn't {$member->firstName()}'s birthday.");
            }
        });

        return $validator->validate();
    }

    /** The date the moment will have: the one sent, else (on an edit) the one it has. */
    private static function momentDate(mixed $sent, ?Event $event): ?CarbonImmutable
    {
        if ($sent !== null) {
            try {
                return CarbonImmutable::parse((string) $sent);
            } catch (Throwable) {
                return null;
            }
        }

        return $event !== null ? CarbonImmutable::parse($event->occurred_on) : null;
    }
}
