<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\AnneeUniversitaire;

class AnneeSeeder extends Seeder {
    public function run(): void {
        // Crée l'année 2025/2026 si elle n'existe pas
        $annee = AnneeUniversitaire::firstOrCreate(
            ['libelle' => '2025/2026'],
            ['is_active' => true]
        );
        // Rattache toutes les données existantes (sans annee_id) à cette année
        $tables = ['students', 'encadrants', 'projets', 'soutenances'];
        foreach ($tables as $table) {
            DB::table($table)->whereNull('annee_id')->update(['annee_id' => $annee->id]);
        }
    }
}
