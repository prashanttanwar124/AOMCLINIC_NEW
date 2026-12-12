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
            $table->boolean('follow_up_reminder_blocked')->default(false)->after('follow_up_message_sent');
        });

        Schema::table('medicine_bookings', function (Blueprint $table) {
            $table->boolean('follow_up_reminder_blocked')->default(false)->after('follow_up_message_sent');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('follow_up_reminder_blocked');
        });

        Schema::table('medicine_bookings', function (Blueprint $table) {
            $table->dropColumn('follow_up_reminder_blocked');
        });
    }
};
