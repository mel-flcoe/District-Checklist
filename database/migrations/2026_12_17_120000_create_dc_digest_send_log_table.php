<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('dc_notification_log');

        Schema::create('dc_digest_send_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('dc_user')->restrictOnDelete();
            $table->date('digest_date');
            /** 0 = organization bucket (tasks with no school). */
            $table->unsignedBigInteger('school_id')->default(0);
            $table->dateTime('sent_on');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['user_id', 'digest_date', 'school_id'],
                'uq_dc_digest_send_log_user_date_school',
            );
            $table->index('digest_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_digest_send_log');

        Schema::create('dc_notification_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('dc_user')->restrictOnDelete();
            $table->date('digest_date');
            $table->foreignId('task_instance_id')->constrained('dc_task_instance')->restrictOnDelete();
            $table->enum('reminder_bucket', ['d7', 'd3', 'd1', 'overdue']);
            $table->dateTime('sent_on');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['user_id', 'task_instance_id', 'reminder_bucket', 'digest_date'],
                'uq_dc_notification_log',
            );
            $table->index('digest_date');
        });
    }
};