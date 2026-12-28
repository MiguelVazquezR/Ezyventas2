<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gift cards sold from the POS.
 *
 * Additive on purpose: no existing table is modified. A gift card belongs to the
 * business (subscription), so it can be redeemed in any of its branches, and
 * remembers the branch and the sale that issued it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();

            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            // The sale that issued the card and the cashier who sold it.
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // `TR-001`: internal folio printed on the sale ticket.
            $table->string('folio')->unique();
            // Human readable code the card shows and the POS validates.
            $table->string('code', 32)->unique();

            $table->decimal('initial_amount', 10, 2);
            $table->decimal('balance', 10, 2)->default(0);
            $table->string('currency', 3)->default('MXN');

            // activa | agotada | vencida | cancelada
            $table->string('status', 20)->default('activa');

            $table->string('recipient_name')->nullable();
            $table->string('recipient_phone', 30)->nullable();
            $table->string('sender_name')->nullable();
            $table->text('message')->nullable();

            $table->timestamp('expires_at')->nullable();
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();

            $table->index(['subscription_id', 'status']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_cards');
    }
};
