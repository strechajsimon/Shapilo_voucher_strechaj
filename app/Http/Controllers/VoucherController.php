<?php

namespace App\Http\Controllers;

use App\Exceptions\VoucherException;
use App\Models\Shop;
use App\Models\Voucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoucherController extends Controller
{
    // €10 000 in cents. Sanity cap against typos (amount in euros sent as cents ×100 etc.).
    private const MAX_AMOUNT = 1_000_000;

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            // "today" in the same timezone isExpired() uses, otherwise a voucher can be born expired around midnight.
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.now(Voucher::TIMEZONE)->toDateString()],
        ]);

        // ponytail: 80-bit codes, a collision just hits the unique index (500); add a retry loop if it ever happens.
        $voucher = $this->shop($request)->vouchers()->create([
            'code' => Voucher::generateCode(),
            'initial_amount' => $data['amount'],
            'balance' => $data['amount'],
            'expires_on' => $data['expires_on'] ?? null,
        ]);

        return response()->json($voucher->refresh()->toApi(), 201);
    }

    public function show(Request $request, string $code): JsonResponse
    {
        $voucher = $this->find($request, $code);

        return response()->json($voucher->toApi() + [
            // amount 0 = "cancelled before charged" marker, not a use of the voucher
            'redemptions' => $voucher->redemptions()->where('amount', '>', 0)->oldest('id')->get()->map->toApi(),
        ]);
    }

    public function block(Request $request, string $code): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $voucher = $this->find($request, $code);

        if ($voucher->blocked_at === null) {
            $voucher->forceFill(['blocked_at' => now(), 'blocked_reason' => $data['reason'] ?? null])->save();
        }

        return response()->json($voucher->toApi());
    }

    public function redeem(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'order_number' => ['required', 'string', 'max:64'],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
        ]);

        $redemption = $this->find($request, $code)->redeem($data['order_number'], $data['amount']);

        return response()->json([
            'order_number' => $redemption->order_number,
            'currency' => 'EUR',
            'requested_amount' => $redemption->requested_amount,
            'deducted' => $redemption->amount,
            'balance' => $redemption->balance_after,
            'redeemed_at' => $redemption->created_at->toIso8601String(),
        ], $redemption->wasRecentlyCreated ? 201 : 200);
    }

    public function refund(Request $request, string $code): JsonResponse
    {
        $data = $request->validate(['order_number' => ['required', 'string', 'max:64']]);

        $voucher = $this->find($request, $code);
        $redemption = $voucher->refund($data['order_number']);

        return response()->json([
            'order_number' => $redemption->order_number,
            'currency' => 'EUR',
            'refunded' => $redemption->amount,
            'balance' => $voucher->balance,
            'refunded_at' => $redemption->refunded_at->toIso8601String(),
        ]);
    }

    private function shop(Request $request): Shop
    {
        return $request->attributes->get('shop');
    }

    /** Always through the authenticated shop: another shop's code is indistinguishable from a wrong one. */
    private function find(Request $request, string $code): Voucher
    {
        return $this->shop($request)->vouchers()->where('code', Voucher::normalizeCode($code))->first()
            ?? throw new VoucherException('voucher_not_found', 'Voucher not found.', 404);
    }
}
