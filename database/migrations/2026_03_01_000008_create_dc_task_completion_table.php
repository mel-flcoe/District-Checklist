<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dc_task_completion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_instance_id')->constrained('dc_task_instance')->restrictOnDelete();
            $table->enum('completion_mode', ['school', 'individual']);
            $table->foreignId('assignee_id')->nullable()->constrained('dc_user')->restrictOnDelete();
            $table->foreignId('completed_by_id')->constrained('dc_user')->restrictOnDelete();
            $table->dateTime('completed_on');
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('completed_by_id');
            $table->index('assignee_id');
        });

        // School mode uses assignee_id NULL → assignee_key 0; individual uses real assignee id.
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE dc_task_completion ADD COLUMN assignee_key INTEGER NOT NULL GENERATED ALWAYS AS (COALESCE(assignee_id, 0)) STORED');
        } else {
            DB::statement('ALTER TABLE dc_task_completion ADD COLUMN assignee_key BIGINT UNSIGNED AS (COALESCE(assignee_id, 0)) STORED');
        }

        Schema::table('dc_task_completion', function (Blueprint $table) {
            $table->unique(['task_instance_id', 'assignee_key'], 'uq_dc_task_completion');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_task_completion');
    }
};
