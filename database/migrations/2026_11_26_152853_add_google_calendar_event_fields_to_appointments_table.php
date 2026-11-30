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
        Schema::table('appointments', function (Blueprint $table) {
            $table->string('google_calendar_event_id')->nullable();
            $table->foreignId('google_calendar_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('google_calendar_synced_at')->nullable();
            $table->text('google_calendar_sync_error')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropForeign(['google_calendar_user_id']);
            $table->dropColumn([
                'google_calendar_event_id',
                'google_calendar_user_id',
                'google_calendar_synced_at',
                'google_calendar_sync_error',
            ]);
        });
    }
};
