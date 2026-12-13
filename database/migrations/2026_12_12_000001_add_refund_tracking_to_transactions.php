<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refund tracking: what was handed back, when and by whom.
 *
 * The cancellation flow already knows the amount paid and the cashier running
 * it; storing them on the sale lets the detail screen show the refund without
 * guessing from payments or cash movements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->decimal('refund_amount', 10, 2)->nullable()->after('invoiced');
            $table->timestamp('refunded_at')->nullable()->after('refund_amount');
            $table->foreignId('refunded_by')->nullable()->after('refunded_at')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refunded_by');
            $table->dropColumn(['refund_amount', 'refunded_at']);
        });
    }
};
