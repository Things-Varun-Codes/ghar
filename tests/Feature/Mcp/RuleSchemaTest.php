<?php

namespace Tests\Feature\Mcp;

use App\Shell\Mcp\RuleSchema;
use Illuminate\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use LogicException;
use Tests\TestCase;

class RuleSchemaTest extends TestCase
{
    /** @param  array<string, mixed>  $rules */
    private function schema(array $rules, bool $partial = false): array
    {
        return JsonSchema::object(fn ($schema) => RuleSchema::from($schema, $rules, ['name' => 'Who'], $partial))->toArray();
    }

    public function test_it_carries_type_presence_length_and_choices(): void
    {
        $schema = $this->schema([
            'name' => ['required', 'string', 'max:60'],
            'count' => 'nullable|integer',
            'kind' => ['required', Rule::in(['check', 'heart'])],
            'ids' => ['array'],
            'ids.*' => ['integer'],
            'on' => ['boolean'],
            'when' => ['date'],
            'day' => ['date_format:Y-m-d'],
        ]);

        $this->assertSame(['name', 'kind'], $schema['required']);
        $this->assertEqualsCanonicalizing(['type' => 'string', 'description' => 'Who', 'maxLength' => 60], $schema['properties']['name']);
        $this->assertSame(['integer', 'null'], $schema['properties']['count']['type']);
        $this->assertSame(['check', 'heart'], $schema['properties']['kind']['enum']);
        $this->assertSame('integer', $schema['properties']['ids']['items']['type']);
        $this->assertSame('boolean', $schema['properties']['on']['type']);
        $this->assertSame('date', $schema['properties']['when']['format']);
        $this->assertSame('date', $schema['properties']['day']['format']);
    }

    public function test_a_partial_schema_requires_nothing(): void
    {
        $this->assertArrayNotHasKey('required', $this->schema(['name' => ['required', 'string']], partial: true));
    }

    public function test_a_field_without_a_type_is_refused(): void
    {
        $this->expectException(LogicException::class);

        $this->schema(['name' => ['required', 'max:60']]);
    }
}
