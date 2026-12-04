<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dc_task_instance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_definition_id')->constrained('dc_task_definition')->restrictOnDelete();
            $table->foreignId('school_id')->constrained('dc_school')->restrictOnDelete();
            $table->date('due_date');
            $table->string('period_key', 20);
            $table->enum('origin', ['district', 'school']);
            $table->enum('completion_mode', ['school', 'individual']);
            $table->foreignId('target_role_id')->constrained('dc_role')->restrictOnDelete();
            $table->string('title_snapshot', 200);
            $table->enum('instance_status', ['open', 'completed', 'cancelled'])->default('open');
            $table->dateTime('completed_on')->nullable();
            $table->timestamps();

            $table->unique(['task_definition_id', 'school_id', 'period_key'], 'uq_dc_task_instance_period');
            $table->index(['school_id', 'due_date', 'instance_status'], 'ix_dc_task_instance_school_due');
            $table->index('target_role_id');
            $table->index(['due_date', 'instance_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_task_instance');
    }
};
