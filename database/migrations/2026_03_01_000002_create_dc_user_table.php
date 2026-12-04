<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * App system of record for users.
     * No Entra object ID — SSO binds by normalized email only.
     */
    public function up(): void
    {
        Schema::create('dc_user', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 50);
            $table->string('last_name', 50);
            $table->string('email', 255)->unique();
            $table->string('display_name', 120);
            $table->boolean('is_disabled')->default(false);
            $table->boolean('is_district_admin')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dc_user');
    }
};
