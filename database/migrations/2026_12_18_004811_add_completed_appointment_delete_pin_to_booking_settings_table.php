<?php

use App\Models\BookingSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('booking_settings', function (Blueprint $table) {
            $table->string('completed_appointment_delete_pin', 4)
                ->nullable()
                ->after('notice_text');
            $table->date('completed_appointment_delete_pin_date')
                ->nullable()
                ->after('completed_appointment_delete_pin');
        });

        $today = BookingSetting::clinicToday()->toDateString();

        DB::table('booking_settings')
            ->whereNull('completed_appointment_delete_pin')
            ->orderBy('id')
            ->each(function (object $row) use ($today): void {
                DB::table('booking_settings')
                    ->where('id', $row->id)
                    ->update([
                        'completed_appointment_delete_pin' => BookingSetting::generateFourDigitPin(),
                        'completed_appointment_delete_pin_date' => $today,
                    ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('booking_settings', function (Blueprint $table) {
            $table->dropColumn([
                'completed_appointment_delete_pin',
                'completed_appointment_delete_pin_date',
            ]);
        });
    }
};
