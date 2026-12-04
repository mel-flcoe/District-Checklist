<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Key/value settings for branding (logo path/URL) and other app config.
     */
    public function up(): void
    {
        Schema::create('dc_setting', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        DB::table('dc_setting')->insert([
            'key' => 'logo_path',
            'value' => 'images/logo-placeholder.svg',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_setting');
    }
};
