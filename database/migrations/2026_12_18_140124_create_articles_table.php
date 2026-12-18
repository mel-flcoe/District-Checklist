<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dc_article', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->mediumText('body_html');
            $table->string('thumbnail_path', 500)->nullable();
            $table->string('audience', 20)->default('all');
            $table->foreignId('audience_role_id')
                ->nullable()
                ->constrained('dc_role')
                ->nullOnDelete();
            $table->boolean('is_published')->default(false);
            $table->dateTime('published_at')->nullable();
            $table->foreignId('created_by_id')
                ->constrained('dc_user')
                ->restrictOnDelete();
            $table->foreignId('updated_by_id')
                ->nullable()
                ->constrained('dc_user')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['is_published', 'published_at']);
            $table->index('audience');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_article');
    }
};
