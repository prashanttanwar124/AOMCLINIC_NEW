<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Swap `chief_complaint` and `present_complaint` columns on `appointments`
     * so historical doctor complaints stored in `present_complaint` now live in
     * `chief_complaint` across all tables, history timelines, and searches.
     */
    public function up(): void
    {
        $this->swapComplaintColumns();
    }

    /**
     * Reverse the column swap cleanly without losing data.
     */
    public function down(): void
    {
        $this->swapComplaintColumns();
    }

    /**
     * Perform a lossless 3-step rename swap between `chief_complaint` and `present_complaint`.
     */
    private function swapComplaintColumns(): void
    {
        if (! Schema::hasColumns('appointments', ['chief_complaint', 'present_complaint'])) {
            return;
        }

        Schema::table('appointments', function (Blueprint $table): void {
            $table->renameColumn('chief_complaint', 'chief_complaint_swap_tmp');
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->renameColumn('present_complaint', 'chief_complaint');
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->renameColumn('chief_complaint_swap_tmp', 'present_complaint');
        });
    }
};
