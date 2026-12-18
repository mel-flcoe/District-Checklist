<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Former District Admin ops flag becomes District Manager.
     * New District Admin is an elevated flag (default false).
     */
    public function up(): void
    {
        Schema::table('dc_user', function (Blueprint $table) {
            $table->boolean('is_district_manager')->default(false)->after('is_disabled');
        });

        DB::table('dc_user')->update([
            'is_district_manager' => DB::raw('is_district_admin'),
        ]);

        Schema::table('dc_user', function (Blueprint $table) {
            $table->dropColumn('is_district_admin');
        });

        Schema::table('dc_user', function (Blueprint $table) {
            $table->boolean('is_district_admin')->default(false)->after('is_district_manager');
        });
    }

    public function down(): void
    {
        Schema::table('dc_user', function (Blueprint $table) {
            $table->dropColumn('is_district_admin');
        });

        Schema::table('dc_user', function (Blueprint $table) {
            $table->boolean('is_district_admin')->default(false)->after('is_disabled');
        });

        DB::table('dc_user')->update([
            'is_district_admin' => DB::raw('is_district_manager'),
        ]);

        Schema::table('dc_user', function (Blueprint $table) {
            $table->dropColumn('is_district_manager');
        });
    }
};
