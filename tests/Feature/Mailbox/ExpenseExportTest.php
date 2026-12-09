<?php

namespace Tests\Feature\Mailbox;

use App\MiniApps\Mailbox\Support\ExpenseExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SplitsExpenses;
use Tests\TestCase;

class ExpenseExportTest extends TestCase
{
    use RefreshDatabase;
    use SplitsExpenses;

    protected function setUp(): void
    {
        parent::setUp();
        config(['shell.currency' => 'INR']);
        $this->seedExpenseHousehold();
    }

    /** @return list<list<string>> */
    private function download(): array
    {
        $response = $this->actingAs($this->meera)->get("/apps/our-exchange/expenses/groups/{$this->trip->id}/export");
        $response->assertOk()->assertDownload();
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $response->streamedContent());
        rewind($stream);
        $rows = [];

        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = array_map(strval(...), $row);
        }

        return $rows;
    }

    public function test_a_member_gets_every_expense_and_repayment_with_a_column_per_person(): void
    {
        $this->addDinner(['title' => '=HYPERLINK("x")', 'amount' => 9001, 'category' => 'groceries', 'notes' => "Two bags\n+ milk"]);
        $deleted = $this->addDinner(['title' => 'Typo']);
        $this->actingAs($this->ravi)->delete("/apps/our-exchange/expenses/{$deleted->id}");
        $this->actingAs($this->meera)->post("/apps/our-exchange/expenses/groups/{$this->trip->id}/settlements", [
            'from_id' => $this->meera->id, 'to_id' => $this->ravi->id, 'amount' => 3000,
        ]);

        $rows = $this->download();

        $this->assertSame(['Date', 'What for', 'Category', 'Paid by', 'Amount (INR)', 'Repayment', 'Kabir', 'Meera', 'Ravi', 'Notes'], $rows[0]);
        $this->assertCount(3, $rows);
        $this->assertSame(['\'=HYPERLINK("x")', 'Groceries', 'Ravi', '90.01', 'No'], array_slice($rows[1], 1, 5));
        $this->assertSame('90.01', number_format(array_sum(array_map(floatval(...), array_slice($rows[1], 6, 3))), 2, '.', ''));
        $this->assertSame("Two bags\n+ milk", $rows[1][9]);
        $this->assertSame(['Payment', '', 'Meera', '30.00', 'Yes', '', '', '30.00', ''], array_slice($rows[2], 1));
    }

    public function test_only_the_group_can_download_it(): void
    {
        $this->actingAs($this->asha)->get("/apps/our-exchange/expenses/groups/{$this->trip->id}/export")->assertForbidden();
    }

    public function test_money_keeps_the_currency_digits_and_text_that_runs_as_a_formula_is_kept_as_text(): void
    {
        $this->assertSame('0.05', ExpenseExport::money(5));
        $this->assertSame('1234.56', ExpenseExport::money(123456));
        $this->assertSame('-0.05', ExpenseExport::money(-5));
        $this->assertSame('-1234.56', ExpenseExport::money(-123456));
        config(['shell.currency' => 'JPY']);
        $this->assertSame('1500', ExpenseExport::money(1500));
        config(['shell.currency' => 'KWD']);
        $this->assertSame('1.500', ExpenseExport::money(1500));

        foreach (['=1+1', '+1', '-1', '@SUM(A1)'] as $formula) {
            $this->assertSame("'".$formula, ExpenseExport::cell($formula));
        }
        $this->assertSame('Fuel - 2 tanks', ExpenseExport::cell('Fuel - 2 tanks'));
    }
}
