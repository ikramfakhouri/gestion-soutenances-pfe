<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        $tables = ['students', 'encadrants', 'projets', 'soutenances'];
        foreach ($tables as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('annee_id')
                  ->nullable()
                  ->after('id')
                  ->constrained('annees_universitaires')
                  ->onDelete('cascade');
            });
        }
    }
    public function down(): void {
        $tables = ['students', 'encadrants', 'projets', 'soutenances'];
        foreach ($tables as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropForeign(['annee_id']);
                $t->dropColumn('annee_id');
            });
        }
    }
};
