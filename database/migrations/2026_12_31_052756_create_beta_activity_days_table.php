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
        Schema::create('beta_activity_days', function (Blueprint $table) {
            $table->date('day')->primary();
            foreach (['count_visit', 'count_explore', 'count_create', 'count_export', 'count_resume', 'demo_website', 'demo_event', 'demo_product', 'demo_wedding', 'demo_library', 'demo_rad', 'demo_cicd', 'demo_pagibig'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('beta_activity_days');
    }
};
