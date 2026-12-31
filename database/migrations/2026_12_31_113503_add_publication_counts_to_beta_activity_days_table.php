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
        Schema::table('beta_activity_days', function (Blueprint $table) {
            $table->unsignedInteger('count_white_paper')->default(0);
            $table->unsignedInteger('count_worksheet')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('beta_activity_days', function (Blueprint $table) {
            $table->dropColumn(['count_white_paper', 'count_worksheet']);
        });
    }
};
