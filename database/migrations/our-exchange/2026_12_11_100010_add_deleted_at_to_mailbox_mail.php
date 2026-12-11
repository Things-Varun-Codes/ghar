<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    private const TABLES = ['mailbox_postcards', 'mailbox_coupons', 'mailbox_citations'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->softDeletes());
        }
    }

    public function down(): void
    {
        // Without the column, mail in the bin would reach its recipients again: it goes for good,
        // a postcard's picture with it (recipients cascade).
        $pictures = DB::table('mailbox_postcards')->whereNotNull('deleted_at')->whereNotNull('image_key')->pluck('image_key')->all();
        Storage::disk(config('services.image_ai.disk'))->delete($pictures);

        foreach (self::TABLES as $name) {
            DB::table($name)->whereNotNull('deleted_at')->delete();
            Schema::table($name, fn (Blueprint $table) => $table->dropSoftDeletes());
        }
    }
};
