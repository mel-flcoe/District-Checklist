<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dc_article_role', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')
                ->constrained('dc_article')
                ->cascadeOnDelete();
            $table->foreignId('role_id')
                ->constrained('dc_role')
                ->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['article_id', 'role_id'], 'uq_dc_article_role');
            $table->index('role_id');
        });

        $rows = DB::table('dc_article')
            ->where('audience', 'role')
            ->whereNotNull('audience_role_id')
            ->get(['id', 'audience_role_id']);

        foreach ($rows as $row) {
            DB::table('dc_article_role')->insert([
                'article_id' => $row->id,
                'role_id' => $row->audience_role_id,
                'created_at' => now(),
            ]);
        }

        Schema::table('dc_article', function (Blueprint $table) {
            $table->dropConstrainedForeignId('audience_role_id');
        });
    }

    public function down(): void
    {
        Schema::table('dc_article', function (Blueprint $table) {
            $table->foreignId('audience_role_id')
                ->nullable()
                ->constrained('dc_role')
                ->nullOnDelete();
        });

        $firstRoles = DB::table('dc_article_role')
            ->select('article_id', DB::raw('MIN(role_id) as role_id'))
            ->groupBy('article_id')
            ->get();

        foreach ($firstRoles as $row) {
            DB::table('dc_article')
                ->where('id', $row->article_id)
                ->update(['audience_role_id' => $row->role_id]);
        }

        Schema::dropIfExists('dc_article_role');
    }
};
