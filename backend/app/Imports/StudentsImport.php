<?php

namespace App\Imports;

use App\Models\Etudiant;
use App\Models\Groupe;
use App\Models\Projet;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\BeforeSheet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class StudentsImport implements ToCollection, WithHeadingRow, WithEvents
{
    private $filiereName = 'Sans Filière';

    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => function(BeforeSheet $event) {
                $this->filiereName = $event->getSheet()->getTitle();
            },
        ];
    }

    public function collection(Collection $rows)
    {
        // 1. Trouver ou créer le groupe
        $groupe = Groupe::firstOrCreate(
            ['filiere' => $this->filiereName],
            ['nom' => $this->filiereName]
        );

        $studentsToInsert = [];
        $processedCount = 0;
        $emptyStreak = 0;

        foreach ($rows as $row) {
            $cne = trim($row['cne'] ?? $row['code'] ?? $row['id'] ?? $row['c_n_e'] ?? '');
            $nom = trim($row['nom'] ?? $row['name'] ?? '');

            if (empty($cne) || empty($nom)) {
                $emptyStreak++;
                if ($emptyStreak > 10) break; // Sécurité absolue contre les lignes fantômes
                continue;
            }
            $emptyStreak = 0;
            $processedCount++;

            // Sécurité anti-fichier géant (plus de 2000 étudiants est anormal pour un PFE)
            if ($processedCount > 2000) break;

            try {
                // Pour la vitesse, on fait un updateOrCreate mais on évite les relations lourdes
                $student = Etudiant::updateOrCreate(
                    ['cne' => $cne, 'annee_id' => \App\Models\AnneeUniversitaire::active()?->id],
                    [
                        'nom'              => $nom,
                        'prenom'           => trim($row['prenom'] ?? $row['first_name'] ?? ''),
                        'email_personnel'  => trim($row['email_personnel'] ?? $row['email'] ?? $row['mail'] ?? ''),
                        'email_academique' => trim($row['email_academique'] ?? ''),
                        'filiere_nom'      => $this->filiereName,
                        'groupe_id'        => $groupe->id,
                        'annee_id'         => \App\Models\AnneeUniversitaire::active()?->id,
                    ]
                );

                // On crée le projet seulement s'il n'existe pas, mais de façon ultra-rapide
                if (!$student->projet_id && !Projet::where('student_id', $student->id)->exists()) {
                    Projet::create([
                        'student_id' => $student->id,
                        'titre'      => 'Projet PFE - ' . $student->nom . ' ' . $student->prenom,
                    ]);
                }

            } catch (\Exception $e) {
                Log::error("Import error for CNE $cne: " . $e->getMessage());
            }
        }
    }
}
