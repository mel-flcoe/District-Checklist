<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dc_article_read', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')
                ->constrained('dc_article')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('dc_user')
                ->cascadeOnDelete();
            $table->dateTime('read_at');
            $table->timestamps();

            $table->unique(['article_id', 'user_id']);
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_article_read');
    }
};
