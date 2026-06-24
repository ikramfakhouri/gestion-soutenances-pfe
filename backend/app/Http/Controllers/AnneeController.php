<?php
namespace App\Http\Controllers;
use App\Models\AnneeUniversitaire;
use App\Scopes\AnneeScope;
use App\Models\{Etudiant, Encadrant, Soutenance};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnneeController extends Controller {

    public function index() {
        return response()->json(
            AnneeUniversitaire::withCount([
                'etudiants' => function($query) { $query->withoutGlobalScope(\App\Scopes\AnneeScope::class); },
                'encadrants' => function($query) { $query->withoutGlobalScope(\App\Scopes\AnneeScope::class); },
                'soutenances' => function($query) { $query->withoutGlobalScope(\App\Scopes\AnneeScope::class); }
            ])
            ->orderByDesc('created_at')->get()
        );
    }

    public function store(Request $request) {
        $request->validate(['libelle' => 'required|string|unique:annees_universitaires,libelle']);
        $annee = null;
        DB::transaction(function () use ($request, &$annee) {
            AnneeUniversitaire::where('is_active', true)->update(['is_active' => false]);
            $annee = AnneeUniversitaire::create(['libelle' => $request->libelle, 'is_active' => true]);
        });
        return response()->json(['message' => "Année {$request->libelle} créée et activée.", 'annee' => $annee], 201);
    }

    public function activer($id) {
        $annee = AnneeUniversitaire::findOrFail($id);
        DB::transaction(function () use ($annee) {
            AnneeUniversitaire::where('is_active', true)->update(['is_active' => false]);
            $annee->update(['is_active' => true]);
        });
        return response()->json(['message' => "Année {$annee->libelle} activée.", 'annee' => $annee]);
    }

    public function stats($id) {
        $annee = AnneeUniversitaire::findOrFail($id);
        return response()->json([
            'annee'       => $annee->libelle,
            'is_active'   => $annee->is_active,
            'etudiants'   => Etudiant::withoutGlobalScope(AnneeScope::class)->where('annee_id',$id)->count(),
            'encadrants'  => Encadrant::withoutGlobalScope(AnneeScope::class)->where('annee_id',$id)->count(),
            'soutenances' => Soutenance::withoutGlobalScope(AnneeScope::class)->where('annee_id',$id)->count(),
        ]);
    }
}
