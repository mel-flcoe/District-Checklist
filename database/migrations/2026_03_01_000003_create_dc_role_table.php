<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dc_role', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->enum('scope', ['district', 'school']);
            $table->boolean('can_complete_own')->default(true);
            $table->boolean('can_view_school_status')->default(false);
            $table->boolean('can_create_school_tasks')->default(false);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_role');
    }
};
