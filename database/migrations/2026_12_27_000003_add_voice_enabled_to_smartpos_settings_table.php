<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hands-free voice product entry of the Point of Sale.
 *
 * Additive on purpose: one boolean on the shared preferences table of the POS
 * (`smartpos_settings`). A missing row and a false flag mean the same thing
 * ("voice off"), so every tenant keeps the feature disabled until the business
 * turns it on from the terminal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smartpos_settings', function (Blueprint $table) {
            $table->boolean('voice_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('smartpos_settings', function (Blueprint $table) {
            $table->dropColumn('voice_enabled');
        });
    }
};
