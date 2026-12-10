<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\WithdrawCoupon;
use App\MiniApps\Mailbox\Models\Coupon;
use App\MiniApps\Mailbox\Support\EntryTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('exchange_withdraw_coupon')]
#[Description('Withdraw a coupon the member issued, before it is requested. Ask the member first.')]
#[IsDestructive]
class ExchangeWithdrawCoupon extends ExchangeTool
{
    protected const TYPE = EntryTypes::COUPONS;

    public function schema(JsonSchema $schema): array
    {
        return ['coupon' => $schema->integer()->description('The coupon\'s id.')->required()];
    }

    public function handle(Request $request, WithdrawCoupon $action): Response
    {
        $viewer = $this->actor($request);
        $action($this->find(Coupon::query()->visibleTo($viewer)->with(['issuer', 'recipient']), $request->get('coupon'), 'coupon'), $viewer);

        return Response::text('Withdrew the coupon.');
    }
}
