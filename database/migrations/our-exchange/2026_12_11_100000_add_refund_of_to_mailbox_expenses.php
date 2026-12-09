<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailbox_expenses', function (Blueprint $table) {
            // Money that came back for an expense: its amount and shares are negative.
            $table->foreignId('refund_of_id')->nullable()->index()->constrained('mailbox_expenses');
        });
    }

    public function down(): void
    {
        Schema::table('mailbox_expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refund_of_id');
        });
    }
};
