<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('our_history_event_comments', fn (Blueprint $table) => $table->softDeletes());
    }

    public function down(): void
    {
        DB::table('our_history_event_comments')->whereNotNull('deleted_at')->delete();
        Schema::table('our_history_event_comments', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};
