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
            $table->date('start_date')->nullable();
            $table->integer('duree_minutes')->nullable();
            $table->integer('nb_jours')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('annees_universitaires', function (Blueprint $table) {
            $table->dropColumn(['start_date', 'duree_minutes', 'nb_jours']);
        });
    }
};
