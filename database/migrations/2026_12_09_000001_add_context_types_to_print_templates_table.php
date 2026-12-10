<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A template used to belong to a single module, so a ticket shared by the point
 * of sale and the sales history had to be created as `general` and it then
 * showed up in products and customers as well.
 *
 * `context_types` now holds every module a template prints in. `context_type`
 * stays as the primary context (the first one) because the mobile API and the
 * cash register cut still read a single value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_templates', function (Blueprint $table) {
            $table->json('context_types')->nullable()->after('context_type');
        });

        // Existing templates keep printing where they printed before.
        DB::table('print_templates')
            ->select('id', 'context_type')
            ->orderBy('id')
            ->chunk(200, function ($templates) {
                foreach ($templates as $template) {
                    DB::table('print_templates')
                        ->where('id', $template->id)
                        ->update([
                            'context_types' => json_encode([$template->context_type ?: 'general']),
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('print_templates', function (Blueprint $table) {
            $table->dropColumn('context_types');
        });
    }
};
