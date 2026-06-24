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
            $table->integer('nb_profs_jury')->nullable()->default(3);
            $table->string('heure_debut_matin')->nullable()->default('09:00');
            $table->string('heure_fin_matin')->nullable()->default('12:00');
            $table->string('heure_debut_aprem')->nullable()->default('14:00');
            $table->string('heure_fin_aprem')->nullable()->default('18:00');
            $table->text('planning_error')->nullable();
        });

        Schema::table('soutenances', function (Blueprint $table) {
            $table->foreignId('jury2_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('annees_universitaires', function (Blueprint $table) {
            $table->dropColumn([
                'nb_profs_jury',
                'heure_debut_matin',
                'heure_fin_matin',
                'heure_debut_aprem',
                'heure_fin_aprem',
                'planning_error'
            ]);
        });

        Schema::table('soutenances', function (Blueprint $table) {
            $table->foreignId('jury2_id')->nullable(false)->change();
        });
    }
};
