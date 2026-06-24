<?php

namespace App\Http\Controllers;

use App\Models\Projet;
use App\Models\Salle;
use App\Models\Creneau;
use App\Models\Soutenance;
use App\Models\Encadrant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DistributionController extends Controller
{
    /**
     * Smart Distribution Algorithm
     * Respects teacher availability and room constraints.
     */
    public function distribute()
    {
        // On redirige maintenant vers PlanningController qui gère tout de façon centralisée
        $planningCtrl = new PlanningController();
        return $planningCtrl->generer();
    }

    /**
     * API pour récupérer les conflits (Optimisé pour la vitesse)
     */
    public function getConflicts()
    {
        // On récupère tout d'un coup pour éviter les requêtes en boucle (N+1)
        $soutenances = Soutenance::with(['projet.encadrant', 'salle', 'creneau', 'jury1', 'jury2'])->get();
        $conflicts = [];

        // Groupement par créneau pour faciliter la détection
        $byCreneau = $soutenances->groupBy('creneau_id');

        foreach ($soutenances as $s) {
            $sConflicts = [];
            if (!$s->creneau_id) continue;

            $others = $byCreneau->get($s->creneau_id)->where('id', '!=', $s->id);

            // 1. Conflit de Salle
            $salleOccupied = $others->where('salle_id', $s->salle_id)->isNotEmpty();
            if ($salleOccupied) {
                $sConflicts[] = "⚠️ Salle occupée.";
            }

            // 2. Conflit de Professeurs (Encadrant ou Jury)
            $currentProfIds = array_filter([
                $s->projet->encadrant_id ?? null,
                $s->jury1_id,
                $s->jury2_id
            ]);

            foreach ($currentProfIds as $pid) {
                $profAlreadyBusy = $others->filter(function($other) use ($pid) {
                    return ($other->projet->encadrant_id ?? null) == $pid 
                        || $other->jury1_id == $pid 
                        || $other->jury2_id == $pid;
                })->isNotEmpty();

                if ($profAlreadyBusy) {
                    $sConflicts[] = "⚠️ Professeur déjà mobilisé.";
                    break;
                }
            }

            if (!empty($sConflicts)) {
                $conflicts[$s->id] = $sConflicts;
            }
        }

        return response()->json(['conflicts' => $conflicts]);
    }
}
