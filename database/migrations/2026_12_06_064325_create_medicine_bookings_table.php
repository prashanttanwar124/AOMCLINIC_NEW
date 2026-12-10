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
        Schema::create('medicine_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('booked_by_patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->foreignId('booked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('fulfilled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('courier_parcel_id')->nullable()->constrained('courier_parcels')->nullOnDelete();
            $table->string('request_type', 30)->default('repeat');
            $table->string('fulfillment_type', 20)->default('pickup');
            $table->string('status', 30)->default('pending');
            $table->date('preferred_date')->nullable();
            $table->string('preferred_session', 20)->nullable();
            $table->text('delivery_address')->nullable();
            $table->unsignedSmallInteger('requested_days')->nullable();
            $table->text('complaints')->nullable();
            $table->json('medicines')->nullable();
            $table->unsignedSmallInteger('days_prescription')->nullable();
            $table->date('follow_up_date')->nullable();
            $table->text('medication_instructions')->nullable();
            $table->text('staff_notes')->nullable();
            $table->decimal('amount', 10, 2)->nullable();
            $table->string('payment_type', 50)->nullable();
            $table->string('payment_status', 20)->default('unpaid');
            $table->boolean('stock_deducted')->default(false);
            $table->dateTime('fulfilled_at')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index(['preferred_date', 'preferred_session']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('medicine_bookings');
    }
};
