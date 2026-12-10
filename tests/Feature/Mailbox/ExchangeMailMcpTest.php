<?php

namespace Tests\Feature\Mailbox;

use App\MiniApps\Mailbox\Mcp\ExchangeCitation;
use App\MiniApps\Mailbox\Mcp\ExchangeCitations;
use App\MiniApps\Mailbox\Mcp\ExchangeCoupon;
use App\MiniApps\Mailbox\Mcp\ExchangeCoupons;
use App\MiniApps\Mailbox\Mcp\ExchangeCouponStep;
use App\MiniApps\Mailbox\Mcp\ExchangeDeletePostcard;
use App\MiniApps\Mailbox\Mcp\ExchangeIssueCitation;
use App\MiniApps\Mailbox\Mcp\ExchangePayCitation;
use App\MiniApps\Mailbox\Mcp\ExchangePostcards;
use App\MiniApps\Mailbox\Mcp\ExchangeSendCoupon;
use App\MiniApps\Mailbox\Mcp\ExchangeSendPostcard;
use App\MiniApps\Mailbox\Mcp\ExchangeWithdrawCitation;
use App\MiniApps\Mailbox\Mcp\ExchangeWithdrawCoupon;
use App\MiniApps\Mailbox\Models\Citation;
use App\MiniApps\Mailbox\Models\Coupon;
use App\MiniApps\Mailbox\Models\Postcard;
use App\Shell\Mcp\HouseholdServer;
use App\Shell\Models\User;
use App\Shell\Notifications\GenericPushNotification;
use App\Shell\Services\Rooms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** An assistant handles the member's own mail, never anyone else's, and reading isn't opening. */
class ExchangeMailMcpTest extends TestCase
{
    use RefreshDatabase;

    private User $ravi;

    private User $meera;

    private User $kabir;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->ravi = User::factory()->create(['name' => 'Ravi Rao']);
        $this->meera = User::factory()->create(['name' => 'Meera Rao']);
        $this->kabir = User::factory()->create(['name' => 'Kabir Rao']);
    }

    public function test_reading_postcards_leaves_them_unread_and_shows_only_the_members_own(): void
    {
        $postcard = Postcard::factory()->written('Wish you were here')->to($this->meera)->create(['sender_id' => $this->ravi->id]);

        HouseholdServer::actingAs($this->meera)->tool(ExchangePostcards::class)
            ->assertOk()
            ->assertStructuredContentPath('postcards.0.note', 'Wish you were here')
            ->assertStructuredContentPath('postcards.0.is_unread', true);
        $this->assertNull($postcard->readAtFor($this->meera));

        HouseholdServer::actingAs($this->ravi)->tool(ExchangePostcards::class, ['tab' => 'sent'])
            ->assertStructuredContentCount(1, 'postcards');
        HouseholdServer::actingAs($this->kabir)->tool(ExchangePostcards::class)
            ->assertStructuredContentCount(0, 'postcards');
        HouseholdServer::actingAs($this->kabir)->tool(ExchangePostcards::class, ['tab' => 'sent'])
            ->assertStructuredContentCount(0, 'postcards');
    }

    public function test_sending_and_deleting_a_postcard(): void
    {
        HouseholdServer::actingAs($this->ravi)->tool(ExchangeSendPostcard::class, ['recipient_ids' => [$this->meera->id], 'note' => 'Back by six'])
            ->assertOk()
            ->assertStructuredContentPath('recipients.0.name', 'Meera');
        Notification::assertSentTo($this->meera, GenericPushNotification::class);
        Notification::assertNotSentTo($this->kabir, GenericPushNotification::class);
        $postcard = Postcard::query()->sole();

        HouseholdServer::actingAs($this->ravi)->tool(ExchangeSendPostcard::class, ['recipient_ids' => [$this->ravi->id], 'note' => 'Me'])
            ->assertHasErrors(['You can only send to other people in your household.']);

        HouseholdServer::actingAs($this->kabir)->tool(ExchangeDeletePostcard::class, ['postcard' => $postcard->id])
            ->assertHasErrors(['There is no postcard with that id that you sent or received.']);
        HouseholdServer::actingAs($this->meera)->tool(ExchangeDeletePostcard::class, ['postcard' => $postcard->id])
            ->assertHasErrors(['This action is unauthorized.']);
        HouseholdServer::actingAs($this->ravi)->tool(ExchangeDeletePostcard::class, ['postcard' => $postcard->id])->assertOk();
        $this->assertSame(0, Postcard::query()->count());
    }

    public function test_a_coupon_from_sending_to_fulfilling(): void
    {
        HouseholdServer::actingAs($this->ravi)->tool(ExchangeSendCoupon::class, [
            'recipient_ids' => [$this->meera->id], 'title' => 'One foot massage', 'quantity' => 2,
        ])
            ->assertOk()
            ->assertStructuredContentPath('coupons.0.title', 'One foot massage');
        $coupon = Coupon::query()->sole();

        HouseholdServer::actingAs($this->kabir)->tool(ExchangeCoupon::class, ['coupon' => $coupon->id])
            ->assertHasErrors(['There is no coupon with that id that you sent or received.']);
        HouseholdServer::actingAs($this->kabir)->tool(ExchangeCoupons::class, ['tab' => 'issued'])
            ->assertStructuredContentCount(0, 'coupons');

        HouseholdServer::actingAs($this->meera)->tool(ExchangeCoupon::class, ['coupon' => $coupon->id])
            ->assertStructuredContentPath('available_actions', ['request']);
        HouseholdServer::actingAs($this->meera)->tool(ExchangeCouponStep::class, ['coupon' => $coupon->id, 'step' => 'fulfill'])
            ->assertHasErrors(['This action is unauthorized.']);
        HouseholdServer::actingAs($this->meera)->tool(ExchangeCouponStep::class, ['coupon' => $coupon->id, 'step' => 'request'])
            ->assertOk()
            ->assertStructuredContentPath('status', Coupon::STATUS_REQUESTED);
        Notification::assertSentTo($this->ravi, GenericPushNotification::class);

        HouseholdServer::actingAs($this->ravi)->tool(ExchangeCouponStep::class, ['coupon' => $coupon->id, 'step' => 'fulfill'])
            ->assertOk()
            ->assertStructuredContentPath('remaining', 1);

        HouseholdServer::actingAs($this->meera)->tool(ExchangeWithdrawCoupon::class, ['coupon' => $coupon->id])
            ->assertHasErrors(['This action is unauthorized.']);
        HouseholdServer::actingAs($this->ravi)->tool(ExchangeWithdrawCoupon::class, ['coupon' => $coupon->id])->assertOk();
        $this->assertSame(0, Coupon::query()->count());
    }

    public function test_a_citation_from_issuing_to_paying(): void
    {
        HouseholdServer::actingAs($this->ravi)->tool(ExchangeIssueCitation::class, [
            'recipient_ids' => [$this->meera->id, $this->kabir->id], 'offence' => 'Last biscuit', 'penalty' => 'Buy more',
        ])
            ->assertOk()
            ->assertStructuredContentCount(2, 'citations');
        $citation = Citation::query()->where('recipient_id', $this->meera->id)->sole();

        HouseholdServer::actingAs($this->kabir)->tool(ExchangeCitation::class, ['citation' => $citation->id])
            ->assertHasErrors(['There is no citation with that id that you sent or received.']);
        HouseholdServer::actingAs($this->meera)->tool(ExchangeCitations::class)
            ->assertStructuredContentCount(1, 'citations')
            ->assertStructuredContentPath('citations.0.offence', 'Last biscuit');

        HouseholdServer::actingAs($this->meera)->tool(ExchangePayCitation::class, ['citation' => $citation->id])
            ->assertOk()
            ->assertStructuredContentPath('status', Citation::STATUS_PAID);
        Notification::assertSentTo($this->ravi, GenericPushNotification::class);

        HouseholdServer::actingAs($this->ravi)->tool(ExchangeWithdrawCitation::class, ['citation' => $citation->id])
            ->assertHasErrors(['This action is unauthorized.']);
    }

    public function test_a_kind_the_admin_turned_off_has_no_tools(): void
    {
        app(Rooms::class)->setOption('our-exchange', 'coupons', false);

        HouseholdServer::actingAs($this->meera)->tools()
            ->assertRegistered(ExchangePostcards::class)
            ->assertNotRegistered([ExchangeCoupons::class, ExchangeCouponStep::class]);
    }
}
