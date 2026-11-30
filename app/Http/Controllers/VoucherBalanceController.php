<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Public page of a shop where a customer checks the balance of a gift voucher. */
class VoucherBalanceController extends Controller
{
    public function show(Shop $shop): View
    {
        return view('voucher-balance', ['shop' => $shop]);
    }

    /** POST, not GET: the code is a bearer token for money and must not end up in URLs, logs or history. */
    public function check(Request $request, Shop $shop): View
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:64']]);

        $voucher = $shop->vouchers()->where('code', Voucher::normalizeCode($data['code']))->first();

        return view('voucher-balance', [
            'shop' => $shop,
            'voucher' => $voucher,
            'notFound' => $voucher === null,
            // Refill only on a miss so a typo can be fixed; a found code stays masked.
            'typedCode' => $voucher === null ? $data['code'] : null,
        ]);
    }
}
