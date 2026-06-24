<?php

namespace App\Http\Controllers;

use App\Models\Encadrant;
use Illuminate\Http\Request;

class EncadrantController extends Controller
{
    public function index()
    {
        return response()->json(Encadrant::all());
    }

    public function store(Request $request)
    {
        return response()->json(Encadrant::create($request->all()));
    }

    public function update(Request $request, $id)
    {
        $encadrant = Encadrant::findOrFail($id);
        $encadrant->update($request->all());
        return response()->json($encadrant);
    }

    public function destroy($id)
    {
        Encadrant::destroy($id);
        return response()->json(['message' => 'Supprimé']);
    }

    public function import(Request $request)
    {
        $request->validate(['file' => 'required']);

        try {
            \Maatwebsite\Excel\Facades\Excel::import(
                new \App\Imports\EncadrantsImport,
                $request->file('file')
            );
            return response()->json(['message' => 'Import encadrants réussi !']);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Erreur : ' . $e->getMessage()], 500);
        }
    }
}
