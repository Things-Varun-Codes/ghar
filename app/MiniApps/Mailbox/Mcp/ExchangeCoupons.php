<?php

namespace App\MiniApps\Mailbox\Mcp;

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
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('exchange_coupons')]
#[Description('Coupons (favours to redeem) the member received or issued, newest first, 20 at a time.')]
#[IsReadOnly]
class ExchangeCoupons extends ExchangeTool
{
    protected const TYPE = EntryTypes::COUPONS;

    public function schema(JsonSchema $schema): array
    {
        return [
            'tab' => $schema->string()->enum(['received', 'issued'])->description('Defaults to received.'),
            'q' => $schema->string()->description('Words to find in the title or description.'),
            'cursor' => $schema->string()->description('next_cursor from the previous page.'),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $input = $request->validate([
            'tab' => ['nullable', Rule::in(['received', 'issued'])],
            'q' => ['nullable', 'string', 'max:200'],
            'cursor' => ['nullable', 'string'],
        ]);
        $viewer = $this->actor($request);

        $query = ($input['tab'] ?? null) === 'issued' ? Coupon::query()->issuedBy($viewer) : Coupon::query()->receivedBy($viewer);

        $page = $this->page($query->with(['issuer', 'recipient']), 'issued_at', ['title', 'description'], $input['q'] ?? null, $input['cursor'] ?? null,
            fn (Coupon $coupon) => app(CouponResource::class)($coupon));

        return Response::structured(['coupons' => $page['items'], 'next_cursor' => $page['next_cursor']]);
    }
}
