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
        Schema::create('intercom_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->string('sender_name');
            $table->string('sender_role', 32);
            $table->string('target_role', 32)->default('all')->index();
            $table->string('kind', 32)->default('custom');
            $table->string('body', 500);
            $table->timestamp('acknowledged_at')->nullable()->index();
            $table->foreignId('acknowledged_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('acknowledged_by_name')->nullable();
            $table->string('acknowledged_by_role', 32)->nullable();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('intercom_messages');
    }
};
