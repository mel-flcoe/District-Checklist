<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dc_task_completion', function (Blueprint $table) {
            $table->foreignId('completed_by_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('dc_task_completion', function (Blueprint $table) {
            $table->foreignId('completed_by_id')->nullable(false)->change();
        });
    }
};
