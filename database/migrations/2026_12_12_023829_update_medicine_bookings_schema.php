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
            $table->unsignedTinyInteger('improvement_percentage')->nullable()->after('fulfillment_type');
        });

        Schema::table('medicine_bookings', function (Blueprint $table) {
            $table->dropIndex(['preferred_date', 'preferred_session']);
        });

        Schema::table('medicine_bookings', function (Blueprint $table) {
            $table->dropColumn(['preferred_date', 'preferred_session', 'request_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('medicine_bookings', function (Blueprint $table) {
            $table->string('request_type', 30)->default('repeat')->after('courier_parcel_id');
            $table->date('preferred_date')->nullable()->after('status');
            $table->string('preferred_session', 20)->nullable()->after('preferred_date');
            $table->index(['preferred_date', 'preferred_session']);
        });

        Schema::table('medicine_bookings', function (Blueprint $table) {
            $table->dropColumn('improvement_percentage');
        });
    }
};
