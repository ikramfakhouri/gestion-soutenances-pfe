<?php

namespace App\Imports;

use App\Models\Salle;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Collection;

class SallesImport implements ToCollection, WithHeadingRow
{
    public function collection(Collection $rows)
    {
        $emptyRowCount = 0;
        foreach ($rows as $row) {
            $nom = trim($row['nom'] ?? $row['name'] ?? $row['salle'] ?? '');
            
            if (empty($nom)) {
                $emptyRowCount++;
                if ($emptyRowCount >= 10) break;
                continue;
            }
            $emptyRowCount = 0;

            Salle::updateOrCreate(
                ['nom' => $nom],
                [
                    'bloc'     => trim($row['bloc'] ?? $row['block'] ?? 'A'),
                    'capacite' => intval($row['capacite'] ?? $row['capacity'] ?? 30),
                ]
            );
        }
    }
}
