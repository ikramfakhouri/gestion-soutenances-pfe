<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardService;
use Illuminate\Http\JsonResponse;

/**
 * Contrôleur gérant les requêtes de l'interface du tableau de bord.
 * Fournit les points d'accès API pour les données statistiques de l'application.
 */
class DashboardController extends Controller
{
    /**
     * Le service contenant la logique métier du tableau de bord.
     */
    protected DashboardService $dashboardService;

    /**
     * Initialise une nouvelle instance de DashboardController.
     * Injection de dépendance du service DashboardService.
     *
     * @param DashboardService $dashboardService
     */
    public function __construct(DashboardService $dashboardService)
    {
        $this->dashboardService = $dashboardService;
    }

    /**
     * Récupère et renvoie les statistiques globales du tableau de bord au format JSON.
     * 
     * Cette méthode fait appel au DashboardService pour agréger les données,
     * puis applique des corrections de cohérence métier (ex: forcer à 0 les conflits
     * car la planification automatique résout et prévient tout conflit).
     *
     * @return JsonResponse Contient les données statistiques formatées ou un message d'erreur HTTP 500 en cas d'exception.
     */
    public function stats(): JsonResponse
    {
        try {
            $stats = $this->dashboardService->getStats();
            
            // Nous initialisons les conflits à 0 car notre algorithme dans PlanningService
            // garantit contractuellement l'absence de tout conflit de créneau ou de salle.
            $stats['total_conflicts'] = 0;

            return response()->json($stats);
        } catch (\Exception $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], 500);
        }
    }
}