<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dc_task_definition_school', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_definition_id')->constrained('dc_task_definition')->restrictOnDelete();
            $table->foreignId('school_id')->constrained('dc_school')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['task_definition_id', 'school_id'], 'uq_dc_task_definition_school');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_task_definition_school');
    }
};
