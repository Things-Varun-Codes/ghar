<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailbox_expenses', function (Blueprint $table) {
            // Object key on the media disk, never a URL.
            $table->string('receipt_key')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mailbox_expenses', function (Blueprint $table) {
            $table->dropColumn('receipt_key');
        });
    }
};
