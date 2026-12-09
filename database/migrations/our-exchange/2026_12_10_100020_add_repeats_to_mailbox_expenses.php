<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailbox_expenses', function (Blueprint $table) {
            // Set only on the latest expense of a series: each copy takes it over from the one before.
            $table->string('repeats', 10)->nullable();
            // The series' first date, so a monthly one on the 31st comes back to the 31st after February.
            $table->date('repeat_anchor')->nullable();

            $table->index('repeats');
        });
    }

    public function down(): void
    {
        Schema::table('mailbox_expenses', function (Blueprint $table) {
            $table->dropIndex(['repeats']);
            $table->dropColumn(['repeats', 'repeat_anchor']);
        });
    }
};
