<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\IssueCoupon;
use App\MiniApps\Mailbox\Http\Resources\CouponResource;
use App\MiniApps\Mailbox\Models\Coupon;
use App\MiniApps\Mailbox\Support\EntryTypes;
use App\Shell\Mcp\RuleSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('exchange_send_coupon')]
#[Description('Send a coupon (a favour the member promises) to one or more others; each gets their own and is told.')]
class ExchangeSendCoupon extends ExchangeTool
{
    protected const TYPE = EntryTypes::COUPONS;

    private const FIELDS = [
        'title' => 'What the favour is, e.g. "One foot massage".',
        'description' => 'Any terms or detail.',
        'quantity' => 'How many times it can be redeemed (1 to 20).',
        'expires_at' => 'The last day it can be used (YYYY-MM-DD), not before today. Leave out for never.',
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'recipient_ids' => $this->recipients($schema),
            ...RuleSchema::from($schema, IssueCoupon::rules(), self::FIELDS),
        ];
    }

    public function handle(Request $request, IssueCoupon $action): ResponseFactory
    {
        $coupons = $action(Arr::only($request->all(), ['recipient_ids', ...array_keys(IssueCoupon::rules())]), $this->actor($request));

        return Response::structured(['coupons' => $coupons->map(fn (Coupon $coupon) => app(CouponResource::class)($coupon->load(['issuer', 'recipient'])))->values()->all()]);
    }
}
