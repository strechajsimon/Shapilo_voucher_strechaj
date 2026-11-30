<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Redemption extends Model
{
    protected $fillable = ['order_number', 'requested_amount', 'amount', 'balance_after', 'refunded_at'];

    protected $casts = [
        'requested_amount' => 'integer',
        'amount' => 'integer',
        'balance_after' => 'integer',
        'refunded_at' => 'datetime',
    ];

    public function toApi(): array
    {
        return [
            'order_number' => $this->order_number,
            'amount' => $this->amount,
            'redeemed_at' => $this->created_at->toIso8601String(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
        ];
    }
}
