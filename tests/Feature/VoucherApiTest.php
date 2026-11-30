<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class VoucherApiTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->shop, $this->key] = $this->makeShop('ruza');
    }

    private function makeShop(string $slug): array
    {
        $shop = new Shop(['name' => ucfirst($slug), 'slug' => $slug]);
        $key = $shop->rotateApiKey();

        return [$shop, $key];
    }

    private function api(string $method, string $uri, array $data = [], ?string $key = null)
    {
        return $this->withToken($key ?? $this->key)->json($method, "/api/vouchers{$uri}", $data);
    }

    private function createVoucher(int $amount = 5000, ?string $expiresOn = null): string
    {
        return $this->api('POST', '', ['amount' => $amount, 'expires_on' => $expiresOn])->assertCreated()->json('code');
    }

    private function assertLedgerConsistent(string $code): void
    {
        $voucher = $this->shop->vouchers()->where('code', Voucher::normalizeCode($code))->first();
        $spent = $voucher->redemptions()->whereNull('refunded_at')->sum('amount');
        $this->assertSame($voucher->initial_amount - (int) $spent, $voucher->balance);
    }

    public function test_api_requires_a_valid_key(): void
    {
        $this->postJson('/api/vouchers', ['amount' => 100])->assertUnauthorized();
        $this->api('POST', '', ['amount' => 100], 'shp_wrong')->assertUnauthorized();
    }

    public function test_merchant_creates_voucher(): void
    {
        $response = $this->api('POST', '', ['amount' => 5000, 'expires_on' => '2099-12-31'])
            ->assertCreated()
            ->assertJson(['status' => 'active', 'currency' => 'EUR', 'initial_amount' => 5000, 'balance' => 5000, 'expires_on' => '2099-12-31']);

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}(-[A-Z2-9]{4}){3}$/', $response->json('code'));
    }

    public function test_create_validates_amount_and_expiry(): void
    {
        $this->api('POST', '', ['amount' => 0])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->api('POST', '', ['amount' => 12.5])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->api('POST', '', ['amount' => 100, 'expires_on' => '2000-01-01'])->assertUnprocessable()->assertJsonValidationErrors('expires_on');
    }

    public function test_redeem_deducts_up_to_the_balance(): void
    {
        $code = $this->createVoucher(5000);

        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 3000])
            ->assertCreated()->assertJson(['deducted' => 3000, 'balance' => 2000]);

        // Order costs more than what is left: take the rest, customer pays the difference.
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A2', 'amount' => 4000])
            ->assertCreated()->assertJson(['deducted' => 2000, 'balance' => 0]);

        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A3', 'amount' => 100])
            ->assertUnprocessable()->assertJson(['error' => 'voucher_used_up']);

        $this->assertLedgerConsistent($code);
    }

    public function test_retried_redeem_is_not_charged_twice(): void
    {
        $code = $this->createVoucher(5000);
        $first = $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 1000])->assertCreated()->json();

        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 1000])
            ->assertOk()->assertExactJson($first);

        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 9999])
            ->assertConflict()->assertJson(['error' => 'order_conflict']);

        $this->api('GET', "/{$code}")->assertJson(['balance' => 4000]);
    }

    public function test_refund_returns_money_once(): void
    {
        $code = $this->createVoucher(5000);
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 3000]);

        $this->api('POST', "/{$code}/refund", ['order_number' => 'A1'])->assertOk()->assertJson(['refunded' => 3000, 'balance' => 5000]);
        $this->api('POST', "/{$code}/refund", ['order_number' => 'A1'])->assertOk()->assertJson(['refunded' => 3000, 'balance' => 5000]);

        $this->api('POST', "/{$code}/refund", ['order_number' => 'NOPE'])->assertNotFound()->assertJson(['error' => 'redemption_not_found']);
        // A cancelled order cannot be charged again by a late retry.
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 3000])->assertConflict()->assertJson(['error' => 'order_refunded']);

        $this->assertLedgerConsistent($code);
    }

    public function test_cancel_that_overtakes_the_redeem_blocks_the_late_redeem(): void
    {
        $code = $this->createVoucher(5000);

        // Checkout's redeem is still in flight, the order gets cancelled first.
        $this->api('POST', "/{$code}/refund", ['order_number' => 'A1'])->assertNotFound()->assertJson(['error' => 'redemption_not_found']);
        $this->api('POST', "/{$code}/refund", ['order_number' => 'A1'])->assertNotFound();

        // The delayed redeem finally arrives: it must not charge the cancelled order.
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 3000])
            ->assertConflict()->assertJson(['error' => 'order_refunded']);

        $this->api('GET', "/{$code}")->assertJson(['balance' => 5000])->assertJsonCount(0, 'redemptions');
        $this->assertLedgerConsistent($code);
    }

    public function test_blocked_voucher_cannot_be_redeemed_but_can_be_refunded(): void
    {
        $code = $this->createVoucher(5000);
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 1000]);

        $this->api('POST', "/{$code}/block", ['reason' => 'Lost card'])->assertOk()->assertJson(['status' => 'blocked', 'blocked_reason' => 'Lost card']);

        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A2', 'amount' => 1000])
            ->assertUnprocessable()->assertJson(['error' => 'voucher_blocked']);

        $this->api('POST', "/{$code}/refund", ['order_number' => 'A1'])->assertOk()->assertJson(['balance' => 5000]);
        $this->api('GET', "/{$code}")->assertJson(['status' => 'blocked']);
    }

    public function test_voucher_is_valid_through_its_expiry_day(): void
    {
        Carbon::setTestNow('2030-06-15 12:00:00');
        $code = $this->createVoucher(5000, '2030-06-15');

        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 100])->assertCreated();

        // 23:30 UTC on the 15th is already the 16th in Bratislava.
        Carbon::setTestNow('2030-06-15 23:30:00');
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A2', 'amount' => 100])
            ->assertUnprocessable()->assertJson(['error' => 'voucher_expired']);
    }

    public function test_cannot_create_voucher_that_is_already_expired_in_bratislava(): void
    {
        // 22:30 UTC on the 15th is 00:30 on the 16th in Bratislava.
        Carbon::setTestNow('2030-06-15 22:30:00');

        $this->api('POST', '', ['amount' => 100, 'expires_on' => '2030-06-15'])
            ->assertUnprocessable()->assertJsonValidationErrors('expires_on');
        $this->api('POST', '', ['amount' => 100, 'expires_on' => '2030-06-16'])
            ->assertCreated()->assertJson(['status' => 'active']);
    }

    public function test_show_lists_redemptions(): void
    {
        $code = $this->createVoucher(5000);
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 1000]);
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A2', 'amount' => 500]);
        $this->api('POST', "/{$code}/refund", ['order_number' => 'A2']);

        $response = $this->api('GET', "/{$code}")
            ->assertOk()
            ->assertJsonPath('balance', 4000)
            ->assertJsonCount(2, 'redemptions')
            ->assertJsonPath('redemptions.0.order_number', 'A1')
            ->assertJsonPath('redemptions.0.refunded_at', null)
            ->assertJsonPath('redemptions.1.order_number', 'A2')
            ->assertJsonPath('redemptions.1.amount', 500);
        $this->assertNotNull($response->json('redemptions.0.redeemed_at'));
        $this->assertNotNull($response->json('redemptions.1.refunded_at'));
    }

    public function test_retry_of_the_draining_redeem_returns_the_original_even_after_block_or_expiry(): void
    {
        Carbon::setTestNow('2030-06-15 12:00:00');
        $code = $this->createVoucher(5000, '2030-06-15');
        $first = $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 5000])->assertCreated()->json();

        // Timeout on the payment that emptied the card: the retry must confirm it, not say "used up".
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 5000])->assertOk()->assertExactJson($first);

        $this->api('POST', "/{$code}/block", ['reason' => 'Lost card'])->assertOk();
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 5000])->assertOk()->assertExactJson($first);

        Carbon::setTestNow('2030-06-20 12:00:00');
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 5000])->assertOk()->assertExactJson($first);

        $this->assertLedgerConsistent($code);
    }

    public function test_refunding_a_capped_redeem_returns_what_was_taken_and_reopens_the_voucher(): void
    {
        $code = $this->createVoucher(5000);
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 3000]);
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A2', 'amount' => 4000])->assertJson(['deducted' => 2000]);
        $this->api('GET', "/{$code}")->assertJson(['status' => 'used_up']);

        $this->api('POST', "/{$code}/refund", ['order_number' => 'A2'])->assertOk()->assertJson(['refunded' => 2000, 'balance' => 2000]);
        $this->api('GET', "/{$code}")->assertJson(['status' => 'active', 'balance' => 2000]);
        $this->assertLedgerConsistent($code);
    }

    public function test_expired_voucher_still_accepts_refunds(): void
    {
        Carbon::setTestNow('2030-06-15 12:00:00');
        $code = $this->createVoucher(5000, '2030-06-15');
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'A1', 'amount' => 1000])->assertCreated();

        Carbon::setTestNow('2030-06-20 12:00:00');
        $this->api('POST', "/{$code}/refund", ['order_number' => 'A1'])->assertOk()->assertJson(['refunded' => 1000, 'balance' => 5000]);
        $this->api('GET', "/{$code}")->assertJson(['status' => 'expired']);
    }

    public function test_one_order_split_across_two_vouchers_is_tracked_per_voucher(): void
    {
        $a = $this->createVoucher(1000);
        $b = $this->createVoucher(1000);
        $this->api('POST', "/{$a}/redeem", ['order_number' => 'A1', 'amount' => 1000])->assertCreated();
        $this->api('POST', "/{$b}/redeem", ['order_number' => 'A1', 'amount' => 500])->assertCreated();

        $this->api('POST', "/{$a}/refund", ['order_number' => 'A1'])->assertOk()->assertJson(['balance' => 1000]);
        $this->api('GET', "/{$b}")->assertJson(['balance' => 500])->assertJsonPath('redemptions.0.refunded_at', null);
    }

    public function test_invalid_payloads_are_rejected_with_a_stable_error_code(): void
    {
        $code = $this->createVoucher(5000);

        foreach ([[], ['order_number' => str_repeat('A', 65), 'amount' => 100], ['order_number' => 'A1', 'amount' => 0],
            ['order_number' => 'A1', 'amount' => -1], ['order_number' => 'A1', 'amount' => 12.5]] as $payload) {
            $this->api('POST', "/{$code}/redeem", $payload)->assertUnprocessable()->assertJson(['error' => 'validation_failed']);
        }
        $this->api('POST', "/{$code}/refund", [])->assertUnprocessable()->assertJsonValidationErrors('order_number');
        $this->assertDatabaseCount('redemptions', 0);

        // Cap against a cents-vs-euros typo.
        $this->api('POST', '', ['amount' => 1_000_001])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->api('POST', '', ['amount' => 1_000_000])->assertCreated();

        $this->api('GET', '/x/unknown-route')->assertNotFound()->assertJson(['error' => 'not_found']);
    }

    public function test_repeated_block_keeps_the_first_reason_and_time(): void
    {
        $code = $this->createVoucher(5000);
        Carbon::setTestNow('2030-01-01 10:00:00');
        $first = $this->api('POST', "/{$code}/block", ['reason' => 'Lost card'])->assertOk()->json();

        Carbon::setTestNow('2030-01-02 10:00:00');
        $this->api('POST', "/{$code}/block", ['reason' => 'Other'])
            ->assertOk()->assertJson(['blocked_reason' => 'Lost card', 'blocked_at' => $first['blocked_at']]);
        $this->api('POST', "/{$code}/block", ['reason' => str_repeat('x', 256)])->assertUnprocessable();
    }

    public function test_each_shop_has_its_own_rate_limit_bucket(): void
    {
        [, $otherKey] = $this->makeShop('konkurencia');

        foreach (range(1, 3) as $_) {
            $this->api('GET', '/NOPE');
        }
        $this->api('GET', '/NOPE')->assertHeader('X-RateLimit-Remaining', '596');
        // Same IP, different shop: a busy neighbour does not eat into this checkout's limit.
        $this->api('GET', '/NOPE', [], $otherKey)->assertHeader('X-RateLimit-Remaining', '599');

        foreach (range(1, 596) as $_) {
            $this->api('GET', '/NOPE');
        }
        $this->api('GET', '/NOPE')->assertTooManyRequests()->assertJson(['error' => 'rate_limited'])->assertHeader('Retry-After');
        $this->api('GET', '/NOPE', [], $otherKey)->assertNotFound();
    }

    public function test_other_api_errors_keep_the_error_envelope(): void
    {
        $code = $this->createVoucher(5000);
        $this->api('PUT', "/{$code}")->assertStatus(405)->assertJson(['error' => 'method_not_allowed']);

        config(['app.debug' => false]);
        \Illuminate\Support\Facades\Route::get('api/vouchers-boom', fn () => throw new \RuntimeException('db down'));
        $this->getJson('/api/vouchers-boom')->assertStatus(500)->assertExactJson(['error' => 'server_error', 'message' => 'Server Error']);
    }

    public function test_code_is_case_and_dash_insensitive(): void
    {
        $code = $this->createVoucher(5000);
        $sloppy = strtolower(str_replace('-', '', $code));

        $this->api('GET', "/{$sloppy}")->assertOk()->assertJson(['code' => $code]);
    }

    public function test_shops_cannot_touch_each_others_vouchers(): void
    {
        $code = $this->createVoucher(5000);
        [, $otherKey] = $this->makeShop('konkurencia');

        $this->api('GET', "/{$code}", [], $otherKey)->assertNotFound()->assertJson(['error' => 'voucher_not_found']);
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'X', 'amount' => 100], $otherKey)->assertNotFound();
        $this->api('POST', "/{$code}/block", [], $otherKey)->assertNotFound();
        $this->api('POST', "/{$code}/refund", ['order_number' => 'X'], $otherKey)->assertNotFound();

        $this->api('GET', "/{$code}")->assertJson(['balance' => 5000, 'status' => 'active']);
        // The foreign refund must not leave a cancel marker that would block the owner's real order X.
        $this->assertDatabaseCount('redemptions', 0);
        $this->api('POST', "/{$code}/redeem", ['order_number' => 'X', 'amount' => 100])->assertCreated();
    }
}
