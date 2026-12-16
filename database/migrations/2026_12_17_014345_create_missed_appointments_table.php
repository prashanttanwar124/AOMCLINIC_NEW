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
        Schema::create('missed_appointments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->string('patient_name');
            $table->string('patient_phone', 40)->nullable();
            $table->unsignedBigInteger('original_appointment_id')->nullable()->index();
            $table->date('appointment_date')->nullable()->index();
            $table->string('slot', 10)->nullable()->index();
            $table->string('appointment_number', 20)->nullable();
            $table->unsignedInteger('appointment_order')->nullable();
            $table->string('appointment_type', 50)->nullable();
            $table->string('last_status', 30)->default('pending')->index();
            $table->string('source', 30)->default('nightly_cleanup')->index();
            $table->foreignId('deleted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('purpose_of_appointment')->nullable();
            $table->timestamp('booked_at')->nullable();
            $table->timestamp('archived_at')->useCurrent()->index();
            $table->timestamps();

            $table->index(['appointment_date', 'source']);
            $table->index(['patient_id', 'archived_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('missed_appointments');
    }
};
