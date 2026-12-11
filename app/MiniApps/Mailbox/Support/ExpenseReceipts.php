<?php

namespace App\MiniApps\Mailbox\Support;

use App\MiniApps\Mailbox\Models\Expense;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class ExpenseReceipts
{
    /** The uploaded receipt, stored under a name of the server's choosing; null when none came. */
    public static function store(mixed $file): ?string
    {
        if (! $file instanceof UploadedFile) {
            return null;
        }

        $key = $file->storeAs(Expense::RECEIPT_DIRECTORY, Str::uuid7().'.'.strtolower($file->extension()), config('shell.media_disk'));

        return $key === false ? throw new RuntimeException('The receipt could not be stored.') : $key;
    }

    public static function discard(?string $key): void
    {
        if ($key !== null) {
            Storage::disk(config('shell.media_disk'))->delete($key);
        }
    }
}
