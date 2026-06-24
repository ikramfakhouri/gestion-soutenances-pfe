<?php

namespace App\Services;

use App\Models\Etudiant;
use App\Models\Encadrant;
use App\Models\Projet;
use Illuminate\Support\Facades\DB;

class AffectationService
{
    /**
     * Affecte automatiquement les étudiants sans encadrant aux professeurs disponibles.
     * Utilise une distribution équitable (Round-Robin).
     */
    public function affecterAutomatiquement()
    {
        $projetsSansEncadrant = Projet::whereNull('encadrant_id')->get();
        $professeurs = Encadrant::all();

        if ($professeurs->isEmpty()) {
            return ['error' => 'Aucun professeur trouvé pour l\'affectation.'];
        }

        if ($projetsSansEncadrant->isEmpty()) {
            return ['message' => 'Tous les étudiants sont déjà affectés.'];
        }

        $nbAffectations = 0;
        $profIndex = 0;
        $totalProfs = $professeurs->count();

        foreach ($projetsSansEncadrant as $projet) {
            $prof = $professeurs[$profIndex];
            
            $projet->update([
                'encadrant_id' => $prof->id
            ]);

            $nbAffectations++;
            // Passer au prof suivant pour équilibrer
            $profIndex = ($profIndex + 1) % $totalProfs;
        }

        return [
            'success' => true,
            'message' => "$nbAffectations étudiants ont été affectés automatiquement à $totalProfs professeurs.",
            'data' => [
                'affectations' => $nbAffectations,
                'professeurs' => $totalProfs
            ]
        ];
    }
}
