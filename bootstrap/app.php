<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Every API error carries a stable `error` code, like VoucherException does, so checkout can branch on it.
        $exceptions->render(fn (ValidationException $e, Request $request) => $request->is('api/*')
            ? response()->json(['error' => 'validation_failed', 'message' => $e->getMessage(), 'errors' => $e->errors()], $e->status)
            : null);
        $exceptions->render(fn (HttpExceptionInterface $e, Request $request) => $request->is('api/*')
            ? response()->json([
                'error' => [404 => 'not_found', 405 => 'method_not_allowed', 429 => 'rate_limited'][$e->getStatusCode()] ?? 'http_error',
                'message' => $e->getMessage() ?: Response::$statusTexts[$e->getStatusCode()] ?? 'Error',
            ], $e->getStatusCode(), $e->getHeaders())
            : null);
        // Anything else (DB down, lock timeout): still a stable code. With APP_DEBUG the full trace is more useful.
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('api/*') && ! config('app.debug')
            ? response()->json(['error' => 'server_error', 'message' => 'Server Error'], 500)
            : null);
    })->create();
