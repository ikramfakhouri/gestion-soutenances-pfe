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
        Schema::table('annees_universitaires', function (Blueprint $table) {
            $table->integer('pause_minutes')->nullable()->default(60);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('annees_universitaires', function (Blueprint $table) {
            $table->dropColumn('pause_minutes');
        });
    }
};
