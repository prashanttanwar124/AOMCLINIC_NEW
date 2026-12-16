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
        Schema::table('patients', function (Blueprint $table): void {
            $table->boolean('no_show_flagged')->default(false)->after('parent_id')->index();
            $table->boolean('booking_blocked')->default(false)->after('no_show_flagged')->index();
            $table->string('booking_blocked_reason', 255)->nullable()->after('booking_blocked');
            $table->timestamp('no_show_flagged_at')->nullable()->after('booking_blocked_reason');
            $table->timestamp('booking_blocked_at')->nullable()->after('no_show_flagged_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->dropColumn([
                'no_show_flagged',
                'booking_blocked',
                'booking_blocked_reason',
                'no_show_flagged_at',
                'booking_blocked_at',
            ]);
        });
    }
};
