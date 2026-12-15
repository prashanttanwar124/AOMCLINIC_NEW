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
            $table->decimal('paid_amount', 10, 2)->nullable()->after('amount');
            $table->string('payment_status', 20)->default('unpaid')->after('payment_type');
            $table->timestamp('payment_settled_at')->nullable()->after('payment_status');

            $table->index('payment_status', 'appointments_payment_status_idx');
        });

        Schema::table('medicine_bookings', function (Blueprint $table): void {
            $table->decimal('paid_amount', 10, 2)->nullable()->after('amount');
            $table->timestamp('payment_settled_at')->nullable()->after('payment_status');

            $table->index('payment_status', 'medicine_bookings_payment_status_idx');
        });

        Schema::table('courier_parcels', function (Blueprint $table): void {
            $table->decimal('paid_amount', 10, 2)->nullable()->after('amount');
            $table->string('payment_type', 50)->nullable()->after('paid_amount');
            $table->timestamp('payment_settled_at')->nullable()->after('payment_status');

            $table->index('payment_status', 'courier_parcels_payment_status_idx');
        });

        Schema::create('payment_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->string('payable_type', 50);
            $table->unsignedBigInteger('payable_id');
            $table->decimal('amount', 10, 2);
            $table->string('payment_method', 50);
            $table->string('kind', 30)->default('settlement');
            $table->string('notes', 500)->nullable();
            $table->foreignId('collected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('collected_at');
            $table->timestamps();

            $table->index(['payable_type', 'payable_id'], 'payment_transactions_payable_idx');
            $table->index('collected_at', 'payment_transactions_collected_at_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');

        Schema::table('courier_parcels', function (Blueprint $table): void {
            $table->dropIndex('courier_parcels_payment_status_idx');
            $table->dropColumn(['paid_amount', 'payment_type', 'payment_settled_at']);
        });

        Schema::table('medicine_bookings', function (Blueprint $table): void {
            $table->dropIndex('medicine_bookings_payment_status_idx');
            $table->dropColumn(['paid_amount', 'payment_settled_at']);
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropIndex('appointments_payment_status_idx');
            $table->dropColumn(['paid_amount', 'payment_status', 'payment_settled_at']);
        });
    }
};
