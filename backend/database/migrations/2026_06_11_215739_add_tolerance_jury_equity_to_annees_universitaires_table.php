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
            $table->integer('tolerance_jury_equity')->nullable()->default(2)->after('pause_minutes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('annees_universitaires', function (Blueprint $table) {
            $table->dropColumn('tolerance_jury_equity');
        });
    }
};
