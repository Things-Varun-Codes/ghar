<?php

namespace Tests\Feature\Mailbox;

use App\MiniApps\Mailbox\Models\Postcard;
use App\Shell\Models\User;
use App\Shell\Notifications\GenericPushNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** A postcard that is only written on: what notes used to be. */
class WrittenPostcardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_postcard_can_be_only_written_and_its_push_says_nothing_of_it(): void
    {
        Notification::fake();
        Storage::fake(config('services.image_ai.disk'));

        $sender = User::factory()->create(['name' => 'Alice Smith']);
        $recipient = User::factory()->create();

        $response = $this->actingAs($sender)->post('/apps/our-exchange/postcards', [
            'recipient_ids' => [$recipient->id],
            'note' => 'Hi from the test suite',
            // A prompt typed but never made into a picture is not kept.
            'prompt' => 'A boat',
        ]);

        $response->assertRedirect('/apps/our-exchange/postcards?tab=sent');
        $this->assertSuccessToast($response, 'Postcard sent.');

        $postcard = Postcard::firstOrFail();
        $this->assertSame('Hi from the test suite', $postcard->note);
        $this->assertNull($postcard->image_key);
        $this->assertNull($postcard->prompt);
        $this->assertSame([], Storage::disk(config('services.image_ai.disk'))->allFiles());

        Notification::assertSentTo($recipient, GenericPushNotification::class, function (GenericPushNotification $notification) use ($recipient, $postcard) {
            $push = $notification->toWebPush($recipient, $notification)->toArray();

            return $push['tag'] === 'our-exchange:postcards'
                && $push['body'] === 'You got a postcard from Alice'
                && $push['data']['url'] === "/apps/our-exchange/postcards?focus={$postcard->id}";
        });
        Notification::assertNotSentTo($sender, GenericPushNotification::class);

        $this->actingAs($recipient)->get('/apps/our-exchange/postcards')
            ->assertInertia(fn ($page) => $page
                ->where('postcards.data.0.note', 'Hi from the test suite')
                ->where('postcards.data.0.image_url', null));
    }

    public function test_a_postcard_needs_a_note_or_a_picture_and_a_note_has_a_limit(): void
    {
        Notification::fake();
        $sender = User::factory()->create();
        $recipient = User::factory()->create();

        $this->actingAs($sender)->from('/apps/our-exchange/postcards')
            ->post('/apps/our-exchange/postcards', ['recipient_ids' => [$recipient->id], 'note' => '  '])
            ->assertSessionHasErrors(['note' => 'Write something, or add a picture.']);

        $this->post('/apps/our-exchange/postcards', ['recipient_ids' => [$recipient->id], 'note' => str_repeat('a', 601)])
            ->assertSessionHasErrors('note');

        $this->assertDatabaseCount('mailbox_postcards', 0);
        Notification::assertNothingSent();
    }

    public function test_deleting_a_written_postcard_touches_no_picture(): void
    {
        Storage::fake(config('services.image_ai.disk'));
        $sender = User::factory()->create();
        $postcard = Postcard::factory()->written('Bye')->to(User::factory()->create())->create(['sender_id' => $sender->id]);

        $this->actingAs($sender)->delete("/apps/our-exchange/postcards/{$postcard->id}")->assertRedirect();

        $this->assertDatabaseMissing('mailbox_postcards', ['id' => $postcard->id]);
    }

    public function test_an_old_link_to_notes_opens_postcards_on_its_tab_without_the_old_id(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/apps/our-exchange/messages?tab=sent&focus=4')
            ->assertRedirect('/apps/our-exchange/postcards?tab=sent');
    }

    public function test_notes_become_written_postcards_and_stay_read(): void
    {
        $migration = require base_path('database/migrations/our-exchange/2026_12_11_100000_turn_notes_into_postcards.php');
        $sender = User::factory()->create();
        $reader = User::factory()->create();
        $unread = User::factory()->create();
        Postcard::factory()->to($reader)->create(['sender_id' => $sender->id]);
        DB::table('room_settings')->insert([
            ['key' => 'our-exchange:postcards', 'enabled' => false],
            ['key' => 'our-exchange:messages', 'enabled' => true],
        ]);

        $migration->down();

        $noteId = DB::table('mailbox_messages')->insertGetId([
            'sender_id' => $sender->id, 'body' => 'Dinner at 8', 'posted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('mailbox_message_recipients')->insert([
            ['message_id' => $noteId, 'user_id' => $reader->id, 'read_at' => now()],
            ['message_id' => $noteId, 'user_id' => $unread->id, 'read_at' => null],
        ]);

        $migration->up();

        $written = Postcard::query()->whereNull('image_key')->sole();
        $this->assertSame('Dinner at 8', $written->note);
        $this->assertNotNull($written->readAtFor($reader));
        $this->assertNull($written->readAtFor($unread));
        $this->assertSame(1, Postcard::query()->whereNotNull('image_key')->count());
        // Notes were on, so postcards are too; the notes switch is gone.
        $this->assertTrue((bool) DB::table('room_settings')->where('key', 'our-exchange:postcards')->value('enabled'));
        $this->assertDatabaseMissing('room_settings', ['key' => 'our-exchange:messages']);
    }
}
