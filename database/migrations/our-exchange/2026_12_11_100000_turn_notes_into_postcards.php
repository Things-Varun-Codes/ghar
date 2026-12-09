<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A note becomes a postcard without a picture: its words are the note, and who has read it stays
 * read. Postcards stay on unless the admin had both notes and postcards off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailbox_postcards', function (Blueprint $table) {
            $table->string('image_key')->nullable()->change();
            $table->unsignedBigInteger('message_id')->nullable();
        });

        DB::statement(
            'insert into mailbox_postcards (sender_id, note, posted_at, created_at, updated_at, message_id)
             select sender_id, body, posted_at, created_at, updated_at, id from mailbox_messages',
        );
        DB::statement(
            'insert into mailbox_postcard_recipients (postcard_id, user_id, read_at)
             select p.id, r.user_id, r.read_at
             from mailbox_message_recipients r join mailbox_postcards p on p.message_id = r.message_id',
        );

        Schema::table('mailbox_postcards', function (Blueprint $table) {
            $table->dropColumn('message_id');
        });

        $switches = DB::table('room_settings')->whereIn('key', ['our-exchange:messages', 'our-exchange:postcards'])->pluck('enabled', 'key');

        if ($switches->get('our-exchange:messages', true) && ! $switches->get('our-exchange:postcards', true)) {
            DB::table('room_settings')->where('key', 'our-exchange:postcards')->update(['enabled' => true]);
        }

        DB::table('room_settings')->where('key', 'our-exchange:messages')->delete();

        Schema::drop('mailbox_message_recipients');
        Schema::drop('mailbox_messages');
    }

    public function down(): void
    {
        Schema::create('mailbox_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('posted_at');
            $table->timestamps();
            $table->unsignedBigInteger('postcard_id')->nullable();

            $table->index(['sender_id', 'posted_at'], 'idx_sender_timeline');
        });

        Schema::create('mailbox_message_recipients', function (Blueprint $table) {
            $table->foreignId('message_id')->constrained('mailbox_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('read_at')->nullable();

            $table->primary(['message_id', 'user_id']);
            $table->index(['user_id', 'read_at']);
        });

        DB::statement(
            "insert into mailbox_messages (sender_id, body, posted_at, created_at, updated_at, postcard_id)
             select sender_id, coalesce(note, ''), posted_at, created_at, updated_at, id
             from mailbox_postcards where image_key is null",
        );
        DB::statement(
            'insert into mailbox_message_recipients (message_id, user_id, read_at)
             select m.id, r.user_id, r.read_at
             from mailbox_postcard_recipients r join mailbox_messages m on m.postcard_id = r.postcard_id',
        );

        Schema::table('mailbox_messages', function (Blueprint $table) {
            $table->dropColumn('postcard_id');
        });

        DB::table('mailbox_postcards')->whereNull('image_key')->delete();

        Schema::table('mailbox_postcards', function (Blueprint $table) {
            $table->string('image_key')->nullable(false)->change();
        });
    }
};
