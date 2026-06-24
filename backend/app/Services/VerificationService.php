<?php

namespace App\Services;

use App\Models\Encadrant;
use App\Models\Soutenance;
use App\Models\Creneau;
use Carbon\Carbon;

class VerificationService
{
    /**
     * Analyse l'équité des affectations.
     * Signale tout professeur ayant moins de 3 ou plus de 4 étudiants encadrés.
     */
    public function auditAffectations(): array
    {
        $alerts = [];
        $professeurs = Encadrant::withCount('encadrements')->get();

        foreach ($professeurs as $prof) {
            $count = $prof->encadrements_count;
            if ($count > 0 && ($count < 3 || $count > 4)) {
                $alerts[] = [
                    'type' => 'equity',
                    'professeur' => $prof->nom . ' ' . $prof->prenom,
                    'count' => $count,
                    'message' => $count < 3 
                        ? "Sous-charge Encadrement : seulement $count étudiant(s) encadré(s) (Attendu : 3-4)."
                        : "Surcharge Encadrement : $count étudiants encadrés (Attendu : 3-4)."
                ];
            }
        }

        return $alerts;
    }

    /**
     * Analyse le planning pour détecter les anomalies.
     * Inclut l'erreur de génération de planning stockée en base si elle existe.
     */
    public function auditPlanning(): array
    {
        $anomalies = [];

        // Récupérer le champ planning_error de l'année active
        $anneeActive = \App\Models\AnneeUniversitaire::active();
        if ($anneeActive && !empty($anneeActive->planning_error)) {
            $anomalies[] = [
                'type' => 'blocking_error',
                'professeur' => 'Système',
                'message' => $anneeActive->planning_error
            ];
        }

        $soutenances = Soutenance::with(['creneau', 'projet.encadrant', 'jury1', 'jury2', 'salle'])->get();

        // 1. Vérification de la pause d'une heure
        $anomalies = array_merge($anomalies, $this->verifierPauses($soutenances));

        // 2. Vérification des superpositions (sécurité supplémentaire)
        $anomalies = array_merge($anomalies, $this->verifierSuperpositions($soutenances));

        // 3. Vérification des plages horaires
        $anomalies = array_merge($anomalies, $this->verifierHoraires($soutenances));

        // 4. Vérification de l'équité des jurys (soutenances par prof en tant que jury)
        $anomalies = array_merge($anomalies, $this->verifierEquiteJurys($soutenances));

        return $anomalies;
    }

    private function verifierHoraires($soutenances): array
    {
        $anomalies = [];
        $anneeActive = \App\Models\AnneeUniversitaire::active();
        $heureDebutMatin = $anneeActive ? ($anneeActive->heure_debut_matin ?? '09:00') : '09:00';
        $heureFinMatin   = $anneeActive ? ($anneeActive->heure_fin_matin ?? '12:00') : '12:00';
        $heureDebutAprem = $anneeActive ? ($anneeActive->heure_debut_aprem ?? '14:00') : '14:00';
        $heureFinAprem   = $anneeActive ? ($anneeActive->heure_fin_aprem ?? '18:00') : '18:00';

        foreach ($soutenances as $s) {
            if (!$s->creneau) continue;

            $h = $s->creneau->heure_debut;
            $is_morning = ($h >= $heureDebutMatin && $h < $heureFinMatin);
            $is_afternoon = ($h >= $heureDebutAprem && $h < $heureFinAprem);

            if (!$is_morning && !$is_afternoon) {
                $anomalies[] = [
                    'type' => 'invalid_hours',
                    'date' => $s->creneau->date,
                    'creneau' => $s->creneau->heure_debut . '-' . $s->creneau->heure_fin,
                    'message' => "Horaire invalide : $h (Doit être entre $heureDebutMatin-$heureFinMatin ou $heureDebutAprem-$heureFinAprem)."
                ];
            }
        }
        return $anomalies;
    }

    private function verifierPauses($soutenances): array
    {
        $anomalies = [];
        // Récupérer la pause configurable
        $anneeActive = \App\Models\AnneeUniversitaire::active();
        $pauseMinutes = $anneeActive ? ($anneeActive->pause_minutes ?? 60) : 60;

        // On regroupe par date et par professeur (encadrant, jury1, jury2)
        $planningsProf = [];
        $profsMap = Encadrant::all()->keyBy('id');

        foreach ($soutenances as $s) {
            if (!$s->creneau) continue;
            
            $profs = array_filter([
                $s->projet?->encadrant_id,
                $s->jury1_id,
                $s->jury2_id
            ]);

            foreach ($profs as $profId) {
                $planningsProf[$profId][$s->creneau->date][] = $s;
            }
        }

        foreach ($planningsProf as $profId => $dates) {
            foreach ($dates as $date => $items) {
                // Trier par heure de début
                usort($items, function($a, $b) {
                    return strcmp($a->creneau->heure_debut, $b->creneau->heure_debut);
                });

                for ($i = 0; $i < count($items) - 1; $i++) {
                    $current = $items[$i];
                    $next = $items[$i+1];

                    $finCurrent = Carbon::parse($current->creneau->heure_fin);
                    $debutNext = Carbon::parse($next->creneau->heure_debut);

                    // Si la différence est < pauseMinutes (configurable)
                    $diff = $finCurrent->diffInMinutes($debutNext);
                    if ($diff < $pauseMinutes) {
                        $prof = $profsMap[$profId] ?? null;
                        $anomalies[] = [
                            'type' => 'pause',
                            'professeur' => $prof ? ($prof->nom . ' ' . $prof->prenom) : "Inconnu ($profId)",
                            'date' => $date,
                            'creneau1' => $current->creneau->heure_debut . '-' . $current->creneau->heure_fin,
                            'creneau2' => $next->creneau->heure_debut . '-' . $next->creneau->heure_fin,
                            'message' => "Absence d'une pause de {$pauseMinutes} min pour " . ($prof ? $prof->nom : $profId) . " entre " . $current->creneau->heure_fin . " et " . $next->creneau->heure_debut . " (écart: {$diff} min)."
                        ];
                    }
                }
            }
        }

        return $anomalies;
    }

    private function verifierSuperpositions($soutenances): array
    {
        $anomalies = [];
        $count = count($soutenances);
        $profsMap = Encadrant::all()->keyBy('id');

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $s1 = $soutenances[$i];
                $s2 = $soutenances[$j];

                if ($s1->creneau_id == $s2->creneau_id) {
                    // Même créneau
                    
                    // Conflit de salle
                    if ($s1->salle_id == $s2->salle_id) {
                        $anomalies[] = [
                            'type' => 'conflict_salle',
                            'salle' => $s1->salle->nom ?? 'Inconnue',
                            'creneau' => $s1->creneau->heure_debut,
                            'message' => "Superposition de salle : " . ($s1->salle->nom ?? '') . " utilisée deux fois à " . $s1->creneau->heure_debut
                        ];
                    }

                    // Conflit de professeur
                    $profs1 = [$s1->projet?->encadrant_id, $s1->jury1_id, $s1->jury2_id];
                    $profs2 = [$s2->projet?->encadrant_id, $s2->jury1_id, $s2->jury2_id];
                    
                    $communs = array_intersect(array_filter($profs1), array_filter($profs2));
                    foreach ($communs as $profId) {
                        $prof = $profsMap[$profId] ?? null;
                        $anomalies[] = [
                            'type' => 'conflict_prof',
                            'professeur' => $prof ? ($prof->nom . ' ' . $prof->prenom) : "Inconnu ($profId)",
                            'creneau' => $s1->creneau->heure_debut,
                            'message' => "Superposition de professeur : " . ($prof ? $prof->nom : "Inconnu") . " est affecté à deux soutenances à " . $s1->creneau->heure_debut
                        ];
                    }
                }
            }
        }

        return $anomalies;
    }

    /**
     * Analyse l'équité de la répartition des participations en jury.
     */
    private function verifierEquiteJurys($soutenances): array
    {
        $anomalies = [];
        $professeurs = Encadrant::all();
        $totalProfCount = $professeurs->count();

        if ($totalProfCount > 0 && $soutenances->count() > 0) {
            $juryCounts = [];
            foreach ($professeurs as $p) {
                $juryCounts[$p->id] = 0;
            }
            foreach ($soutenances as $s) {
                if ($s->jury1_id) $juryCounts[$s->jury1_id]++;
                if ($s->jury2_id) $juryCounts[$s->jury2_id]++;
            }

            $totalJuries = array_sum($juryCounts);
            $avgJuries = $totalJuries / $totalProfCount;

            // Récupérer la tolérance d'équité configurée ou par défaut (2)
            $anneeActive = \App\Models\AnneeUniversitaire::active();
            $tolerance = $anneeActive ? ($anneeActive->tolerance_jury_equity ?? 2) : 2;

            foreach ($professeurs as $prof) {
                $count = $juryCounts[$prof->id];
                $diff = $count - $avgJuries;
                if (abs($diff) > $tolerance) {
                    $anomalies[] = [
                        'type' => 'equity_jury',
                        'professeur' => $prof->nom . ' ' . $prof->prenom,
                        'message' => $diff < 0 
                            ? "Sous-charge Jury : seulement $count participation(s) en jury (Moyenne : " . round($avgJuries, 1) . ", Tolérance : ±$tolerance)."
                            : "Surcharge Jury : $count participations en jury (Moyenne : " . round($avgJuries, 1) . ", Tolérance : ±$tolerance)."
                    ];
                }
            }
        }

        return $anomalies;
    }
}
