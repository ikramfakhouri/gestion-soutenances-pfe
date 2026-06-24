<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use App\Mail\SoutenanceNotification;

class ConvocationController extends Controller
{
    // Envoyer un email de convocation
    public function envoyerConvocation(Request $request)
    {
        // 1. Valider les données reçues
        $request->validate([
            'etudiant_nom' => 'required|string',
            'etudiant_email' => 'required|email',
            'encadrant_nom' => 'required|string',
            'salle' => 'required|string',
            'date' => 'required|string',
            'heure' => 'required|string',
        ]);

        // 2. Envoyer l'email
        Mail::to($request->etudiant_email)->send(
            new SoutenanceNotification(
                $request->etudiant_nom,
                $request->encadrant_nom,
                $request->salle,
                $request->date,
                $request->heure,
            )
        );

        // 3. Retourner confirmation
        return response()->json([
            'message' => 'Convocation envoyée avec succès à ' . $request->etudiant_email,
        ], 200);
    }

    // Envoyer plusieurs emails en même temps
    public function envoyerToutesConvocations(Request $request)
    {
        $request->validate([
            'convocations' => 'required|array',
            'convocations.*.etudiant_nom' => 'required|string',
            'convocations.*.etudiant_email' => 'required|email',
            'convocations.*.encadrant_nom' => 'required|string',
            'convocations.*.salle' => 'required|string',
            'convocations.*.date' => 'required|string',
            'convocations.*.heure' => 'required|string',
        ]);

        $envoyes = 0;

        // Boucle sur chaque étudiant
        foreach ($request->convocations as $convocation) {
            Mail::to($convocation['etudiant_email'])->send(
                new SoutenanceNotification(
                    $convocation['etudiant_nom'],
                    $convocation['encadrant_nom'],
                    $convocation['salle'],
                    $convocation['date'],
                    $convocation['heure'],
                )
            );
            $envoyes++;
        }

        return response()->json([
            'message' => $envoyes . ' convocations envoyées avec succès !',
            'total' => $envoyes,
        ], 200);
    }
}