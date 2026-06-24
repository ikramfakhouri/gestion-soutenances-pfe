<?php

namespace App\Http\Controllers;

use App\Models\Soutenance;
use Illuminate\Support\Facades\Mail;
use App\Mail\ConvocationMail;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Send convocations to all students (User Request)
     */
    public function sendAllConvocations()
    {
        $soutenances = Soutenance::with(['projet.etudiant', 'projet.groupe.etudiants'])->get();
        $count = 0;

        foreach ($soutenances as $soutenance) {
            try {
                $emails = [];
                if ($soutenance->projet->groupe) {
                    $emails = $soutenance->projet->groupe->etudiants->pluck('email_personnel')->toArray();
                } else if ($soutenance->projet->etudiant) {
                    $emails = [$soutenance->projet->etudiant->email_personnel];
                }

                if (!empty($emails)) {
                    Mail::to($emails)->send(new ConvocationMail($soutenance));
                    $count++;
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("Failed to send email for soutenance {$soutenance->id}: " . $e->getMessage());
            }
        }

        return response()->json([
            'message' => "{$count} convocations envoyées avec succès.",
            'success' => true
        ]);
    }

    public function testConvocation()
    {
        // On prend la première soutenance pour le test
        $soutenance = Soutenance::with(['projet.etudiant', 'creneau', 'salle'])->first();

        if (!$soutenance) {
            return response()->json(['message' => "Aucune soutenance générée pour le test.", 'success' => false], 404);
        }

        try {
            Mail::to('bousslhamnihad@gmail.com')->send(new ConvocationMail($soutenance));
            return response()->json([
                'message' => "Email de test envoyé à bousslhamnihad@gmail.com avec succès !",
                'success' => true
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => "Erreur lors de l'envoi du test : " . $e->getMessage(),
                'success' => false
            ], 500);
        }
    }
}
