<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The voice product entry of the Point of Sale is always available, so the
 * business preference that used to switch it on disappears with its column.
 *
 * Guarded on purpose: installations that never ran the previous migration have
 * nothing to drop and the migration must still be a no-op there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('smartpos_settings', 'voice_enabled')) {
            return;
        }

        Schema::table('smartpos_settings', function (Blueprint $table) {
            $table->dropColumn('voice_enabled');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('smartpos_settings', 'voice_enabled')) {
            return;
        }

        Schema::table('smartpos_settings', function (Blueprint $table) {
            $table->boolean('voice_enabled')->default(false);
        });
    }
};
