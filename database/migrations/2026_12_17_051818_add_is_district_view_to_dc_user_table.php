<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the app-managed District View flag to existing dc_user rows.
     * Safe on a populated checklist database: nullable-equivalent default, no table rebuild.
     */
    public function up(): void
    {
        if (! Schema::hasTable('dc_user') || Schema::hasColumn('dc_user', 'is_district_view')) {
            return;
        }

        Schema::table('dc_user', function (Blueprint $table) {
            $table->boolean('is_district_view')->default(false)->after('is_district_admin');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dc_user') || ! Schema::hasColumn('dc_user', 'is_district_view')) {
            return;
        }

        Schema::table('dc_user', function (Blueprint $table) {
            $table->dropColumn('is_district_view');
        });
    }
};
