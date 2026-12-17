<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dc_digest_send_log', function (Blueprint $table) {
            $table->dropUnique('uq_dc_digest_send_log_user_date_school');
        });

        Schema::table('dc_digest_send_log', function (Blueprint $table) {
            $table->dropColumn('school_id');
        });

        Schema::table('dc_digest_send_log', function (Blueprint $table) {
            $table->unique(['user_id', 'digest_date'], 'uq_dc_digest_send_log_user_date');
        });
    }

    public function down(): void
    {
        Schema::table('dc_digest_send_log', function (Blueprint $table) {
            $table->dropUnique('uq_dc_digest_send_log_user_date');
        });

        Schema::table('dc_digest_send_log', function (Blueprint $table) {
            $table->unsignedBigInteger('school_id')->default(0)->after('digest_date');
        });

        Schema::table('dc_digest_send_log', function (Blueprint $table) {
            $table->unique(
                ['user_id', 'digest_date', 'school_id'],
                'uq_dc_digest_send_log_user_date_school',
            );
        });
    }
};