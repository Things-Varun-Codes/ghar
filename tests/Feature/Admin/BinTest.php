<?php

namespace Tests\Feature\Admin;

use App\MiniApps\Corner\Actions\CreateList;
use App\MiniApps\Corner\Actions\DeleteList;
use App\MiniApps\Corner\Models\CornerList;
use App\MiniApps\Corner\Models\Item;
use App\MiniApps\Mailbox\Models\Coupon;
use App\MiniApps\Mailbox\Models\Postcard;
use App\Shell\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BinTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Rao']);
    }

    public function test_the_admin_sees_who_sent_private_mail_but_never_what_it_says(): void
    {
        $ravi = User::factory()->create(['name' => 'Ravi Rao']);
        $meera = User::factory()->create(['name' => 'Meera Rao']);
        $postcard = Postcard::factory()->written('A secret note')->to($meera)->create(['sender_id' => $ravi->id, 'prompt' => 'A secret prompt']);
        $coupon = Coupon::factory()->create(['issuer_id' => $ravi->id, 'recipient_id' => $meera->id, 'title' => 'Secret coupon', 'description' => 'Secret details']);
        $postcard->delete();
        $coupon->delete();

        $response = $this->actingAs($this->admin)->get(route('admin.bin.index'))->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Shell/Pages/Admin/Bin')
            ->where('entries.0.description', 'From Ravi to Meera')
            ->where('entries.1.description', 'From Ravi to Meera')
            ->etc());
        $this->assertStringNotContainsString('secret', strtolower((string) json_encode($response->viewData('page')['props']['entries'])));
    }

    public function test_restoring_a_list_brings_back_what_went_with_it_and_nothing_deleted_before(): void
    {
        $list = CornerList::factory()->create(['created_by_user_id' => $this->admin->id]);
        $earlier = Item::factory()->create(['list_id' => $list->id]);
        $kept = Item::factory()->create(['list_id' => $list->id]);
        $earlier->delete();
        $this->travel(1)->minutes();
        app(DeleteList::class)($list, $this->admin);

        $this->assertSoftDeleted($kept);
        // Items wait for their list: only the list is listed.
        $this->actingAs($this->admin)->get(route('admin.bin.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('entries', 1)
                ->where('entries.0.kind', 'shelf.list'));

        $this->actingAs($this->admin)
            ->post(route('admin.bin.restore', ['kind' => 'shelf.list', 'id' => $list->id]))
            ->assertRedirect(route('admin.bin.index'));

        $this->assertNotSoftDeleted($list);
        $this->assertNotSoftDeleted($kept);
        $this->assertSoftDeleted($earlier);
        $this->actingAs($this->admin)->get(route('admin.bin.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('entries', 1)
                ->where('entries.0.id', $earlier->id));
    }

    public function test_an_item_whose_link_was_added_again_is_not_restored_over_it(): void
    {
        $old = Item::factory()->link('https://example.com/song')->create();
        $old->delete();
        Item::factory()->link('https://example.com/song')->create(['list_id' => $old->list_id]);

        $this->actingAs($this->admin)
            ->post(route('admin.bin.restore', ['kind' => 'shelf.item', 'id' => $old->id]))
            ->assertSessionHasErrors('restore');

        $this->assertSoftDeleted($old);
    }

    public function test_restoring_what_is_not_in_the_bin_is_not_found(): void
    {
        $live = Item::factory()->create();

        $this->actingAs($this->admin)->post(route('admin.bin.restore', ['kind' => 'shelf.item', 'id' => $live->id]))->assertNotFound();
        $this->actingAs($this->admin)->post(route('admin.bin.restore', ['kind' => 'nope', 'id' => 1]))->assertNotFound();
    }

    public function test_a_list_in_the_bin_keeps_its_address(): void
    {
        $list = CornerList::factory()->create(['slug' => 'books']);
        $list->delete();

        $this->assertSame('books-2', app(CreateList::class)->slugFor('Books'));
    }
}
