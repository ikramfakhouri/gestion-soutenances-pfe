<?php

namespace App\Services;

use App\Models\Etudiant;
use App\Models\Creneau;
use App\Models\Soutenance;
use App\Models\Salle;
use App\Models\Encadrant;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * Service de planification automatique des soutenances.
 * Ce service implémente un algorithme glouton sous contraintes pour affecter
 * les groupes d'étudiants à des créneaux, des salles et des jurys disponibles,
 * tout en respectant l'équité des charges de jury.
 */
class PlanningService
{
    /**
     * Durée de repos (en minutes) minimale obligatoire pour un enseignant entre deux soutenances.
     */
    private int $pauseMinutes = 60;

    /**
     * Point d'entrée pour la génération du planning.
     * Cette fonction encapsule la logique de génération et enregistre d'éventuelles erreurs sur l'année universitaire active.
     *
     * @param array|null $dates Liste de dates spécifiques à planifier (optionnel)
     * @param int $dureeMinutes Durée d'une soutenance (par défaut 60 minutes)
     * @return array Résultat contenant le statut (success/error) et des messages informatifs.
     */
    public function genererPlanning(?array $dates = null, int $dureeMinutes = 60): array
    {
        $anneeActive = \App\Models\AnneeUniversitaire::active();
        
        $result = $this->genererPlanningCore($dates, $dureeMinutes, $anneeActive);
        
        // Journalisation des erreurs de planification dans la base de données
        if ($anneeActive) {
            if (isset($result['error'])) {
                $anneeActive->update(['planning_error' => $result['error']]);
            } else {
                $anneeActive->update(['planning_error' => null]);
            }
        }
        
        return $result;
    }

    /**
     * Coeur de l'algorithme de génération du planning.
     *
     * @param array|null $dates Dates à planifier
     * @param int $dureeMinutes Durée d'un créneau
     * @param mixed $anneeActive Instance de l'année universitaire en cours
     * @return array Statut de l'opération
     */
    private function genererPlanningCore(?array $dates, int $dureeMinutes, $anneeActive): array
    {
        try {
            // Étape 1 : Nettoyage des anciennes soutenances de l'année active
            if ($anneeActive) {
                Soutenance::where('annee_id', $anneeActive->id)->delete();
            } else {
                DB::statement('SET FOREIGN_KEY_CHECKS=0;');
                Soutenance::truncate();
                DB::statement('SET FOREIGN_KEY_CHECKS=1;');
            }

            // Étape 2 : Chargement de la configuration de l'année active
            $dureeMinutes = $anneeActive ? ($anneeActive->duree_minutes ?? $dureeMinutes) : $dureeMinutes;
            $heureDebutMatin = $anneeActive ? ($anneeActive->heure_debut_matin ?? '09:00') : '09:00';
            $heureFinMatin   = $anneeActive ? ($anneeActive->heure_fin_matin ?? '12:00') : '12:00';
            $heureDebutAprem = $anneeActive ? ($anneeActive->heure_debut_aprem ?? '14:00') : '14:00';
            $heureFinAprem   = $anneeActive ? ($anneeActive->heure_fin_aprem ?? '18:00') : '18:00';
            $nbProfsJury     = $anneeActive ? ($anneeActive->nb_profs_jury ?? 3) : 3;
            $neededJuryCount = max(0, $nbProfsJury - 1); // Exclut l'encadrant, d'où nbProfsJury - 1

            // Chargement de la pause paramétrée
            $this->pauseMinutes = $anneeActive ? ($anneeActive->pause_minutes ?? 60) : 60;

            // Étape 3 : Si des dates personnalisées sont spécifiées, on regénère les créneaux
            if (!empty($dates)) {
                $slots = [];
                // Création des créneaux pour la matinée
                $startMatin = strtotime($heureDebutMatin);
                $endMatin = strtotime($heureFinMatin);
                while ($startMatin + ($dureeMinutes * 60) <= $endMatin) {
                    $slots[] = [date('H:i', $startMatin), date('H:i', $startMatin + ($dureeMinutes * 60))];
                    $startMatin += ($dureeMinutes * 60);
                }
                
                // Création des créneaux pour l'après-midi
                $startAprem = strtotime($heureDebutAprem);
                $endAprem = strtotime($heureFinAprem);
                while ($startAprem + ($dureeMinutes * 60) <= $endAprem) {
                    $slots[] = [date('H:i', $startAprem), date('H:i', $startAprem + ($dureeMinutes * 60))];
                    $startAprem += ($dureeMinutes * 60);
                }

                // Suppression des anciens créneaux pour éviter les doublons sur ces dates
                Creneau::whereIn('date', array_filter($dates))->delete();

                // Insertion des nouveaux créneaux générés dans la base de données
                foreach ($dates as $date) {
                    if (empty($date)) continue;
                    foreach ($slots as $slot) {
                        Creneau::create([
                            'date' => $date,
                            'heure_debut' => $slot[0],
                            'heure_fin' => $slot[1]
                        ]);
                    }
                }
            }

            // Étape 4 : Lancement automatique des affectations d'encadrements manquantes
            $affectationResult = (new \App\Services\AffectationService())->affecterAutomatiquement();
            if (isset($affectationResult['error'])) {
                return ['error' => $affectationResult['error']];
            }

            // Étape 5 : Récupération et regroupement des étudiants par filière
            // La normalisation LOWER(TRIM()) évite les doublons dus aux variations de casse/espaces
            $groupes = Etudiant::whereHas('projet')
                ->with('projet')
                ->get()
                ->groupBy(fn($e) => mb_strtolower(trim($e->filiere_nom ?? ''), 'UTF-8'));

            if ($groupes->isEmpty()) {
                return ['error' => 'Aucun étudiant affecté à un professeur trouvé.'];
            }

            // Préparation des pools par filière pour équilibrer la distribution
            $pools = [];
            foreach ($groupes as $nomFiliere => $etudiants) {
                $pools[] = [
                    'nom'       => $nomFiliere,
                    'etudiants' => $etudiants->shuffle()->values()->toArray()
                ];
            }

            // Mélange alterné entre les filières (Round-Robin) pour équilibrer le planning
            $mixed = collect();
            $hasMore = true;
            while ($hasMore) {
                $hasMore = false;
                foreach ($pools as &$pool) {
                    if (!empty($pool['etudiants'])) {
                        $mixed->push(array_pop($pool['etudiants']));
                        $hasMore = true; 
                    }
                }
            }

            // Étape 6 : Récupération des ressources matérielles et temporelles disponibles
            $professeurs = Encadrant::all();
            
            if (!empty($dates)) {
                $creneaux = Creneau::whereIn('date', $dates)->orderBy('date')->orderBy('heure_debut')->get();
            } else {
                $creneaux = Creneau::orderBy('date')->orderBy('heure_debut')->get();
            }
            
            // Exclusion des salles d'archives (salles non actives)
            $salles = Salle::where('nom', 'NOT LIKE', '%Archive%')->orderBy('nom')->get();

            // Vérification de la capacité physique théorique
            $capaciteMax = $creneaux->count() * $salles->count();
            $nombreSoutenances = $mixed->count();

            if ($capaciteMax < $nombreSoutenances) {
                return ['error' => "Capacité insuffisante : $capaciteMax créneaux disponibles (" . $creneaux->count() . " créneaux horaires × " . $salles->count() . " salles) pour $nombreSoutenances soutenances à programmer. Veuillez augmenter le nombre de jours ou le nombre de salles."];
            }

            $soutenancesCrees = 0;
            
            // Suivi des charges de jury par professeur pour garantir une répartition équitable
            $juryLoads = [];
            foreach ($professeurs as $p) {
                $juryLoads[$p->id] = 0;
            }
            
            // Étape 7 : Algorithme d'affectation glouton sous contraintes de disponibilité
            foreach ($creneaux as $creneau) {
                foreach ($salles as $salle) {
                    if ($mixed->isEmpty()) break 2;

                    // Trouver un étudiant dont l'encadrant est libre sur ce créneau (temps de pause inclus)
                    $etudiantKey = $this->trouverEtudiantDisponible($mixed, $creneau);
                    
                    if ($etudiantKey === null) {
                        continue; // Aucun enseignant-encadrant libre, on passe au créneau suivant
                    }

                    $etudiant = $mixed->pull($etudiantKey);
                    $projetId = $etudiant['projet']['id'];
                    $encadrantId = $etudiant['projet']['encadrant_id'];

                    // Recherche des jurys disponibles et libres sur ce créneau
                    $jurys = $this->trouverJurysDisponibles($professeurs, $creneau, $encadrantId, $neededJuryCount, $juryLoads);

                    if (count($jurys) < $neededJuryCount) {
                        // En cas de manque de jurys, on replace l'étudiant dans la file d'attente
                        $mixed->push($etudiant);
                        continue;
                    }

                    // Création physique de la soutenance dans la base
                    Soutenance::create([
                        'projet_id' => $projetId,
                        'salle_id'  => $salle->id,
                        'creneau_id'=> $creneau->id,
                        'jury1_id'  => $neededJuryCount >= 1 && isset($jurys[0]) ? $jurys[0]->id : null,
                        'jury2_id'  => $neededJuryCount >= 2 && isset($jurys[1]) ? $jurys[1]->id : null,
                        'duree_minutes' => $dureeMinutes,
                        'annee_id' => $anneeActive?->id
                    ]);

                    // Incrémenter le compteur de charges pour les professeurs désignés comme jury
                    foreach ($jurys as $j) {
                        $juryLoads[$j->id]++;
                    }

                    $soutenancesCrees++;
                }
            }

            // Si tous les groupes n'ont pas pu être planifiés
            if ($mixed->isNotEmpty()) {
                return ['error' => "Le planning n'a pas pu être complété en raison des contraintes de disponibilité (professeurs trop occupés ou pauses obligatoires). " . $mixed->count() . " soutenances n'ont pas pu être placées. Veuillez augmenter le nombre de jours ou de salles."];
            }

            return [
                'success' => true,
                'message' => "Planning généré avec succès ($soutenancesCrees soutenances).",
                'total' => $soutenancesCrees
            ];

        } catch (\Exception $e) {
            return ['error' => 'Erreur de planification : ' . $e->getMessage()];
        }
    }

    /**
     * Recherche dans la liste des étudiants en attente un étudiant disponible
     * dont l'encadrant n'est pas déjà occupé sur le créneau donné.
     *
     * @param \Illuminate\Support\Collection $mixed Liste des étudiants en attente.
     * @param Creneau $creneau Créneau horaire d'évaluation.
     * @return int|null Index de l'étudiant dans la collection, ou null si aucun n'est dispo.
     */
    private function trouverEtudiantDisponible($mixed, $creneau)
    {
        $occupes = $this->getIdsOccupes($creneau);

        foreach ($mixed as $key => $etudiant) {
            $encadrantId = $etudiant['projet']['encadrant_id'] ?? null;
            if ($encadrantId && !in_array($encadrantId, $occupes)) {
                return $key;
            }
        }
        return null;
    }

    /**
     * Recherche des jurys disponibles pour un créneau, en respectant la spécialité informatique
     * et l'équité des charges de travail.
     *
     * @param \Illuminate\Support\Collection $professeurs Liste de tous les professeurs.
     * @param Creneau $creneau Créneau horaire d'évaluation.
     * @param int $encadrantId ID de l'encadrant du projet (qui ne peut pas être jury de son propre projet).
     * @param int $neededJuryCount Nombre de jurys recherchés.
     * @param array $juryLoads Référence sur les charges de jurys actuelles.
     * @return \Illuminate\Support\Collection Liste des jurys sélectionnés.
     */
    private function trouverJurysDisponibles($professeurs, $creneau, $encadrantId, int $neededJuryCount = 2, &$juryLoads = [])
    {
        // 1. Identification des professeurs occupés (Directement ou en période de pause adjacente)
        $occupes = $this->getIdsOccupes($creneau);
        if ($encadrantId) $occupes[] = $encadrantId; // L'encadrant ne peut être jury de son projet

        // 2. Vérification de la spécialité de l'encadrant (Informatique ou non)
        $encadrant = Encadrant::find($encadrantId);
        $encadrantIsInfo = $encadrant && str_contains(strtolower($encadrant->discipline ?? ''), 'info');

        // 3. Filtrage des professeurs libres
        $disponibles = $professeurs->filter(fn($p) => !in_array($p->id, $occupes));

        // 4. Séparation des professeurs par discipline informatique, triés par leur charge de jury (pour l'équité)
        $infoProfs = $disponibles->filter(fn($p) => str_contains(strtolower($p->discipline ?? ''), 'info'))->shuffle();
        if (!empty($juryLoads)) {
            $infoProfs = $infoProfs->sortBy(fn($p) => $juryLoads[$p->id] ?? 0);
        }
        
        $autreProfs = $disponibles->filter(fn($p) => !str_contains(strtolower($p->discipline ?? ''), 'info'))->shuffle();
        if (!empty($juryLoads)) {
            $autreProfs = $autreProfs->sortBy(fn($p) => $juryLoads[$p->id] ?? 0);
        }

        $selected = collect();

        // 5. Application de la règle métier : au moins 2 informaticiens dans le jury complet (Encadrant inclus)
        if ($encadrantIsInfo) {
            // Si l'encadrant est info, nous avons besoin d'au moins 1 jury info supplémentaire
            if ($neededJuryCount >= 1 && $infoProfs->isNotEmpty()) {
                $selected->push($infoProfs->first());
                $infoProfs->shift();
            }
            // Remplissage des jurys restants par ordre de charge minimale
            $toutDispo = $infoProfs->merge($autreProfs);
            if (!empty($juryLoads)) {
                $toutDispo = $toutDispo->sortBy(fn($p) => $juryLoads[$p->id] ?? 0);
            } else {
                $toutDispo = $toutDispo->shuffle();
            }
            while ($selected->count() < $neededJuryCount && $toutDispo->isNotEmpty()) {
                $selected->push($toutDispo->first());
                $toutDispo->shift();
            }
        } else {
            // Si l'encadrant n'est pas info, nous essayons d'affecter en priorité 2 jurys info
            $requiredInfoCount = min(2, $neededJuryCount);
            while ($selected->count() < $requiredInfoCount && $infoProfs->isNotEmpty()) {
                $selected->push($infoProfs->first());
                $infoProfs->shift();
            }
            // Remplissage complémentaire
            $toutDispo = $infoProfs->merge($autreProfs);
            if (!empty($juryLoads)) {
                $toutDispo = $toutDispo->sortBy(fn($p) => $juryLoads[$p->id] ?? 0);
            } else {
                $toutDispo = $toutDispo->shuffle();
            }
            while ($selected->count() < $neededJuryCount && $toutDispo->isNotEmpty()) {
                $selected->push($toutDispo->first());
                $toutDispo->shift();
            }
        }

        return $selected->values();
    }

    /**
     * Identifie les enseignants (encadrants + jurys) occupés pour un créneau donné,
     * en prenant en compte les chevauchements et les temps de pause obligatoires.
     *
     * @param Creneau $creneau Créneau horaire à analyser.
     * @return array Liste des IDs d'enseignants indisponibles.
     */
    private function getIdsOccupes($creneau)
    {
        $pauseMinutes = $this->pauseMinutes;
        
        // 1. Récupération des enseignants directement affectés à une soutenance sur ce créneau précis
        $directs = Soutenance::where('creneau_id', $creneau->id)
            ->with('projet')
            ->get()
            ->flatMap(fn($s) => [$s->projet->encadrant_id, $s->jury1_id, $s->jury2_id])
            ->filter()
            ->unique()
            ->toArray();

        // 2. Récupération des enseignants indisponibles en raison de la pause minimale
        $creneauDebut = Carbon::parse($creneau->date . ' ' . $creneau->heure_debut);
        $creneauFin   = Carbon::parse($creneau->date . ' ' . $creneau->heure_fin);

        // Récupération de toutes les autres soutenances programmées le même jour
        $soutenancesJour = Soutenance::whereHas('creneau', function($q) use ($creneau) {
            $q->where('date', $creneau->date)
              ->where('id', '!=', $creneau->id);
        })
        ->with(['projet', 'creneau'])
        ->get();

        $proximes = [];
        foreach ($soutenancesJour as $s) {
            if (!$s->creneau) continue;

            $sDebut = Carbon::parse($creneau->date . ' ' . $s->creneau->heure_debut);
            $sFin   = Carbon::parse($creneau->date . ' ' . $s->creneau->heure_fin);

            // Calcul du temps de pause réel (gap) séparant les deux soutenances
            $gap = null;
            if ($sFin->lte($creneauDebut)) {
                $gap = $sFin->diffInMinutes($creneauDebut);
            } elseif ($sDebut->gte($creneauFin)) {
                $gap = $creneauFin->diffInMinutes($sDebut);
            } else {
                $gap = 0; // Chevauchement direct détecté
            }

            // Si le repos est inférieur au minimum requis, l'enseignant est bloqué
            if ($gap < $pauseMinutes) {
                $ids = array_filter([
                    $s->projet->encadrant_id ?? null,
                    $s->jury1_id,
                    $s->jury2_id
                ]);
                $proximes = array_merge($proximes, $ids);
            }
        }

        return array_unique(array_merge($directs, $proximes));
    }
}
