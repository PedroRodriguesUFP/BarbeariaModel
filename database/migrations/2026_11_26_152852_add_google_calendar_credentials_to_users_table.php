<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_calendar_google_id')->nullable()->unique();
            $table->string('google_calendar_email')->nullable();
            $table->text('google_calendar_refresh_token')->nullable();
            $table->text('google_calendar_access_token')->nullable();
            $table->timestamp('google_calendar_token_expires_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_calendar_google_id']);
            $table->dropColumn([
                'google_calendar_google_id',
                'google_calendar_email',
                'google_calendar_refresh_token',
                'google_calendar_access_token',
                'google_calendar_token_expires_at',
            ]);
        });
    }
};
