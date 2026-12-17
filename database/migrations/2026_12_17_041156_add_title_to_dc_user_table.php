<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add a nullable directory title to existing dc_user rows.
     * Safe on a populated checklist database: no table rebuild, no backfill lock.
     */
    public function up(): void
    {
        if (! Schema::hasTable('dc_user') || Schema::hasColumn('dc_user', 'title')) {
            return;
        }

        Schema::table('dc_user', function (Blueprint $table) {
            $table->string('title', 128)->nullable()->after('display_name');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dc_user') || ! Schema::hasColumn('dc_user', 'title')) {
            return;
        }

        Schema::table('dc_user', function (Blueprint $table) {
            $table->dropColumn('title');
        });
    }
};
