<?php

namespace App\Services\Dashboard;

use App\Models\Soutenance;
use App\Models\Encadrant;
use App\Models\Etudiant;
use App\Models\Salle;
use Illuminate\Support\Facades\DB;

/**
 * Service gérant le calcul des statistiques pour le tableau de bord.
 * Ce service regroupe les fonctions de requêtes et de formatage des données KPI.
 */
class DashboardService
{
    /**
     * Récupère l'ensemble des statistiques nécessaires pour le tableau de bord.
     *
     * @return array Tableau contenant les compteurs globaux, les répartitions par filière,
     *               l'occupation des salles, la planification journalière et la charge des enseignants.
     */
    public function getStats(): array
    {
        return [
            // Compteurs principaux pour les cartes d'indicateurs (KPIs)
            'counts' => [
                'etudiants' => Etudiant::count(),
                'professeurs' => Encadrant::count(),
                'soutenances' => Soutenance::count(),
                'salles' => Salle::count(),
            ],
            'soutenances_par_filiere' => $this->getSoutenancesParFiliere(),
            'occupation_salles' => $this->getOccupationSalles(),
            'repartition_par_jour' => $this->getRepartitionParJour(),
            'charge_professeurs' => $this->getChargeProfesseurs(),
            'encadrement_professeurs' => $this->getEncadrementParProfesseur(),
        ];
    }

    /**
     * Calcule la répartition des soutenances programmées pour chaque filière universitaire.
     *
     * @return array Liste des filières avec le nombre de soutenances associées.
     */
    private function getSoutenancesParFiliere(): array
    {
        return DB::table('soutenances')
            ->join('projets', 'soutenances.projet_id', '=', 'projets.id')
            ->join('students', 'projets.student_id', '=', 'students.id')
            ->select('students.filiere_nom', DB::raw('count(*) as count'))
            ->groupBy('students.filiere_nom')
            ->get()
            ->map(fn($item) => [
                'filiere_nom' => $item->filiere_nom ?? 'N/A', // Gestion des valeurs nulles si la filière n'est pas renseignée
                'count' => $item->count
            ])
            ->toArray();
    }

    /**
     * Calcule le taux d'occupation de chaque salle de soutenance en pourcentage
     * par rapport au nombre total de soutenances planifiées.
     *
     * @return array Liste des salles avec leur pourcentage d'occupation correspondant.
     */
    private function getOccupationSalles(): array
    {
        $totalSoutenances = Soutenance::count() ?: 1; // Évite la division par zéro si aucune soutenance n'existe
        
        return Salle::withCount('soutenances')
            ->get()
            ->map(fn($s) => [
                'salle' => $s->nom,
                'taux' => round(($s->soutenances_count / $totalSoutenances) * 100, 2) // Calcul de la part en % avec 2 décimales
            ])
            ->toArray();
    }

    /**
     * Calcule l'évolution temporelle en regroupant le nombre de soutenances par date de passage.
     *
     * @return array Liste des dates ordonnées avec le nombre de soutenances correspondantes.
     */
    private function getRepartitionParJour(): array
    {
        return Soutenance::join('creneaux', 'soutenances.creneau_id', '=', 'creneaux.id')
            ->select('creneaux.date', DB::raw('count(*) as count'))
            ->groupBy('creneaux.date')
            ->orderBy('creneaux.date')
            ->get()
            ->toArray();
    }

    /**
     * Calcule la charge de travail de chaque enseignant en tant que membre de jury
     * (somme de ses participations comme Jury 1 et Jury 2).
     *
     * @return array Liste des enseignants triée par ordre décroissant de charge de jury.
     */
    private function getChargeProfesseurs(): array
    {
        return Encadrant::withCount(['soutenancesAsJury1', 'soutenancesAsJury2'])
            ->get()
            ->map(fn($p) => [
                'nom' => $p->nom . ' ' . $p->prenom,
                'total' => $p->soutenances_as_jury1_count + $p->soutenances_as_jury2_count
            ])
            ->sortByDesc('total')
            ->values()
            ->toArray();
    }

    /**
     * Calcule le nombre de projets d'étudiants encadrés par chaque enseignant.
     *
     * @return array Liste des enseignants triée par ordre décroissant de nombre d'encadrements.
     */
    private function getEncadrementParProfesseur(): array
    {
        return Encadrant::withCount('encadrements')
            ->get()
            ->map(fn($p) => [
                'nom' => $p->nom . ' ' . $p->prenom,
                'count' => $p->encadrements_count
            ])
            ->sortByDesc('count')
            ->values()
            ->toArray();
    }
}
