<?php

namespace Tests\Feature\Mailbox;

use App\Shell\Models\User;
use App\Shell\Notifications\GenericPushNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\TestCase;

class MailboxNotifyChannelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_channels_array_is_push_only(): void
    {
        Notification::fake();

        /** @var User $sender */
        $sender = User::factory()->create();
        /** @var User $recipient */
        $recipient = User::factory()->create();

        $this->actingAs($sender)->post('/apps/our-exchange/postcards', [
            'recipient_ids' => [$recipient->id],
            'note' => 'push-only contract',
        ])->assertRedirect();

        Notification::assertSentTo(
            $recipient,
            GenericPushNotification::class,
            function (GenericPushNotification $notification, array $channels) {
                // via() should resolve to [WebPushChannel::class] — NOT ['mail'].
                return $channels === [WebPushChannel::class];
            }
        );
    }

    public function test_unsubscribed_recipient_receives_no_error(): void
    {
        /** @var User $sender */
        $sender = User::factory()->create();
        /** @var User $recipient */
        $recipient = User::factory()->create();

        $response = $this->actingAs($sender)->post('/apps/our-exchange/postcards', [
            'recipient_ids' => [$recipient->id],
            'note' => 'no subscriptions on the recipient',
        ]);

        $response->assertRedirect('/apps/our-exchange/postcards?tab=sent');
        $this->assertDatabaseHas('mailbox_postcards', [
            'sender_id' => $sender->id,
            'note' => 'no subscriptions on the recipient',
        ]);
        $this->assertDatabaseHas('mailbox_postcard_recipients', ['user_id' => $recipient->id]);
    }
}
