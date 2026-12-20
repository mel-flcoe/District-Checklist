<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dc_article_read_event', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')
                ->constrained('dc_article')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('dc_user')
                ->cascadeOnDelete();
            $table->string('event', 20);
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->index(['user_id', 'occurred_at']);
            $table->index(['article_id', 'occurred_at']);
        });

        if (! Schema::hasTable('dc_article_read')) {
            return;
        }

        $now = now();

        DB::table('dc_article_read')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($now): void {
                $insert = [];

                foreach ($rows as $row) {
                    $insert[] = [
                        'article_id' => $row->article_id,
                        'user_id' => $row->user_id,
                        'event' => 'read',
                        'occurred_at' => $row->read_at,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($insert !== []) {
                    DB::table('dc_article_read_event')->insert($insert);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_article_read_event');
    }
};
