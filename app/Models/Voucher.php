<?php

namespace App\Models;

use App\Exceptions\VoucherException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Voucher extends Model
{
    /** No 0/O, 1/I – codes are retyped by people from a printed card. 32^16 = 80 bits, not guessable. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    // ponytail: one timezone for "is it expired today", add shops.timezone when shops outside SK/CZ appear.
    public const TIMEZONE = 'Europe/Bratislava';

    protected $fillable = ['code', 'initial_amount', 'balance', 'expires_on'];

    protected $casts = [
        'initial_amount' => 'integer',
        'balance' => 'integer',
        'expires_on' => 'date',
        'blocked_at' => 'datetime',
    ];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(Redemption::class);
    }

    public static function generateCode(): string
    {
        $code = '';
        for ($i = 0; $i < 16; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /** "abcd-efgh ijkl" and "ABCDEFGHIJKL" are the same code. */
    public static function normalizeCode(string $code): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
    }

    public function formattedCode(): string
    {
        return implode('-', str_split($this->code, 4));
    }

    /** The voucher is valid through the whole expiry day. */
    public function isExpired(): bool
    {
        return $this->expires_on !== null
            && $this->expires_on->toDateString() < now(self::TIMEZONE)->toDateString();
    }

    public function status(): string
    {
        return match (true) {
            $this->blocked_at !== null => 'blocked',
            $this->isExpired() => 'expired',
            $this->balance === 0 => 'used_up',
            default => 'active',
        };
    }

    /**
     * Deducts min(amount, balance). The order number is the idempotency key: a retried request
     * for the same order returns the original redemption instead of charging the voucher twice.
     */
    public function redeem(string $orderNumber, int $amount): Redemption
    {
        return DB::transaction(function () use ($orderNumber, $amount) {
            // Row lock serialises all balance changes of this voucher (two tills, same card, same second).
            $voucher = static::whereKey($this->id)->lockForUpdate()->firstOrFail();

            $existing = $voucher->redemptions()->where('order_number', $orderNumber)->first();
            if ($existing) {
                if ($existing->refunded_at !== null) {
                    throw new VoucherException('order_refunded', 'This order was already refunded to the voucher.', 409);
                }
                if ($existing->requested_amount !== $amount) {
                    throw new VoucherException('order_conflict', 'This order was already redeemed with a different amount.', 409);
                }

                return $existing;
            }

            match ($voucher->status()) {
                'blocked' => throw new VoucherException('voucher_blocked', 'Voucher is blocked.'),
                'expired' => throw new VoucherException('voucher_expired', 'Voucher has expired.'),
                'used_up' => throw new VoucherException('voucher_used_up', 'Voucher has no remaining balance.'),
                'active' => null,
            };

            $deducted = min($amount, $voucher->balance);
            $voucher->balance -= $deducted;
            $voucher->save();
            $this->balance = $voucher->balance;

            return $voucher->redemptions()->create([
                'order_number' => $orderNumber,
                'requested_amount' => $amount,
                'amount' => $deducted,
                'balance_after' => $voucher->balance,
            ]);
        });
    }

    /**
     * Returns the whole redeemed amount of a cancelled order. Idempotent: a second call is a no-op.
     * Works on blocked/expired vouchers too – it is the customer's money, the block still applies.
     */
    public function refund(string $orderNumber): Redemption
    {
        $redemption = DB::transaction(function () use ($orderNumber) {
            $voucher = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $this->balance = $voucher->balance;

            $redemption = $voucher->redemptions()->where('order_number', $orderNumber)->first();

            if ($redemption === null) {
                // Cancel overtook a redeem still in flight: leave a zero-amount "cancelled" marker so the late
                // redeem gets 409 order_refunded instead of charging a cancelled order.
                $voucher->redemptions()->create([
                    'order_number' => $orderNumber,
                    'requested_amount' => 0,
                    'amount' => 0,
                    'balance_after' => $voucher->balance,
                    'refunded_at' => now(),
                ]);

                return null;
            }

            if ($redemption->amount === 0) {
                return null; // marker from an earlier cancel, nothing was ever charged
            }

            if ($redemption->refunded_at === null) {
                $voucher->balance += $redemption->amount;
                $voucher->save();
                $redemption->update(['refunded_at' => now()]);
            }
            $this->balance = $voucher->balance;

            return $redemption;
        });

        // Thrown after commit, so the marker above is kept.
        return $redemption ?? throw new VoucherException('redemption_not_found', 'This voucher was not used on this order.', 404);
    }

    public function toApi(): array
    {
        return [
            'code' => $this->formattedCode(),
            'status' => $this->status(),
            'currency' => 'EUR',
            'initial_amount' => $this->initial_amount,
            'balance' => $this->balance,
            'expires_on' => $this->expires_on?->toDateString(),
            'blocked_at' => $this->blocked_at?->toIso8601String(),
            'blocked_reason' => $this->blocked_reason,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
