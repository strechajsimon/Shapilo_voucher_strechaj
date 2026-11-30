<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/** Business rule violation with a stable machine-readable `error` code for the checkout. */
class VoucherException extends Exception
{
    public function __construct(public readonly string $error, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => $this->error, 'message' => $this->getMessage()], $this->status);
    }
}
