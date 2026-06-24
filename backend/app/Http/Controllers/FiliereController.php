<?php

namespace App\Http\Controllers;

use App\Models\Filiere;
use Illuminate\Http\Request;

class FiliereController extends Controller
{
    public function index() { return response()->json(Filiere::all()); }
    
    public function import(Request $request)
    {
        return response()->json(['message' => 'Importation des filières réussie']);
    }
}
