<?php

namespace Tests\Feature\Mailbox;

use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseActivity;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SplitsExpenses;
use Tests\TestCase;

class ExpenseReceiptTest extends TestCase
{
    use RefreshDatabase;
    use SplitsExpenses;

    private const BASE = '/apps/our-exchange/expenses';

    private Filesystem $disk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedExpenseHousehold();
        $this->disk = Storage::fake(config('shell.media_disk'));
    }

    public function test_a_receipt_is_stored_shown_replaced_and_removed(): void
    {
        $expense = $this->addDinner(['receipt' => UploadedFile::fake()->image('bill.jpg'), 'receipt_key' => 'avatars/someone-else.jpg']);
        $first = $expense->refresh()->receipt_key;

        $this->assertStringStartsWith(Expense::RECEIPT_DIRECTORY.'/', $first);
        $this->disk->assertExists($first);
        $this->assertTrue(ExpenseActivity::query()->where('action', 'expense.created')->sole()->data['receipt']);

        $this->actingAs($this->meera)->get(self::BASE."/{$expense->id}")
            ->assertInertia(fn ($page) => $page->where('expense.receipt.is_pdf', false)->whereType('expense.receipt.url', 'string'));

        // An edit by POST with _method, as the form sends a file.
        $this->actingAs($this->meera)
            ->post(self::BASE."/{$expense->id}", [...$this->dinner(), '_method' => 'patch', 'receipt' => UploadedFile::fake()->create('bill.pdf', 100, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $second = $expense->refresh()->receipt_key;
        $this->assertStringEndsWith('.pdf', $second);
        $this->disk->assertMissing($first);
        $this->disk->assertExists($second);

        // Saved again without a file: the receipt stays.
        $this->patch(self::BASE."/{$expense->id}", $this->dinner(['title' => 'Dinner out']))->assertSessionHasNoErrors();
        $this->assertSame($second, $expense->refresh()->receipt_key);

        $this->patch(self::BASE."/{$expense->id}", [...$this->dinner(['title' => 'Dinner out']), 'remove_receipt' => true])->assertSessionHasNoErrors();
        $this->assertNull($expense->refresh()->receipt_key);
        $this->disk->assertMissing($second);

        $log = ExpenseActivity::query()->where('action', 'expense.updated')->latest('id')->first();
        $this->assertSame(['before' => true, 'after' => false], ['before' => $log->data['before']['receipt'], 'after' => $log->data['after']['receipt']]);
    }

    public function test_only_pictures_and_pdfs_under_the_limit_are_taken(): void
    {
        $store = fn (UploadedFile $file) => $this->actingAs($this->ravi)
            ->post(self::BASE."/groups/{$this->trip->id}/expenses", [...$this->dinner(), 'receipt' => $file], ['Accept' => 'application/json']);

        $store(UploadedFile::fake()->create('bill.svg', 10, 'image/svg+xml'))->assertJsonValidationErrors('receipt');
        $store(UploadedFile::fake()->create('bill.html', 10, 'text/html'))->assertJsonValidationErrors('receipt');
        $store(UploadedFile::fake()->image('bill.jpg')->size(Expense::RECEIPT_MAX_KB + 1))->assertJsonValidationErrors('receipt');

        $this->assertDatabaseCount('mailbox_expenses', 0);
        $this->assertSame([], $this->disk->allFiles());
    }

    public function test_a_refused_expense_leaves_no_file_behind(): void
    {
        $this->actingAs($this->ravi)
            ->post(self::BASE."/groups/{$this->trip->id}/expenses", [...$this->dinner(['paid_by_id' => $this->asha->id]), 'receipt' => UploadedFile::fake()->image('bill.jpg')])
            ->assertSessionHasErrors('paid_by_id');

        $this->assertSame([], $this->disk->allFiles());
    }
}
