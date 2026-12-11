<?php

namespace App\Shell\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\ArrayType;
use Illuminate\JsonSchema\Types\StringType;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rules\In;
use LogicException;

/**
 * An action's validation rules as a tool's input schema, so what a tool accepts is written once,
 * in the action. Only what a client needs to build a call is carried over (type, presence,
 * length, choices); the action's own validation still decides.
 */
final class RuleSchema
{
    private const TYPES = ['string', 'integer', 'numeric', 'boolean', 'array', 'date', 'date_format', 'url'];

    /**
     * @param  array<string, string|array<int, mixed>>  $rules
     * @param  array<string, string>  $descriptions  by field, for what a rule can't say
     * @param  bool  $partial  for a change: nothing is required, the tool keeps what isn't sent
     * @return array<string, Type>
     */
    public static function from(JsonSchema $schema, array $rules, array $descriptions = [], bool $partial = false): array
    {
        $properties = [];

        foreach ($rules as $field => $fieldRules) {
            if (str_contains($field, '.')) {
                continue;
            }

            $type = self::type($schema, $field, self::normalise($fieldRules), $partial);

            if ($type instanceof ArrayType && isset($rules["{$field}.*"])) {
                $type->items(self::type($schema, "{$field}.*", self::normalise($rules["{$field}.*"])));
            }

            if (isset($descriptions[$field])) {
                $type->description($descriptions[$field]);
            }

            $properties[$field] = $type;
        }

        return $properties;
    }

    /** @param  list<mixed>  $rules */
    private static function type(JsonSchema $schema, string $field, array $rules, bool $partial = false): Type
    {
        $names = array_map(fn (mixed $rule): string => is_string($rule) ? strtok($rule, ':') : '', $rules);
        $kind = current(array_intersect($names, self::TYPES)) ?: (self::choices($rules) !== null ? 'string' : null);

        if ($kind === null) {
            throw new LogicException("The rules for [{$field}] don't say its type: add string, integer, boolean, array, date or url.");
        }

        $type = match ($kind) {
            'integer' => $schema->integer(),
            'numeric' => $schema->number(),
            'boolean' => $schema->boolean(),
            'array' => $schema->array(),
            default => $schema->string(),
        };

        if ($type instanceof StringType) {
            match ($kind) {
                // shortcut: any date_format reads as a plain date; say so when a rule uses another.
                'date', 'date_format' => $type->format('date'),
                'url' => $type->format('uri'),
                default => null,
            };

            foreach ($rules as $rule) {
                if (is_string($rule) && str_starts_with($rule, 'max:')) {
                    $type->max((int) substr($rule, 4));
                }
            }
        }

        if (($choices = self::choices($rules)) !== null) {
            $type->enum($choices);
        }

        if (! $partial && in_array('required', $names, true)) {
            $type->required();
        }

        if (in_array('nullable', $names, true)) {
            $type->nullable();
        }

        return $type;
    }

    /**
     * @param  list<mixed>  $rules
     * @return list<string>|null
     */
    private static function choices(array $rules): ?array
    {
        foreach ($rules as $rule) {
            if ($rule instanceof In) {
                // In keeps its values private; its string form is `in:"a","b"`.
                return array_map(fn (string $v): string => trim($v, '"'), str_getcsv(substr((string) $rule, 3)));
            }

            if (is_string($rule) && str_starts_with($rule, 'in:')) {
                return explode(',', substr($rule, 3));
            }
        }

        return null;
    }

    /**
     * @param  string|array<int, mixed>  $rules
     * @return list<mixed>
     */
    private static function normalise(string|array $rules): array
    {
        return is_string($rules) ? explode('|', $rules) : array_values($rules);
    }
}
