<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dc_task_definition', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->enum('origin', ['district', 'school']);
            $table->foreignId('created_at_school_id')->nullable()->constrained('dc_school')->restrictOnDelete();
            $table->foreignId('target_role_id')->constrained('dc_role')->restrictOnDelete();
            $table->enum('completion_mode', ['school', 'individual']);
            $table->enum('school_target_mode', ['all_schools', 'selected_schools']);
            $table->date('anchor_due_date');
            $table->enum('recurrence', ['none', 'monthly', 'yearly']);
            $table->date('recurrence_end_date')->nullable();
            $table->unsignedSmallInteger('horizon_months')->default(3);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'recurrence']);
            $table->index('target_role_id');
            $table->index('created_at_school_id');
            $table->index('anchor_due_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_task_definition');
    }
};
