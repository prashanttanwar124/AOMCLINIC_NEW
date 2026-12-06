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
        Schema::table('appointment_vitals', function (Blueprint $table) {
            $table->json('medical_history')->nullable()->after('spo2');
            $table->string('medical_history_other', 500)->nullable()->after('medical_history');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointment_vitals', function (Blueprint $table) {
            $table->dropColumn(['medical_history', 'medical_history_other']);
        });
    }
};
