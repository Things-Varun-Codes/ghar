<?php

namespace App\MiniApps\Corner\Support;

use App\Shell\Support\LucideIcon;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** What a list may hold, for making one and changing one. */
final class ListRules
{
    /** @return array<string, array<int, mixed>> */
    public static function all(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'icon' => ['required', 'string', 'max:64', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! LucideIcon::isValid($value)) {
                    $fail('Choose one of the icons.');
                }
            }],
            'done_label' => ['required', 'string', 'max:24'],
            'todo_label' => ['required', 'string', 'max:24'],
            'done_icon' => ['required', Rule::in(['check', 'heart'])],
            'notify_on_add' => ['required', 'boolean'],
            'done_per_person' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function validate(array $input): array
    {
        foreach (['name', 'done_label', 'todo_label'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = Str::squish($input[$field]);
            }
        }

        return Validator::make($input, self::all(), self::messages())->validate();
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'name.required' => 'Give the list a name.',
            'name.max' => 'List names are limited to 60 characters.',
            'done_label.required' => 'Say what a finished one is called.',
            'done_label.max' => 'Keep it to 24 characters.',
            'todo_label.required' => "Say what the ones you haven't got to are called.",
            'todo_label.max' => 'Keep it to 24 characters.',
        ];
    }
}
