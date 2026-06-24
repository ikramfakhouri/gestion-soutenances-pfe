<?php

namespace App\Http\Controllers;

use App\Models\Salle;
use Illuminate\Http\Request;

class SalleController extends Controller
{
    public function index() { return response()->json(Salle::all()); }
    public function store(Request $request) { return response()->json(Salle::create($request->all())); }
    
    public function import(Request $request)
    {
        $request->validate(['file' => 'required']);
        \Maatwebsite\Excel\Facades\Excel::import(new \App\Imports\SallesImport, $request->file('file'));
        return response()->json(['message' => 'Importation des salles réussie']);
    }
}
