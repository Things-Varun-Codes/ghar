<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\CancelRequest;
use App\MiniApps\Mailbox\Actions\FulfillCoupon;
use App\MiniApps\Mailbox\Actions\RequestCoupon;
use App\MiniApps\Mailbox\Http\Resources\CouponResource;
use App\MiniApps\Mailbox\Models\Coupon;
use App\MiniApps\Mailbox\Support\EntryTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('exchange_coupon_step')]
#[Description('Move a coupon along: "request" redeems one (the member received it; the issuer is told), "cancel_request" takes that back, "fulfill" marks a request done (the member issued it; the recipient is told). exchange_coupon\'s available_actions says which the member can take.')]
class ExchangeCouponStep extends ExchangeTool
{
    protected const TYPE = EntryTypes::COUPONS;

    private const STEPS = [
        'request' => RequestCoupon::class,
        'cancel_request' => CancelRequest::class,
        'fulfill' => FulfillCoupon::class,
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'coupon' => $schema->integer()->description('The coupon\'s id.')->required(),
            'step' => $schema->string()->enum(array_keys(self::STEPS))->required(),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $step = $request->validate(['step' => ['required', Rule::in(array_keys(self::STEPS))]])['step'];
        $viewer = $this->actor($request);
        $coupon = $this->find(Coupon::query()->visibleTo($viewer)->with(['issuer', 'recipient']), $request->get('coupon'), 'coupon');

        $coupon = app(self::STEPS[$step])($coupon, $viewer);

        return Response::structured(app(CouponResource::class)($coupon->load(['issuer', 'recipient'])));
    }
}
