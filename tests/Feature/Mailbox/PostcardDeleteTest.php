<?php

namespace Tests\Feature\Mailbox;

use App\MiniApps\Mailbox\Models\Postcard;
use App\Shell\Models\User;
use App\Shell\Services\Bin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostcardDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deleted_postcard_keeps_its_picture_until_the_bin_is_emptied(): void
    {
        Storage::fake('s3');

        /** @var User $sender */
        $sender = User::factory()->create();
        /** @var User $recipient */
        $recipient = User::factory()->create();

        $key = 'postcards/deletable.png';
        Storage::disk('s3')->put($key, 'fake-jpeg-bytes-for-testing');

        $postcard = Postcard::factory()->to($recipient)->create([
            'sender_id' => $sender->id,
            'image_key' => $key,
        ]);

        Storage::disk('s3')->assertExists($key);

        $response = $this->actingAs($sender)
            ->delete("/apps/our-exchange/postcards/{$postcard->id}")
            ->assertRedirect();
        $this->assertSuccessToast($response, 'Postcard deleted.');

        // In the bin, picture kept so it can be restored.
        $this->assertSoftDeleted($postcard);
        Storage::disk('s3')->assertExists($key);

        // Emptied after the bin's days: the row and the stored object both go (no orphan).
        $this->travel(Bin::DAYS + 1)->days();
        $this->artisan('model:prune', ['--model' => [Postcard::class]])->assertSuccessful();

        $this->assertModelMissing($postcard);
        Storage::disk('s3')->assertMissing($key);
    }

    public function test_non_sender_cannot_delete_a_postcard(): void
    {
        Storage::fake('s3');

        /** @var User $sender */
        $sender = User::factory()->create();
        /** @var User $recipient */
        $recipient = User::factory()->create();

        $key = 'postcards/protected.png';
        Storage::disk('s3')->put($key, 'fake-jpeg-bytes-for-testing');

        $postcard = Postcard::factory()->to($recipient)->create([
            'sender_id' => $sender->id,
            'image_key' => $key,
        ]);

        // The recipient (non-sender) cannot delete the postcard.
        $this->actingAs($recipient)
            ->delete("/apps/our-exchange/postcards/{$postcard->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('mailbox_postcards', ['id' => $postcard->id]);
        Storage::disk('s3')->assertExists($key);
    }
}
