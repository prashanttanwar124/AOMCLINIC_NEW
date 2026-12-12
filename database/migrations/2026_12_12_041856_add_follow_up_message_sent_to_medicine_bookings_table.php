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
        Schema::table('medicine_bookings', function (Blueprint $table) {
            $table->boolean('follow_up_message_sent')->default(false)->after('follow_up_date');
            $table->index(['follow_up_date', 'follow_up_message_sent'], 'mb_followup_sent_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('medicine_bookings', function (Blueprint $table) {
            $table->dropIndex('mb_followup_sent_idx');
            $table->dropColumn('follow_up_message_sent');
        });
    }
};
