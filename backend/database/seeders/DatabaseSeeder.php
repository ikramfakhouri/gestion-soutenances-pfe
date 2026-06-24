<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Filiere;
use App\Models\Encadrant;
use App\Models\Etudiant;      // ✅ was: Student
use App\Models\Salle;
use App\Models\Creneau;
use App\Models\Projet;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AnneeSeeder::class);

        // 1. Admin
        User::create([
            'name' => 'Admin ENSAH',
            'email' => 'admin@ensah.ma',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'is_active' => true
        ]);

        // 2. Filieres
        $f1 = Filiere::create(['nom' => 'Génie Informatique', 'code' => 'GINF']);
        $f2 = Filiere::create(['nom' => 'Génie Civil', 'code' => 'GC']);

        // 3. Encadrants
        $p1 = Encadrant::create(['nom' => 'Alami', 'prenom' => 'Ahmed', 'email' => 'alami@ensah.ma', 'discipline' => 'IA']);
        $p2 = Encadrant::create(['nom' => 'Bennani', 'prenom' => 'Sami', 'email' => 'bennani@ensah.ma', 'discipline' => 'Web']);
        $p3 = Encadrant::create(['nom' => 'Chakiri', 'prenom' => 'Meryem', 'email' => 'chakiri@ensah.ma', 'discipline' => 'Réseaux']);

        // 4. Etudiants
        $e1 = Etudiant::create(['nom' => 'Bousslham', 'prenom' => 'Nihad', 'email_personnel' => 'nihad@student.ma', 'cne' => '12345', 'filiere_nom' => $f1->nom]);
        $e2 = Etudiant::create(['nom' => 'Mounir', 'prenom' => 'Said', 'email_personnel' => 'said@student.ma', 'cne' => '67890', 'filiere_nom' => $f1->nom]);

        // 5. Salles
        Salle::create(['nom' => 'Amphi A', 'bloc' => 'A', 'capacite' => 100]);
        Salle::create(['nom' => 'Salle 1', 'bloc' => 'B', 'capacite' => 30]);

        // 6. Creneaux
        $dates = ['2026-06-15', '2026-06-16'];
        $slots = [
            ['09:00', '10:00'], ['10:00', '11:00'], ['11:00', '12:00'],
            ['14:00', '15:00'], ['15:00', '16:00'], ['16:00', '17:00'], ['17:00', '18:00']
        ];
        foreach ($dates as $date) {
            foreach ($slots as $slot) {
                Creneau::create(['date' => $date, 'heure_debut' => $slot[0], 'heure_fin' => $slot[1]]);
            }
        }

        // 7. Projets
        Projet::create([
            'titre' => 'Système de gestion des soutenances',
            'encadrant_id' => $p1->id,
            'student_id' => $e1->id
        ]);
    }
}