<?php

namespace Tests\Feature\Mailbox;

use App\MiniApps\Mailbox\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MergeExpenseCategoriesMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_retired_keys_move_to_the_category_they_joined_and_the_rest_stay(): void
    {
        $keys = ['taxis' => 'travel', 'flights' => 'travel', 'internet' => 'bills', 'furniture' => 'home', 'cinema' => 'entertainment', 'fuel' => 'fuel', 'gifts' => 'gifts'];
        $ids = [];

        foreach (array_keys($keys) as $old) {
            $expense = Expense::factory()->create();
            DB::table('mailbox_expenses')->where('id', $expense->id)->update(['category' => $old]);
            $ids[$old] = $expense->id;
        }

        $none = Expense::factory()->create(['category' => null]);
        $deleted = Expense::factory()->create();
        DB::table('mailbox_expenses')->where('id', $deleted->id)->update(['category' => 'trains', 'deleted_at' => now()]);

        (require database_path('migrations/our-exchange/2026_12_09_100000_merge_expense_categories.php'))->up();

        foreach ($keys as $old => $new) {
            $this->assertSame($new, DB::table('mailbox_expenses')->where('id', $ids[$old])->value('category'), $old);
        }

        $this->assertNull(DB::table('mailbox_expenses')->where('id', $none->id)->value('category'));
        $this->assertSame('travel', DB::table('mailbox_expenses')->where('id', $deleted->id)->value('category'));
    }
}
