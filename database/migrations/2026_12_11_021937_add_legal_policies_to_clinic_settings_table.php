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
        Schema::table('clinic_settings', function (Blueprint $table) {
            $table->longText('terms_and_conditions')->nullable()->after('logo_path');
            $table->longText('privacy_policy')->nullable()->after('terms_and_conditions');
            $table->timestamp('legal_updated_at')->nullable()->after('privacy_policy');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clinic_settings', function (Blueprint $table) {
            $table->dropColumn([
                'terms_and_conditions',
                'privacy_policy',
                'legal_updated_at',
            ]);
        });
    }
};
