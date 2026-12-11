<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('corner_lists', fn (Blueprint $table) => $table->softDeletes());
        Schema::table('corner_items', fn (Blueprint $table) => $table->softDeletes());

        // A deleted item must not stop the same link being added again.
        Schema::table('corner_items', fn (Blueprint $table) => $table->dropUnique('unq_corner_items_link'));
        DB::statement('create unique index unq_corner_items_link on corner_items (list_id, url_key) where deleted_at is null');
    }

    public function down(): void
    {
        DB::table('corner_items')->whereNotNull('deleted_at')->delete();
        DB::table('corner_lists')->whereNotNull('deleted_at')->delete();
        DB::statement('drop index unq_corner_items_link');

        Schema::table('corner_items', function (Blueprint $table) {
            $table->unique(['list_id', 'url_key'], 'unq_corner_items_link');
            $table->dropSoftDeletes();
        });
        Schema::table('corner_lists', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};
