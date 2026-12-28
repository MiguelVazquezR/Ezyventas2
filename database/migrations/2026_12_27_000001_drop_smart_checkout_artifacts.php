<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Removes the leftovers of the image-recognition checkout on installations that
 * still have them.
 *
 * Fresh installations never create these objects (the migrations that built them
 * were deleted with the feature), so every step checks first: dropping what is
 * not there would abort the deploy. Only the bulk scale columns of
 * `smartpos_settings` survive.
 */
return new class extends Migration
{
    /** Columns that only existed for the image-recognition checkout. */
    private const SMART_CHECKOUT_COLUMNS = [
        'smart_checkout_enabled',
        'smart_checkout_settings',
        'retention_days',
        'save_crops',
    ];

    public function up(): void
    {
        Schema::dropIfExists('smartpos_product_samples');
        Schema::dropIfExists('smartpos_detection_events');

        if (! Schema::hasTable('smartpos_settings')) {
            return;
        }

        $columns = array_values(array_filter(
            self::SMART_CHECKOUT_COLUMNS,
            static fn (string $column): bool => Schema::hasColumn('smartpos_settings', $column),
        ));

        if ($columns === []) {
            return;
        }

        Schema::table('smartpos_settings', function (Blueprint $table) use ($columns) {
            $table->dropColumn($columns);
        });
    }

    /**
     * Irreversible on purpose: the tables and columns held image-recognition
     * samples, events and settings that nothing produces anymore, so restoring
     * empty structures would only mislead.
     */
    public function down(): void
    {
        //
    }
};
