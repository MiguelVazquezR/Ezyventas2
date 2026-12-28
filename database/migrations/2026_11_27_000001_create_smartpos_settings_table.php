<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bulk scale preferences of a business (subscription).
 *
 * Additive on purpose: no existing table is modified. One row per subscription
 * and the absence of a row means "scale off", which is the default of every
 * tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('smartpos_settings', function (Blueprint $table) {
            $table->id();

            // The tenant of the preference (business level, not branch level).
            $table->foreignId('subscription_id')->unique()->constrained()->cascadeOnDelete();

            $table->boolean('scale_enabled')->default(false);

            // Scale profiles (baud rate, framing, reading pattern), the active
            // profile and the stability thresholds (readings / tolerance in g).
            $table->json('scale_settings')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smartpos_settings');
    }
};
