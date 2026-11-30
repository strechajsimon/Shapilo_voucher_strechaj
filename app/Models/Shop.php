<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Shop extends Model
{
    protected $fillable = ['name', 'slug', 'api_key_hash'];

    protected $hidden = ['api_key_hash'];

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }

    /** Keys are ~256-bit random tokens, so a plain SHA-256 is enough (no need for a slow password hash). */
    public static function hashKey(string $key): string
    {
        return hash('sha256', $key);
    }

    public static function findByApiKey(?string $key): ?self
    {
        return $key ? static::where('api_key_hash', static::hashKey($key))->first() : null;
    }

    /** Sets a fresh key and returns it in plain text. This is the only moment it exists unhashed. */
    public function rotateApiKey(): string
    {
        $key = 'shp_'.Str::random(43);
        $this->api_key_hash = static::hashKey($key);
        $this->save();

        return $key;
    }
}
