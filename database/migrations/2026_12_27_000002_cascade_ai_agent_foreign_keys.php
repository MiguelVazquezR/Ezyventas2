<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Make the ai-agent foreign keys cascade on delete.
 *
 * The ai-agent package creates `ai_conversations.user_id`,
 * `ai_tool_executions.user_id` and `ai_tool_executions.subscription_id` without an
 * ON DELETE rule. Deleting a subscription deletes its branches, that delete cascades
 * to the branch users and MySQL then refuses to remove a user that still owns AI
 * history, aborting the whole subscription removal. These keys are aligned with the
 * rest of the schema so an account (or a single user) can be deleted.
 */
return new class extends Migration
{
    /**
     * Foreign keys that must follow their parent row.
     *
     * @var array<int, array{table: string, column: string, foreign: string, parent: string}>
     */
    private const CASCADING_KEYS = [
        [
            'table' => 'ai_conversations',
            'column' => 'user_id',
            'foreign' => 'ai_conversations_user_id_foreign',
            'parent' => 'users',
        ],
        [
            'table' => 'ai_tool_executions',
            'column' => 'user_id',
            'foreign' => 'ai_tool_executions_user_id_foreign',
            'parent' => 'users',
        ],
        [
            'table' => 'ai_tool_executions',
            'column' => 'subscription_id',
            'foreign' => 'ai_tool_executions_subscription_id_foreign',
            'parent' => 'subscriptions',
        ],
    ];

    public function up(): void
    {
        if (! $this->supportsForeignKeyRules()) {
            return;
        }

        foreach (self::CASCADING_KEYS as $key) {
            $this->replaceForeignKey($key, cascade: true);
        }
    }

    public function down(): void
    {
        if (! $this->supportsForeignKeyRules()) {
            return;
        }

        foreach (self::CASCADING_KEYS as $key) {
            $this->replaceForeignKey($key, cascade: false);
        }
    }

    /**
     * The rule of an existing key is read from `information_schema` and rewritten
     * with an ALTER TABLE, both MySQL only. The SQLite schema of the test suite is
     * built from scratch and never deletes a subscription, so it is left alone.
     */
    private function supportsForeignKeyRules(): bool
    {
        return DB::getDriverName() === 'mysql';
    }

    /**
     * @param  array{table: string, column: string, foreign: string, parent: string}  $key
     */
    private function replaceForeignKey(array $key, bool $cascade): void
    {
        if (! Schema::hasTable($key['table']) || ! Schema::hasColumn($key['table'], $key['column'])) {
            return;
        }

        $currentRule = $this->deleteRule($key['table'], $key['foreign']);
        $wantsCascade = $cascade ? 'CASCADE' : 'NO ACTION';

        if ($currentRule === $wantsCascade) {
            return;
        }

        if ($currentRule !== null) {
            Schema::table($key['table'], function (Blueprint $table) use ($key) {
                $table->dropForeign($key['foreign']);
            });
        }

        Schema::table($key['table'], function (Blueprint $table) use ($key, $cascade) {
            $foreign = $table->foreign($key['column'])->references('id')->on($key['parent']);

            if ($cascade) {
                $foreign->cascadeOnDelete();
            }
        });
    }

    /**
     * Read the ON DELETE rule of a foreign key straight from the database, so the
     * migration stays a no-op when the key already behaves as expected.
     */
    private function deleteRule(string $table, string $foreignKey): ?string
    {
        $row = DB::selectOne(
            'SELECT r.DELETE_RULE AS delete_rule
               FROM information_schema.REFERENTIAL_CONSTRAINTS r
              WHERE r.CONSTRAINT_SCHEMA = DATABASE()
                AND r.TABLE_NAME = ?
                AND r.CONSTRAINT_NAME = ?',
            [$table, $foreignKey],
        );

        return $row?->delete_rule;
    }
};
