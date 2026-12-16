<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invite set-password tokens get their own table so they can outlive (48 hours)
     * the much shorter forgot-password tokens in password_resets.
     */
    public function up(): void
    {
        Schema::create('password_invites', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_invites');
    }
};
