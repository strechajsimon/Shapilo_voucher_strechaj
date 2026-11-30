<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            // Only a SHA-256 of the key is stored; the plain key is shown once by `shop:create`.
            $table->char('api_key_hash', 64)->unique();
            $table->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            // Restrict, not cascade: redemptions are the money audit trail and must never vanish with a stray delete.
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->string('code', 32);
            // All money is integer euro cents. No floats anywhere.
            $table->unsignedBigInteger('initial_amount');
            $table->unsignedBigInteger('balance');
            $table->date('expires_on')->nullable();
            $table->timestamp('blocked_at')->nullable();
            $table->string('blocked_reason')->nullable();
            $table->timestamps();

            // Codes are unique per shop, every lookup is scoped by shop_id.
            $table->unique(['shop_id', 'code']);
        });

        Schema::create('redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained()->restrictOnDelete();
            $table->string('order_number', 64);
            $table->unsignedBigInteger('requested_amount');
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('balance_after');
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            // One redemption per order per voucher = natural idempotency key for checkout retries.
            $table->unique(['voucher_id', 'order_number']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE vouchers ADD CONSTRAINT vouchers_balance_range CHECK (balance >= 0 AND balance <= initial_amount AND initial_amount > 0)');
            DB::statement('ALTER TABLE redemptions ADD CONSTRAINT redemptions_amount_range CHECK (amount >= 0 AND amount <= requested_amount)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('redemptions');
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('shops');
    }
};
