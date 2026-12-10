<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trial mode ("modo prueba") support.
 *
 * `subscriptions` keeps the state of the trial so it can never be enabled twice,
 * and every table that can hold seeded or trial-generated rows carries an
 * `is_demo` flag. The flag is what makes the teardown selective: only rows
 * created while the trial was active are purged, user-created rows stay.
 */
return new class extends Migration
{
    /**
     * Tables whose rows are flagged instead of deleted by tenant.
     */
    private const DEMO_TABLES = [
        'products',
        'customers',
        'services',
        'transactions',
        'cash_register_sessions',
        'print_templates',
    ];

    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->boolean('demo_mode_enabled')->default(false)->after('data_purged_at');
            $table->timestamp('demo_mode_started_at')->nullable()->after('demo_mode_enabled');
            $table->timestamp('demo_mode_disabled_at')->nullable()->after('demo_mode_started_at');
        });

        foreach (self::DEMO_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->boolean('is_demo')->default(false)->index();
            });
        }
    }

    public function down(): void
    {
        foreach (self::DEMO_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropIndex(['is_demo']);
                $table->dropColumn('is_demo');
            });
        }

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn([
                'demo_mode_enabled',
                'demo_mode_started_at',
                'demo_mode_disabled_at',
            ]);
        });
    }
};
