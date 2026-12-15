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
        Schema::table('appointments', function (Blueprint $table): void {
            if (! Schema::hasIndex('appointments', 'appointments_follow_up_sent_idx')) {
                $table->index(['follow_up_day', 'follow_up_message_sent'], 'appointments_follow_up_sent_idx');
            }

            if (! Schema::hasIndex('appointments', 'appointments_payment_status_paid_idx')) {
                $table->index(['payment_status', 'paid_amount'], 'appointments_payment_status_paid_idx');
            }

            if (! Schema::hasIndex('appointments', 'appointments_payment_type_paid_idx')) {
                $table->index(['payment_type', 'paid_amount'], 'appointments_payment_type_paid_idx');
            }
        });

        Schema::table('patients', function (Blueprint $table): void {
            if (! Schema::hasIndex('patients', 'patients_name_idx')) {
                $table->index('name', 'patients_name_idx');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            if (Schema::hasIndex('appointments', 'appointments_follow_up_sent_idx')) {
                $table->dropIndex('appointments_follow_up_sent_idx');
            }

            if (Schema::hasIndex('appointments', 'appointments_payment_status_paid_idx')) {
                $table->dropIndex('appointments_payment_status_paid_idx');
            }

            if (Schema::hasIndex('appointments', 'appointments_payment_type_paid_idx')) {
                $table->dropIndex('appointments_payment_type_paid_idx');
            }
        });

        Schema::table('patients', function (Blueprint $table): void {
            if (Schema::hasIndex('patients', 'patients_name_idx')) {
                $table->dropIndex('patients_name_idx');
            }
        });
    }
};
