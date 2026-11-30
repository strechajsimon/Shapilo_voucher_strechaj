<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Resolves the tenant from `Authorization: Bearer <key>`. Every API query is then scoped to this shop. */
class AuthenticateShop
{
    public function handle(Request $request, Closure $next): Response
    {
        $shop = Shop::findByApiKey($request->bearerToken());

        if (! $shop) {
            return response()->json(['error' => 'unauthenticated', 'message' => 'Missing or invalid API key.'], 401);
        }

        $request->attributes->set('shop', $shop);

        return $next($request);
    }
}
