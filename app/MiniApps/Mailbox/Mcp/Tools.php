<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Support\EntryTypes;
use App\Shell\Services\McpTools;

/** What an assistant can do in Exchange, and which of the room's routes each tool stands for. */
final class Tools
{
    public static function register(McpTools $mcp): void
    {
        $room = EntryTypes::ROOM;
        $routes = 'apps.our-exchange.';

        $mcp->skip("{$routes}landing", 'the doors to each kind of entry; each has its own list tool');

        $mcp->register($room, ExchangePostcards::class, "{$routes}postcards.index", 'GET apps/our-exchange/flowers', 'GET apps/our-exchange/messages');
        $mcp->register($room, ExchangeSendPostcard::class, "{$routes}postcards.store");
        $mcp->register($room, ExchangeDeletePostcard::class, "{$routes}postcards.destroy");
        $mcp->skip("{$routes}postcards.generate", 'pictures cost money and the member should see one before it is sent: they are made on the page');
        $mcp->skip("{$routes}postcards.prompts.store", 'saved prompts are for making pictures, which happens on the page');
        $mcp->skip("{$routes}postcards.prompts.destroy", 'saved prompts are for making pictures, which happens on the page');

        $mcp->register($room, ExchangeCoupons::class, "{$routes}coupons.index");
        $mcp->register($room, ExchangeCoupon::class, "{$routes}coupons.show");
        $mcp->register($room, ExchangeSendCoupon::class, "{$routes}coupons.store");
        $mcp->register($room, ExchangeCouponStep::class, "{$routes}coupons.request", "{$routes}coupons.cancel", "{$routes}coupons.fulfill");
        $mcp->register($room, ExchangeWithdrawCoupon::class, "{$routes}coupons.destroy");

        $mcp->register($room, ExchangeCitations::class, "{$routes}citations.index");
        $mcp->register($room, ExchangeCitation::class, "{$routes}citations.show");
        $mcp->register($room, ExchangeIssueCitation::class, "{$routes}citations.store");
        $mcp->register($room, ExchangePayCitation::class, "{$routes}citations.pay");
        $mcp->register($room, ExchangeWithdrawCitation::class, "{$routes}citations.destroy");

        $mcp->register($room, ExchangeExpenseGroups::class, "{$routes}expenses.index");
        $mcp->register($room, ExchangeBalances::class, "{$routes}expenses.balances");
        $mcp->register($room, ExchangeExpenseGroup::class, "{$routes}expenses.groups.show", "{$routes}expenses.groups.export");
        $mcp->register($room, ExchangeExpense::class, "{$routes}expenses.show");
        $mcp->register($room, ExchangeAddExpense::class, "{$routes}expenses.store");
        $mcp->register($room, ExchangeUpdateExpense::class, "{$routes}expenses.update");
        $mcp->register($room, ExchangeDeleteExpense::class, "{$routes}expenses.destroy", "{$routes}expenses.restore");
        $mcp->register($room, ExchangeRefund::class, "{$routes}expenses.refunds.store");
        $mcp->register($room, ExchangeRecordPayment::class, "{$routes}expenses.settlements.store");
        $mcp->register($room, ExchangeSettleUp::class, "{$routes}expenses.settle");
        $mcp->register($room, ExchangeCreateGroup::class, "{$routes}expenses.groups.store");
        $mcp->register($room, ExchangeUpdateGroup::class, "{$routes}expenses.groups.update");
        $mcp->register($room, ExchangeArchiveGroup::class, "{$routes}expenses.groups.archive", "{$routes}expenses.groups.unarchive");
        $mcp->register($room, ExchangeDeleteGroup::class, "{$routes}expenses.groups.destroy");
        $mcp->skip("{$routes}expenses.groups.order", 'the order groups show in, for one person\'s screen');
    }
}
