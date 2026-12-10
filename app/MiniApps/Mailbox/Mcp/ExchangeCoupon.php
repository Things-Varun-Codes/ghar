<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Http\Resources\CouponResource;
use App\MiniApps\Mailbox\Models\Coupon;
use App\MiniApps\Mailbox\Support\EntryTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('exchange_coupon')]
#[Description('One coupon the member received or issued: what it is for, how many are left, and what the member can do with it now (available_actions).')]
#[IsReadOnly]
class ExchangeCoupon extends ExchangeTool
{
    protected const TYPE = EntryTypes::COUPONS;

    public function schema(JsonSchema $schema): array
    {
        return ['coupon' => $schema->integer()->description('The coupon\'s id.')->required()];
    }

    public function handle(Request $request): ResponseFactory
    {
        $coupon = $this->find(Coupon::query()->visibleTo($this->actor($request))->with(['issuer', 'recipient']), $request->get('coupon'), 'coupon');

        return Response::structured(app(CouponResource::class)($coupon));
    }
}
