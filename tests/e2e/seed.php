<?php

// Fixture for the Playwright tests, run by playwright.config.js on a throwaway database/e2e.sqlite.

use App\Models\Shop;

$shop = new Shop(['name' => 'E2E Kvety', 'slug' => 'e2e']);
$shop->rotateApiKey(); // key is discarded: the form needs no key
(new Shop(['name' => 'E2E Iný obchod', 'slug' => 'e2e-other']))->rotateApiKey();

$vouchers = [
    ['ACTVACTVACTV2345', 5000, 3000, '2099-12-31', null],
    ['BLCKBLCKBLCK2345', 5000, 5000, '2099-12-31', 'Stratená kartička'],
    ['EXPREXPREXPR2345', 5000, 2000, now('Europe/Bratislava')->subDay()->toDateString(), null],
    ['USEDUSEDUSED2345', 5000, 0, null, null],
];

foreach ($vouchers as [$code, $initial, $balance, $expires, $blockedReason]) {
    $voucher = $shop->vouchers()->make(['code' => $code, 'initial_amount' => $initial, 'balance' => $balance, 'expires_on' => $expires]);
    if ($blockedReason) {
        $voucher->forceFill(['blocked_at' => now(), 'blocked_reason' => $blockedReason]);
    }
    $voucher->save();
}

echo 'e2e seed ok';
