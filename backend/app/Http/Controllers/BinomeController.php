<?php

namespace App\Http\Controllers;

use App\Models\Etudiant;
use App\Models\Groupe;
use Illuminate\Http\Request;

class BinomeController extends Controller
{
    /**
     * Create a binome and link two students (E2 Task)
     */
    public function store(Request $request)
    {
        $request->validate([
            'student1_id' => 'required|exists:etudiants,id',
            'student2_id' => 'required|exists:etudiants,id',
            'type_projet' => 'required|string'
        ]);

        $groupe = Groupe::create(['nom' => 'Binôme ' . date('YmdHis')]);

        Etudiant::whereIn('id', [$request->student1_id, $request->student2_id])
            ->update([
                'groupe_id' => $groupe->id,
                'type_projet' => $request->type_projet
            ]);

        return response()->json(['message' => 'Binôme créé avec succès', 'groupe' => $groupe]);
    }
}
