<?php

namespace Tests\Feature\Mailbox;

use App\MiniApps\Mailbox\Models\Citation;
use App\MiniApps\Mailbox\Models\Coupon;
use App\MiniApps\Mailbox\Models\Postcard;
use App\MiniApps\Mailbox\Support\DashboardFeed;
use App\MiniApps\Mailbox\Support\MailboxSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SeedsPair;
use Tests\TestCase;

/** Alice has left the household; Bob keeps what passed between them. */
class MailWithFormerMemberTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPair;

    public function test_their_note_stays_and_names_them_as_deleted(): void
    {
        [$alice, $bob] = $this->seedPair();
        Postcard::factory()->written('Water the plant')->to($bob)->create(['sender_id' => $alice->id]);
        $alice->forceFill(['removed_at' => now()])->save();

        $this->actingAs($bob)->get('/apps/our-exchange/postcards')->assertOk()
            ->assertInertia(fn ($page) => $page->where('postcards.data.0.sender.name', 'Alice (deleted)'));
    }

    public function test_a_coupon_from_them_can_no_longer_be_requested(): void
    {
        Notification::fake();
        [$alice, $bob] = $this->seedPair();
        $coupon = Coupon::factory()->create(['issuer_id' => $alice->id, 'recipient_id' => $bob->id, 'expires_at' => null]);
        $alice->forceFill(['removed_at' => now()])->save();

        $this->actingAs($bob)->patch("/apps/our-exchange/coupons/{$coupon->id}/request")->assertForbidden();
        $this->assertSame(Coupon::STATUS_ISSUED, $coupon->refresh()->status);
    }

    public function test_a_request_from_them_can_no_longer_be_fulfilled(): void
    {
        Notification::fake();
        [$alice, $bob] = $this->seedPair();
        $coupon = Coupon::factory()->requested()->create(['issuer_id' => $bob->id, 'recipient_id' => $alice->id]);
        $alice->forceFill(['removed_at' => now()])->save();

        $this->actingAs($bob)->patch("/apps/our-exchange/coupons/{$coupon->id}/fulfill")->assertForbidden();
    }

    public function test_what_nobody_can_act_on_any_more_stops_waiting_on_bob(): void
    {
        Notification::fake();
        [$alice, $bob] = $this->seedPair();
        Citation::factory()->create(['issuer_id' => $alice->id, 'recipient_id' => $bob->id]);
        Coupon::factory()->requested()->create(['issuer_id' => $bob->id, 'recipient_id' => $alice->id]);

        $waiting = fn (): array => [
            'citations' => MailboxSummary::forUser($bob)['citations_action_needed'],
            'coupons' => MailboxSummary::forUser($bob)['coupons_action_needed'],
            'home' => count(array_filter(DashboardFeed::forUser($bob), fn (array $row): bool => $row['kind'] === 'needs')),
        ];

        $this->assertSame(['citations' => 1, 'coupons' => 1, 'home' => 2], $waiting());

        $alice->forceFill(['removed_at' => now()])->save();

        $this->assertSame(['citations' => 0, 'coupons' => 0, 'home' => 0], $waiting());
    }

    public function test_a_citation_from_them_can_no_longer_be_paid(): void
    {
        Notification::fake();
        [$alice, $bob] = $this->seedPair();
        $citation = Citation::factory()->create(['issuer_id' => $alice->id, 'recipient_id' => $bob->id]);
        $alice->forceFill(['removed_at' => now()])->save();

        $this->actingAs($bob)->patch("/apps/our-exchange/citations/{$citation->id}/pay")->assertForbidden();
        $this->assertSame(Citation::STATUS_ISSUED, $citation->refresh()->status);
    }
}
