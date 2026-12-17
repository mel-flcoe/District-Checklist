<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional school manager. Existing schools stay usable with a null manager.
     * Safe on a populated checklist database: nullable column, no backfill.
     */
    public function up(): void
    {
        if (! Schema::hasTable('dc_school') || Schema::hasColumn('dc_school', 'manager_user_id')) {
            return;
        }

        Schema::table('dc_school', function (Blueprint $table) {
            $table->foreignId('manager_user_id')
                ->nullable()
                ->after('is_active')
                ->constrained('dc_user')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dc_school') || ! Schema::hasColumn('dc_school', 'manager_user_id')) {
            return;
        }

        Schema::table('dc_school', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_user_id');
        });
    }
};
