<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        // Encadrants : email unique PAR ANNÉE (même prof peut exister dans 2 années)
        Schema::table('encadrants', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->unique(['email', 'annee_id']);
        });
        // Students : CNE unique PAR ANNÉE
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique(['cne']);
            $table->unique(['cne', 'annee_id']);
        });
    }
    public function down(): void {
        Schema::table('encadrants', function (Blueprint $table) {
            $table->dropUnique(['email', 'annee_id']);
            $table->unique(['email']);
        });
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique(['cne', 'annee_id']);
            $table->unique(['cne']);
        });
    }
};
