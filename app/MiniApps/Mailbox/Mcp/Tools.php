<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\Shell\Services\McpTools;

/** What an assistant can do in Exchange, and which of the room's routes each tool stands for. */
final class Tools
{
    public static function register(McpTools $mcp): void
    {
        // shortcut: Exchange's tools aren't written yet, so every route waits; replace these
        // skips with tools as the room moves onto actions.
        foreach ([
            'GET apps/our-exchange/flowers',
            'GET apps/our-exchange/messages',
            'apps.our-exchange.citations.destroy',
            'apps.our-exchange.citations.index',
            'apps.our-exchange.citations.pay',
            'apps.our-exchange.citations.show',
            'apps.our-exchange.citations.store',
            'apps.our-exchange.coupons.cancel',
            'apps.our-exchange.coupons.destroy',
            'apps.our-exchange.coupons.fulfill',
            'apps.our-exchange.coupons.index',
            'apps.our-exchange.coupons.request',
            'apps.our-exchange.coupons.show',
            'apps.our-exchange.coupons.store',
            'apps.our-exchange.expenses.balances',
            'apps.our-exchange.expenses.destroy',
            'apps.our-exchange.expenses.groups.archive',
            'apps.our-exchange.expenses.groups.destroy',
            'apps.our-exchange.expenses.groups.export',
            'apps.our-exchange.expenses.groups.order',
            'apps.our-exchange.expenses.groups.show',
            'apps.our-exchange.expenses.groups.store',
            'apps.our-exchange.expenses.groups.unarchive',
            'apps.our-exchange.expenses.groups.update',
            'apps.our-exchange.expenses.index',
            'apps.our-exchange.expenses.refunds.store',
            'apps.our-exchange.expenses.restore',
            'apps.our-exchange.expenses.settle',
            'apps.our-exchange.expenses.settlements.store',
            'apps.our-exchange.expenses.show',
            'apps.our-exchange.expenses.store',
            'apps.our-exchange.expenses.update',
            'apps.our-exchange.landing',
            'apps.our-exchange.postcards.destroy',
            'apps.our-exchange.postcards.generate',
            'apps.our-exchange.postcards.index',
            'apps.our-exchange.postcards.prompts.destroy',
            'apps.our-exchange.postcards.prompts.store',
            'apps.our-exchange.postcards.store',
        ] as $route) {
            $mcp->skip($route, 'not yet: Exchange\'s tools come next');
        }
    }
}
