<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dc_task_definition', function (Blueprint $table) {
            $table->string('weblink1_name', 200)->nullable()->after('description');
            $table->string('weblink1_url', 2000)->nullable()->after('weblink1_name');
            $table->string('weblink2_name', 200)->nullable()->after('weblink1_url');
            $table->string('weblink2_url', 2000)->nullable()->after('weblink2_name');
        });
    }

    public function down(): void
    {
        Schema::table('dc_task_definition', function (Blueprint $table) {
            $table->dropColumn([
                'weblink1_name',
                'weblink1_url',
                'weblink2_name',
                'weblink2_url',
            ]);
        });
    }
};
