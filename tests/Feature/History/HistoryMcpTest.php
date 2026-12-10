<?php

namespace Tests\Feature\History;

use App\MiniApps\History\Mcp\HistoryAddMoment;
use App\MiniApps\History\Mcp\HistoryComment;
use App\MiniApps\History\Mcp\HistoryDeleteComment;
use App\MiniApps\History\Mcp\HistoryDeleteMoment;
use App\MiniApps\History\Mcp\HistoryMoment;
use App\MiniApps\History\Mcp\HistoryMoments;
use App\MiniApps\History\Mcp\HistoryReact;
use App\MiniApps\History\Mcp\HistoryRemoveMedia;
use App\MiniApps\History\Mcp\HistoryUpdateMoment;
use App\MiniApps\History\Mcp\HistoryUploadLink;
use App\MiniApps\History\Models\Event;
use App\MiniApps\History\Models\EventComment;
use App\MiniApps\History\Models\EventReaction;
use App\Shell\Mcp\HouseholdServer;
use App\Shell\Models\User;
use App\Shell\Notifications\GenericPushNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** An assistant does in History what its member could, through the same actions. */
class HistoryMcpTest extends TestCase
{
    use RefreshDatabase;

    private User $ravi;

    private User $meera;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->ravi = User::factory()->create(['name' => 'Ravi Rao']);
        $this->meera = User::factory()->create(['name' => 'Meera Rao', 'birthday' => '1990-03-14']);
    }

    private function moment(array $attributes = []): Event
    {
        return Event::factory()->create(['creator_id' => $this->ravi->id] + $attributes);
    }

    public function test_it_lists_moments_by_date_and_words_and_reads_one(): void
    {
        $monsoon = $this->moment(['title' => 'Monsoon drive', 'occurred_on' => '2025-07-10', 'body_html' => '<p>Rain all the <strong>way</strong></p>']);
        $this->moment(['title' => 'Diwali', 'occurred_on' => '2025-10-20']);
        EventComment::factory()->create(['event_id' => $monsoon->id, 'author_id' => $this->meera->id, 'body' => 'So wet']);

        HouseholdServer::actingAs($this->meera)->tool(HistoryMoments::class)
            ->assertOk()
            ->assertStructuredContentPath('moments.0.title', 'Diwali')
            ->assertStructuredContentCount(2, 'moments');

        HouseholdServer::actingAs($this->meera)->tool(HistoryMoments::class, ['to' => '2025-08-01', 'q' => 'rain'])
            ->assertOk()
            ->assertStructuredContentCount(1, 'moments')
            ->assertStructuredContentPath('moments.0.story', 'Rain all the way')
            ->assertStructuredContentPath('moments.0.creator.name', 'Ravi')
            ->assertStructuredContentPath('moments.0.comments', 1);

        HouseholdServer::actingAs($this->meera)->tool(HistoryMoment::class, ['moment' => $monsoon->id])
            ->assertOk()
            ->assertStructuredContentPath('title', 'Monsoon drive')
            ->assertStructuredContentPath('comments.0.body', 'So wet')
            ->assertStructuredContentPath('can.update', false);

        HouseholdServer::actingAs($this->meera)->tool(HistoryMoment::class, ['moment' => 99999])
            ->assertHasErrors(['There is no moment with that id']);
    }

    public function test_it_pages_through_the_moments(): void
    {
        Event::factory()->count(25)->create(['creator_id' => $this->ravi->id]);

        $cursor = null;
        HouseholdServer::actingAs($this->meera)->tool(HistoryMoments::class)
            ->assertStructuredContentCount(20, 'moments')
            ->assertStructuredContent(function ($json) use (&$cursor) {
                $cursor = $json->toArray()['next_cursor'];

                return $json->etc();
            });

        HouseholdServer::actingAs($this->meera)->tool(HistoryMoments::class, ['cursor' => $cursor])
            ->assertStructuredContentCount(5, 'moments')
            ->assertStructuredContentPath('next_cursor', null);
    }

    public function test_adding_goes_through_the_action_and_tells_the_household(): void
    {
        Notification::fake();

        HouseholdServer::actingAs($this->meera)->tool(HistoryAddMoment::class, [
            'occurred_on' => '2025-03-14',
            'title' => 'Birthday picnic',
            'body_html' => '<p>Cake</p><script>alert(1)</script>',
            'birthday_user_id' => $this->meera->id,
        ])
            ->assertOk()
            ->assertStructuredContentPath('title', 'Birthday picnic')
            ->assertStructuredContentPath('body_html', '<p>Cake</p>')
            ->assertStructuredContentPath('birthday_of.name', 'Meera')
            ->assertStructuredContentPath('creator.name', 'Meera');

        Notification::assertSentTo($this->ravi, GenericPushNotification::class);
        Notification::assertNotSentTo($this->meera, GenericPushNotification::class);

        HouseholdServer::actingAs($this->meera)->tool(HistoryAddMoment::class, ['title' => 'No date'])
            ->assertHasErrors(['Pick a date.']);
        HouseholdServer::actingAs($this->meera)->tool(HistoryAddMoment::class, ['occurred_on' => '2025-05-01', 'birthday_user_id' => $this->meera->id])
            ->assertHasErrors(["That date isn't Meera's birthday."]);
    }

    public function test_changing_keeps_what_isnt_sent_and_follows_the_policy(): void
    {
        $event = $this->moment(['title' => 'Beach', 'location_freetext' => 'Goa']);

        HouseholdServer::actingAs($this->ravi)->tool(HistoryUpdateMoment::class, ['moment' => $event->id, 'title' => 'Beach day'])
            ->assertOk()
            ->assertStructuredContentPath('title', 'Beach day')
            ->assertStructuredContentPath('location_freetext', 'Goa')
            ->assertStructuredContentPath('changes.0.summary', 'Updated title');

        HouseholdServer::actingAs($this->meera)->tool(HistoryUpdateMoment::class, ['moment' => $event->id, 'title' => 'Mine now'])
            ->assertHasErrors(['This action is unauthorized.']);
        HouseholdServer::actingAs($this->meera)->tool(HistoryDeleteMoment::class, ['moment' => $event->id])
            ->assertHasErrors(['This action is unauthorized.']);

        HouseholdServer::actingAs($this->ravi)->tool(HistoryDeleteMoment::class, ['moment' => $event->id])->assertOk();
        $this->assertNull(Event::query()->find($event->id));
    }

    public function test_comments_and_reactions(): void
    {
        Notification::fake();
        $event = $this->moment(['title' => 'Monsoon drive']);

        HouseholdServer::actingAs($this->meera)->tool(HistoryComment::class, ['moment' => $event->id, 'body' => '  So much rain  '])
            ->assertOk()
            ->assertStructuredContentPath('body', 'So much rain');
        Notification::assertSentTo($this->ravi, GenericPushNotification::class);
        $comment = EventComment::query()->sole();

        HouseholdServer::actingAs($this->meera)->tool(HistoryComment::class, ['moment' => $event->id, 'body' => '   '])
            ->assertHasErrors(['The body field is required.']);

        HouseholdServer::actingAs($this->ravi)->tool(HistoryDeleteComment::class, ['comment' => $comment->id])
            ->assertHasErrors(['This action is unauthorized.']);
        HouseholdServer::actingAs($this->meera)->tool(HistoryDeleteComment::class, ['comment' => $comment->id])->assertOk();
        $this->assertSame(0, EventComment::query()->count());

        HouseholdServer::actingAs($this->meera)->tool(HistoryReact::class, ['moment' => $event->id, 'reaction' => 'heart'])
            ->assertOk()
            ->assertStructuredContentPath('reactions.0.mine', true);
        HouseholdServer::actingAs($this->meera)->tool(HistoryReact::class, ['moment' => $event->id, 'reaction' => 'heart'])->assertOk();
        $this->assertSame(1, EventReaction::query()->count());

        HouseholdServer::actingAs($this->meera)->tool(HistoryReact::class, ['moment' => $event->id, 'reaction' => 'heart', 'on' => false])->assertOk();
        $this->assertSame(0, EventReaction::query()->count());

        HouseholdServer::actingAs($this->meera)->tool(HistoryReact::class, ['moment' => $event->id, 'reaction' => 'skull'])
            ->assertHasErrors(['The selected reaction is invalid.']);
    }

    public function test_removing_a_photo_follows_the_policy_and_stays_on_its_moment(): void
    {
        Storage::fake('s3');
        $event = $this->moment();
        $other = $this->moment();
        $photo = $event->addMedia(UploadedFile::fake()->image('a.jpg'))->toMediaCollection('photos');
        $elsewhere = $other->addMedia(UploadedFile::fake()->image('b.jpg'))->toMediaCollection('photos');

        HouseholdServer::actingAs($this->ravi)->tool(HistoryRemoveMedia::class, ['moment' => $event->id, 'media' => $elsewhere->id])
            ->assertHasErrors(['That moment has no photo or video with that id.']);
        HouseholdServer::actingAs($this->meera)->tool(HistoryRemoveMedia::class, ['moment' => $event->id, 'media' => $photo->id])
            ->assertHasErrors(['This action is unauthorized.']);

        HouseholdServer::actingAs($this->ravi)->tool(HistoryRemoveMedia::class, ['moment' => $event->id, 'media' => $photo->id])->assertOk();
        $this->assertSame(0, $event->fresh()->getMedia('photos')->count());
        $this->assertSame(1, $other->fresh()->getMedia('photos')->count());
    }

    public function test_the_upload_link_opens_the_moment_for_whoever_may_add_photos(): void
    {
        $event = $this->moment();

        HouseholdServer::actingAs($this->ravi)->tool(HistoryUploadLink::class, ['moment' => $event->id])
            ->assertOk()
            ->assertStructuredContentPath('url', url("/apps/our-history?moment={$event->id}&add=photos"));

        HouseholdServer::actingAs($this->meera)->tool(HistoryUploadLink::class, ['moment' => $event->id])
            ->assertHasErrors(['This action is unauthorized.']);
    }
}
