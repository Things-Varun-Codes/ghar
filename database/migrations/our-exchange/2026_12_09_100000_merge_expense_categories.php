<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fewer categories: each retired key's expenses, deleted ones too, move to the one it joined.
 * The activity keeps the old keys, so a past change still reads "from Taxis to Trains".
 */
return new class extends Migration
{
    private const MERGED = [
        'taxis' => 'travel',
        'buses' => 'travel',
        'trains' => 'travel',
        'flights' => 'travel',
        'electricity' => 'bills',
        'gas' => 'bills',
        'internet' => 'bills',
        'phone' => 'bills',
        'repairs' => 'home',
        'furniture' => 'home',
        'cinema' => 'entertainment',
    ];

    public function up(): void
    {
        foreach (self::MERGED as $from => $to) {
            DB::table('mailbox_expenses')->where('category', $from)->update(['category' => $to]);
        }
    }

    // Lossy: which of the old keys a merged row had is gone.
    public function down(): void {}
};
