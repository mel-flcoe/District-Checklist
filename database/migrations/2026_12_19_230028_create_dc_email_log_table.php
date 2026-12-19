<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dc_email_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('dc_user')
                ->restrictOnDelete();
            $table->string('recipient_email', 255);
            $table->date('digest_date');
            $table->dateTime('occurred_at');
            $table->string('outcome', 20);
            $table->text('reason')->nullable();
            $table->string('subject', 255)->nullable();
            $table->unsignedInteger('task_line_count')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['digest_date', 'outcome']);
            $table->index(['user_id', 'digest_date']);
            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_email_log');
    }
};
