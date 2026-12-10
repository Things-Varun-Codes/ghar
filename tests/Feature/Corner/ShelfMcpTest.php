<?php

namespace Tests\Feature\Corner;

use App\MiniApps\Corner\Mcp\ShelfAddItem;
use App\MiniApps\Corner\Mcp\ShelfCreateList;
use App\MiniApps\Corner\Mcp\ShelfDeleteItem;
use App\MiniApps\Corner\Mcp\ShelfDeleteList;
use App\MiniApps\Corner\Mcp\ShelfItem;
use App\MiniApps\Corner\Mcp\ShelfListItems;
use App\MiniApps\Corner\Mcp\ShelfLists;
use App\MiniApps\Corner\Mcp\ShelfMarkDone;
use App\MiniApps\Corner\Mcp\ShelfUpdateItem;
use App\MiniApps\Corner\Mcp\ShelfUpdateList;
use App\MiniApps\Corner\Models\CornerList;
use App\MiniApps\Corner\Models\Item;
use App\Shell\Mcp\HouseholdServer;
use App\Shell\Models\User;
use App\Shell\Notifications\GenericPushNotification;
use App\Shell\Support\Limits;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Corner\Concerns\MakesCornerLists;
use Tests\Feature\Shell\Concerns\FakesPublicDns;
use Tests\TestCase;

/** An assistant does on the Shelf what its member could, through the same actions. */
class ShelfMcpTest extends TestCase
{
    use FakesPublicDns;
    use MakesCornerLists;
    use RefreshDatabase;

    private User $ravi;

    private User $meera;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->ravi = User::factory()->create(['name' => 'Ravi Rao']);
        $this->meera = User::factory()->create(['name' => 'Meera Rao']);
    }

    public function test_it_reads_the_lists_a_list_and_an_item(): void
    {
        $movies = $this->movies();
        $item = $this->itemIn($movies, $this->ravi, ['title' => 'Inception']);
        $this->itemIn($movies, $this->ravi, ['title' => 'Arrival']);

        HouseholdServer::actingAs($this->meera)->tool(ShelfLists::class)
            ->assertOk()
            ->assertStructuredContentPath('lists.0.slug', 'movies')
            ->assertStructuredContentPath('lists.0.count', 2);

        HouseholdServer::actingAs($this->meera)->tool(ShelfListItems::class, ['list' => 'movies', 'q' => 'incep'])
            ->assertOk()
            ->assertStructuredContentCount(1, 'items')
            ->assertStructuredContentPath('items.0.title', 'Inception')
            ->assertStructuredContentPath('items.0.addedBy.name', 'Ravi');

        HouseholdServer::actingAs($this->meera)->tool(ShelfItem::class, ['item' => $item->id])
            ->assertOk()
            ->assertStructuredContentPath('list', 'movies')
            ->assertStructuredContentPath('can.delete', false);

        HouseholdServer::actingAs($this->meera)->tool(ShelfListItems::class, ['list' => 'nope'])
            ->assertHasErrors(['There is no list with that slug']);
    }

    public function test_it_pages_through_a_long_list(): void
    {
        $songs = $this->songs();
        Item::factory()->count(55)->create(['list_id' => $songs->id, 'added_by_user_id' => $this->ravi->id]);

        $first = HouseholdServer::actingAs($this->meera)->tool(ShelfListItems::class, ['list' => 'songs'])
            ->assertStructuredContentCount(50, 'items');
        $cursor = null;
        $first->assertStructuredContent(function ($json) use (&$cursor) {
            $cursor = $json->toArray()['next_cursor'];

            return $json->etc();
        });

        HouseholdServer::actingAs($this->meera)->tool(ShelfListItems::class, ['list' => 'songs', 'cursor' => $cursor])
            ->assertStructuredContentCount(5, 'items')
            ->assertStructuredContentPath('next_cursor', null);
    }

    public function test_adding_goes_through_the_action_and_tells_the_household(): void
    {
        Notification::fake();
        $this->movies()->update(['notify_on_add' => true]);

        HouseholdServer::actingAs($this->meera)->tool(ShelfAddItem::class, ['list' => 'movies', 'title' => 'Dune', 'notes' => 'In the cinema'])
            ->assertOk()
            ->assertStructuredContentPath('title', 'Dune')
            ->assertStructuredContentPath('addedBy.name', 'Meera');

        $this->assertSame($this->meera->id, Item::query()->sole()->added_by_user_id);
        Notification::assertSentTo($this->ravi, GenericPushNotification::class);

        HouseholdServer::actingAs($this->meera)->tool(ShelfAddItem::class, ['list' => 'movies'])
            ->assertHasErrors(['Give it a name, or paste a link to take one from.']);
    }

    public function test_changing_keeps_what_isnt_sent_and_follows_the_policy(): void
    {
        $item = $this->itemIn($this->activities(), $this->ravi, ['title' => 'Beach trip', 'notes' => 'Bring towels']);

        HouseholdServer::actingAs($this->ravi)->tool(ShelfUpdateItem::class, ['item' => $item->id, 'title' => 'Beach day'])
            ->assertOk()
            ->assertStructuredContentPath('title', 'Beach day')
            ->assertStructuredContentPath('notes', 'Bring towels');

        HouseholdServer::actingAs($this->meera)->tool(ShelfUpdateItem::class, ['item' => $item->id, 'title' => 'Mine now'])
            ->assertHasErrors(['This action is unauthorized.']);
        HouseholdServer::actingAs($this->meera)->tool(ShelfDeleteItem::class, ['item' => $item->id])
            ->assertHasErrors(['This action is unauthorized.']);

        $this->assertSame('Beach day', $item->fresh()->title);
    }

    public function test_marking_done_sets_the_state_asked_for(): void
    {
        $item = $this->itemIn($this->movies(), $this->ravi);

        HouseholdServer::actingAs($this->meera)->tool(ShelfMarkDone::class, ['item' => $item->id, 'done' => true])
            ->assertStructuredContentPath('is_done', true);
        HouseholdServer::actingAs($this->meera)->tool(ShelfMarkDone::class, ['item' => $item->id, 'done' => true])
            ->assertStructuredContentPath('is_done', true);
        $this->assertSame($this->meera->id, $item->fresh()->done_by_user_id);

        HouseholdServer::actingAs($this->meera)->tool(ShelfMarkDone::class, ['item' => $item->id, 'done' => false])
            ->assertStructuredContentPath('is_done', false);
    }

    public function test_marking_done_on_a_per_person_list_is_the_members_own(): void
    {
        $songs = $this->songs();
        $songs->update(['done_per_person' => true]);
        $item = $this->itemIn($songs, $this->ravi);

        HouseholdServer::actingAs($this->meera)->tool(ShelfMarkDone::class, ['item' => $item->id, 'done' => true])
            ->assertStructuredContentPath('is_done', true);

        HouseholdServer::actingAs($this->ravi)->tool(ShelfItem::class, ['item' => $item->id])
            ->assertStructuredContentPath('is_done', false);
    }

    public function test_lists_are_made_changed_and_deleted(): void
    {
        HouseholdServer::actingAs($this->ravi)->tool(ShelfCreateList::class, [
            'name' => '  Board   games ', 'icon' => 'dices', 'done_label' => 'Played', 'todo_label' => 'To play',
            'done_icon' => 'check', 'notify_on_add' => false,
        ])->assertOk()->assertStructuredContentPath('slug', 'board-games')->assertStructuredContentPath('name', 'Board games');

        HouseholdServer::actingAs($this->ravi)->tool(ShelfUpdateList::class, ['list' => 'board-games', 'todo_label' => 'Not yet'])
            ->assertOk()
            ->assertStructuredContentPath('todo_label', 'Not yet')
            ->assertStructuredContentPath('done_label', 'Played');

        HouseholdServer::actingAs($this->meera)->tool(ShelfDeleteList::class, ['list' => 'board-games'])
            ->assertHasErrors(['This action is unauthorized.']);

        HouseholdServer::actingAs($this->ravi)->tool(ShelfDeleteList::class, ['list' => 'board-games'])
            ->assertOk()
            ->assertSee('Deleted Board games.');
        $this->assertSame(0, CornerList::query()->count());
    }

    public function test_a_new_link_is_read_afresh_rather_than_keeping_the_old_name(): void
    {
        $this->publicDns();
        Http::fake(['music.example.com/*' => Http::response('<html><head><meta property="og:title" content="Test Track"></head></html>', 200, ['Content-Type' => 'text/html'])]);
        $song = $this->itemIn($this->songs(), $this->ravi, ['url' => 'https://music.example.com/watch?v=old', 'title' => 'Old Title', 'notes' => 'Loud']);

        HouseholdServer::actingAs($this->ravi)->tool(ShelfUpdateItem::class, ['item' => $song->id, 'url' => 'https://music.example.com/watch?v=new'])
            ->assertOk()
            ->assertStructuredContentPath('title', 'Test Track')
            ->assertStructuredContentPath('notes', 'Loud');
    }

    public function test_an_assistant_spends_the_same_budget_as_the_page(): void
    {
        RateLimiter::for('corner-mutations', Limits::perUser(1));
        $movies = $this->movies();

        HouseholdServer::actingAs($this->meera)->tool(ShelfAddItem::class, ['list' => 'movies', 'title' => 'Dune'])->assertOk();
        HouseholdServer::actingAs($this->meera)->tool(ShelfAddItem::class, ['list' => 'movies', 'title' => 'Arrival'])
            ->assertHasErrors(['Too many changes at once.']);
        // Reading isn't a change.
        HouseholdServer::actingAs($this->meera)->tool(ShelfLists::class)->assertOk();

        $this->actingAs($this->meera)->post("/apps/our-shelf/{$movies->slug}", ['title' => 'Her'])->assertTooManyRequests();
        $this->assertSame(1, Item::query()->count());
    }
}
