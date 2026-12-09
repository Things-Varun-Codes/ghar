<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailbox_expense_shares', function (Blueprint $table) {
            // What was typed in a shares or percent split (percent in hundredths), so the form
            // reopens with it; null in the other splits.
            $table->integer('weight')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mailbox_expense_shares', function (Blueprint $table) {
            $table->dropColumn('weight');
        });
    }
};
