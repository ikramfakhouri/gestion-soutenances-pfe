<?php

namespace App\Http\Controllers;

use App\Services\PlanningService;
use App\Models\Soutenance;
use App\Models\Etudiant;
use App\Models\Encadrant;
use App\Models\Projet;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class PlanningController extends Controller
{
    public function generer(\Illuminate\Http\Request $request): JsonResponse
    {
        try {
            $anneeActive = \App\Models\AnneeUniversitaire::active();
            
            $dates = $request->input('dates');
            $dureeMinutes = $request->input('duree_minutes');
            
            if (empty($dates) && $anneeActive) {
                $startDate = $anneeActive->start_date;
                $nbJours = $anneeActive->nb_jours;
                $dureeMinutes = $dureeMinutes ?? $anneeActive->duree_minutes;
                
                if ($startDate && $nbJours) {
                    $dates = [];
                    $addedDays = 0;
                    $offset = 0;
                    while ($addedDays < $nbJours) {
                        $currentDate = date('Y-m-d', strtotime($startDate . " + $offset days"));
                        if (date('w', strtotime($currentDate)) != 0) { // 0 = Dimanche
                            $dates[] = $currentDate;
                            $addedDays++;
                        }
                        $offset++;
                    }
                }
            }
            
            // Fallbacks
            if (empty($dates)) {
                $dates = ['2026-06-15', '2026-06-16'];
            }
            if (!$dureeMinutes) {
                $dureeMinutes = 60;
            }

            $service = new PlanningService();
            $result = $service->genererPlanning($dates, $dureeMinutes);

            if (isset($result['error'])) {
                return response()->json(['error' => $result['error']], 400);
            }

            return response()->json([
                'success' => true,
                'message' => 'Planning généré avec succès',
                'data'    => $result,
            ]);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la génération du planning : ' . $e->getMessage());
            return response()->json(['error' => 'Erreur lors de la génération : ' . $e->getMessage()], 500);
        }
    }

    /**
     * Liste toutes les soutenances (Format aplati pour le frontend).
     */
    public function index(): JsonResponse
    {
        try {
            // On remet les vraies données car le test dummy a prouvé que la route marche.
            // On utilise des eager loadings pour éviter les requêtes N+1
            $soutenances = Soutenance::with([
                'projet.etudiant', 
                'projet.encadrant', 
                'salle', 
                'creneau', 
                'jury1', 
                'jury2'
            ])
            ->join('creneaux', 'soutenances.creneau_id', '=', 'creneaux.id')
            ->join('salles', 'soutenances.salle_id', '=', 'salles.id')
            ->orderBy('creneaux.date')
            ->orderBy('creneaux.heure_debut')
            ->orderBy('salles.nom')
            ->select('soutenances.*')
            ->get()->map(function($s) {
                return [
                    'id'        => $s->id,
                    // Utilisation de l'opérateur null-safe pour éviter les erreurs 500 si une relation manque
                    'etudiant'  => ($s->projet?->etudiant?->nom ?? 'Inconnu') . ' ' . ($s->projet?->etudiant?->prenom ?? ''),
                    'projet'    => $s->projet?->titre ?? 'Sans titre',
                    'encadrant' => ($s->projet?->encadrant?->nom ?? 'À définir') . ' ' . ($s->projet?->encadrant?->prenom ?? ''),
                    // jury est un tableau de noms pour simplifier le filtrage/affichage
                    'jury'      => array_values(array_filter([
                        $s->jury1 ? ($s->jury1->nom . ' ' . $s->jury1->prenom) : null,
                        $s->jury2 ? ($s->jury2->nom . ' ' . $s->jury2->prenom) : null
                    ])),
                    'date'      => $s->creneau?->date ?? '',
                    'heure'     => $s->creneau ? ($s->creneau->heure_debut . ' - ' . $s->creneau->heure_fin) : '',
                    'salle'     => $s->salle?->nom ?? 'À définir',
                    'filiere'   => $s->projet?->etudiant?->filiere_nom ?? 'N/A',
                    'salle_id'  => $s->salle_id,
                    'creneau_id'=> $s->creneau_id
                ];
            });

            return response()->json(['data' => $soutenances]);
        } catch (\Exception $e) {
            Log::error('Erreur index planning : ' . $e->getMessage());
            // Retourner une erreur JSON propre plutôt que de laisser PHP crasher
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function convocations(): JsonResponse
    {
        return $this->index();
    }

    public function audit(): JsonResponse
    {
        try {
            $service = new \App\Services\VerificationService();
            return response()->json([
                'affectations' => $service->auditAffectations(),
                'planning' => $service->auditPlanning()
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
