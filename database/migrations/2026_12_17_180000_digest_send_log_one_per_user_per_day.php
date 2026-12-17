<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dc_digest_send_log')) {
            return;
        }

        $this->dropUserForeignKeyIfExists();

        if ($this->hasIndex('uq_dc_digest_send_log_user_date_school')) {
            Schema::table('dc_digest_send_log', function (Blueprint $table): void {
                $table->dropUnique('uq_dc_digest_send_log_user_date_school');
            });
        }

        if (Schema::hasColumn('dc_digest_send_log', 'school_id')) {
            Schema::table('dc_digest_send_log', function (Blueprint $table): void {
                $table->dropColumn('school_id');
            });
        }

        if (! $this->hasIndex('uq_dc_digest_send_log_user_date')) {
            Schema::table('dc_digest_send_log', function (Blueprint $table): void {
                $table->unique(['user_id', 'digest_date'], 'uq_dc_digest_send_log_user_date');
            });
        }

        $this->ensureUserForeignKey();
    }

    public function down(): void
    {
        if (! Schema::hasTable('dc_digest_send_log')) {
            return;
        }

        $this->dropUserForeignKeyIfExists();

        if ($this->hasIndex('uq_dc_digest_send_log_user_date')) {
            Schema::table('dc_digest_send_log', function (Blueprint $table): void {
                $table->dropUnique('uq_dc_digest_send_log_user_date');
            });
        }

        if (! Schema::hasColumn('dc_digest_send_log', 'school_id')) {
            Schema::table('dc_digest_send_log', function (Blueprint $table): void {
                $table->unsignedBigInteger('school_id')->default(0)->after('digest_date');
            });
        }

        if (! $this->hasIndex('uq_dc_digest_send_log_user_date_school')) {
            Schema::table('dc_digest_send_log', function (Blueprint $table): void {
                $table->unique(
                    ['user_id', 'digest_date', 'school_id'],
                    'uq_dc_digest_send_log_user_date_school',
                );
            });
        }

        $this->ensureUserForeignKey();
    }

    private function hasIndex(string $indexName): bool
    {
        foreach (Schema::getIndexes('dc_digest_send_log') as $index) {
            if (($index['name'] ?? '') === $indexName) {
                return true;
            }
        }

        return false;
    }

    private function dropUserForeignKeyIfExists(): void
    {
        foreach (Schema::getForeignKeys('dc_digest_send_log') as $foreignKey) {
            $columns = $foreignKey['columns'] ?? [];
            if (! in_array('user_id', $columns, true)) {
                continue;
            }

            $name = $foreignKey['name'] ?? null;
            if (! $name) {
                continue;
            }

            Schema::table('dc_digest_send_log', function (Blueprint $table) use ($name): void {
                $table->dropForeign($name);
            });

            return;
        }
    }

    private function ensureUserForeignKey(): void
    {
        foreach (Schema::getForeignKeys('dc_digest_send_log') as $foreignKey) {
            if (in_array('user_id', $foreignKey['columns'] ?? [], true)) {
                return;
            }
        }

        Schema::table('dc_digest_send_log', function (Blueprint $table): void {
            $table->foreign('user_id')
                ->references('id')
                ->on('dc_user')
                ->restrictOnDelete();
        });
    }
};