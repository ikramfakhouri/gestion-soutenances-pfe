<?php

namespace App\Imports;

use App\Models\Encadrant;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class EncadrantsImport implements ToCollection, WithStartRow
{
    public function startRow(): int
    {
        return 3;
    }

    public function collection(Collection $rows)
    {
        $emptyRowCount = 0;
        foreach ($rows as $row) {
            $nom    = trim($row[0] ?? '');
            $prenom = trim($row[1] ?? '');

            if (empty($nom)) {
                $emptyRowCount++;
                if ($emptyRowCount >= 10) break;
                continue;
            }
            $emptyRowCount = 0;

            // Générer un email basé sur prenom.nom@ensah.ma
            $slug  = Str::slug($prenom . '.' . $nom, '.');
            if (empty($slug)) $slug = 'prof.' . Str::random(5);
            
            $email = $slug . '@ensah.ma';
            $i     = 1;
            
            // Unicité de l'email
            while (Encadrant::withoutGlobalScope(\App\Scopes\AnneeScope::class)
                ->where('email', $email)
                ->where('annee_id', \App\Models\AnneeUniversitaire::active()?->id)
                ->where('nom', '!=', $nom)->exists()) {
                $email = $slug . $i . '@ensah.ma';
                $i++;
                if ($i > 100) break; // Sécurité anti-boucle infinie
            }

            Encadrant::updateOrCreate(
                ['email' => $email, 'annee_id' => \App\Models\AnneeUniversitaire::active()?->id],
                [
                    'nom'        => $nom,
                    'prenom'     => $prenom,
                    'discipline' => trim($row[2] ?? ''),
                    'annee_id'   => \App\Models\AnneeUniversitaire::active()?->id,
                ]
            );
        }
    }
}
