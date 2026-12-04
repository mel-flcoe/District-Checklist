<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dc_user_role_assignment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('dc_user')->restrictOnDelete();
            $table->foreignId('role_id')->constrained('dc_role')->restrictOnDelete();
            $table->foreignId('school_id')->nullable()->constrained('dc_school')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('school_id');
            $table->index('role_id');
            $table->index('is_active');
        });

        // UNIQUE(user_id, role_id, scope_key) where scope_key = COALESCE(school_id, 0)
        // so district-scoped rows (school_id NULL) stay unique under MySQL NULL rules.
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE dc_user_role_assignment ADD COLUMN scope_key INTEGER NOT NULL GENERATED ALWAYS AS (COALESCE(school_id, 0)) STORED');
        } else {
            DB::statement('ALTER TABLE dc_user_role_assignment ADD COLUMN scope_key BIGINT UNSIGNED AS (COALESCE(school_id, 0)) STORED');
        }

        Schema::table('dc_user_role_assignment', function (Blueprint $table) {
            $table->unique(['user_id', 'role_id', 'scope_key'], 'uq_dc_user_role_assignment');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_user_role_assignment');
    }
};
