<?php

namespace App\Http\Controllers;

use App\Models\Etudiant;
use App\Models\Groupe;
use App\Models\Encadrant;
use App\Models\Projet;
use App\Models\Salle;
use App\Models\Creneau;
use App\Models\Soutenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\PlanningService;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\StudentsImport;

class StudentController extends Controller
{
    public function index()
    {
        return response()->json(Etudiant::with(['groupe', 'projet.encadrant', 'projet.soutenance.salle', 'projet.soutenance.creneau'])->get());
    }

    public function store(Request $request)
    {
        return response()->json(['message' => "Ajout manuel interdit. Utilisez l'import Excel."], 405);
    }

    public function update(Request $request, $id)
    {
        $student = Etudiant::findOrFail($id);
        $validated = $request->validate([
            'cne'              => 'required|string|unique:students,cne,' . $student->id,
            'nom'              => 'required|string',
            'prenom'           => 'required|string',
            'email_personnel'  => 'required|email|unique:students,email_personnel,' . $student->id,
            'email_academique' => 'required|email|unique:students,email_academique,' . $student->id,
        ]);
        $student->update($validated);
        return response()->json($student);
    }

    public function destroy($id)
    {
        $student = Etudiant::findOrFail($id);
        $student->delete();
        return response()->json(['message' => 'Étudiant supprimé avec succès']);
    }

    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls']);
        try {
            Excel::import(new StudentsImport(), $request->file('file'));
            return response()->json(['message' => "Importation terminée avec succès !"]);
        } catch (\Exception $e) {
            return response()->json(['message' => "Erreur lors de l'importation : " . $e->getMessage()], 500);
        }
    }

    public function affecter(Request $request, $id)
    {
        $request->validate(['encadrant_id' => 'required|exists:encadrants,id']);
        $student = Etudiant::findOrFail($id);
        $projet = Projet::updateOrCreate(['student_id' => $student->id], [
            'titre'        => 'Projet de PFE - ' . $student->nom . ' ' . $student->prenom,
            'encadrant_id' => $request->encadrant_id
        ]);
        return response()->json(['message' => 'Encadrant affecté avec succès', 'projet' => $projet]);
    }

    public function autoAffecter()
    {
        $students = Etudiant::whereDoesntHave('projet', function($q) {
            $q->whereNotNull('encadrant_id');
        })->get();

        if ($students->isEmpty()) {
            return response()->json(['message' => 'Tous les étudiants ont déjà un encadrant.'], 200);
        }

        $encadrants = Encadrant::withCount('encadrements')->get();
        if ($encadrants->isEmpty()) {
            return response()->json(['message' => 'Aucun encadrant disponible.'], 400);
        }

        $loads = [];
        foreach ($encadrants as $e) {
            $loads[$e->id] = $e->encadrements_count;
        }

        $count = 0;
        foreach ($students as $student) {
            asort($loads);
            $encadrantId = key($loads);

            Projet::updateOrCreate(['student_id' => $student->id], [
                'titre'        => 'Projet de PFE - ' . $student->nom . ' ' . $student->prenom,
                'encadrant_id' => $encadrantId
            ]);

            $loads[$encadrantId]++;
            $count++;
        }

        return response()->json([
            'message' => "Affectation équitable terminée : $count étudiants répartis.",
            'success' => true
        ]);
    }

    /**
     * Importe les données centralisées depuis un fichier Excel multi-onglets
     * et génère automatiquement le planning des soutenances.
     */
    public function importCentralized(Request $request)
    {
        // 1. Validation du fichier Excel téléversé
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls'
        ]);

        $file = $request->file('file');
        try {
            // Chargement du fichier Excel à l'aide de PhpSpreadsheet pour une lecture directe des onglets
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
        } catch (\Exception $e) {
            return response()->json(['error' => "Erreur lors de la lecture du fichier Excel : " . $e->getMessage()], 400);
        }

        // --- ÉTAPE 1 : PARSING & VALIDATION DE L'ONGLET 'CONFIGS' ---
        $configsSheet = null;
        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $normalized = mb_strtolower(trim($sheetName));
            if (str_contains($normalized, 'config')) {
                $configsSheet = $spreadsheet->getSheetByName($sheetName);
                break;
            }
        }

        if (!$configsSheet) {
            return response()->json(['error' => "L'onglet 'configs' est introuvable dans le fichier Excel."], 400);
        }

        // Valeurs par défaut issues du seeder
        $SEEDER_DATES        = ['2026-06-15', '2026-06-16'];
        $SEEDER_DUREE        = 60;   // minutes
        $SEEDER_NB_JOURS     = count($SEEDER_DATES);
        $SEEDER_NB_PROFS     = 3;
        $SEEDER_HEURE_DEBUT_MATIN = '09:00';
        $SEEDER_HEURE_FIN_MATIN   = '12:00';
        $SEEDER_HEURE_DEBUT_APREM = '14:00';
        $SEEDER_HEURE_FIN_APREM   = '18:00';

        $numberOfDays  = null;
        $extractedDate = null;
        $dureeMinutes  = null;
        $nbProfsJury   = null;
        $heureDebutMatin = null;
        $heureFinMatin   = null;
        $heureDebutAprem = null;
        $heureFinAprem   = null;

        $highestRow = $configsSheet->getHighestRow();
        for ($r = 1; $r <= $highestRow; $r++) {
            $label = mb_strtolower(trim($configsSheet->getCell("A$r")->getValue() ?? ''));
            if (empty($label)) continue;

            $val = trim($configsSheet->getCell("B$r")->getValue() ?? $configsSheet->getCell("A" . ($r + 1))->getValue() ?? '');

            // Nombre de jours de soutenance
            if (str_contains($label, 'jours') || str_contains($label, 'nb de jours') || str_contains($label, 'nb jours')) {
                $parsed = intval($val);
                if ($parsed > 0) $numberOfDays = $parsed;
            }

            // Durée de soutenance (en minutes)
            if (str_contains($label, 'durée') || str_contains($label, 'duree') || str_contains($label, 'minutes')) {
                if (!empty($val)) {
                    if (preg_match('/([\d.,]+)\s*(heure|h)/i', $val, $matches)) {
                        $dureeMinutes = intval(floatval(str_replace(',', '.', $matches[1])) * 60);
                    } elseif (preg_match('/([\d.,]+)\s*(minute|min|m)/i', $val, $matches)) {
                        $dureeMinutes = intval(str_replace(',', '.', $matches[1]));
                    } else {
                        $numVal = floatval(str_replace(',', '.', $val));
                        if ($numVal > 0) {
                            if ($numVal <= 5) {
                                $dureeMinutes = intval($numVal * 60);
                            } else {
                                $dureeMinutes = intval($numVal);
                            }
                        }
                    }
                }
            }

            // Nombre de profs par jury
            if (str_contains($label, 'profs par jury') || str_contains($label, 'profs/jury') || str_contains($label, 'professeurs par jury') || (str_contains($label, 'jury') && str_contains($label, 'prof'))) {
                $parsed = intval($val);
                if ($parsed > 0) $nbProfsJury = $parsed;
            }

            // Plages horaires matin
            if (str_contains($label, 'matin')) {
                if (str_contains($label, 'début') || str_contains($label, 'debut') || str_contains($label, 'commence')) {
                    $heureDebutMatin = $val;
                } elseif (str_contains($label, 'fin') || str_contains($label, 'termine')) {
                    $heureFinMatin = $val;
                }
            }

            // Plages horaires après-midi
            if (str_contains($label, 'après-midi') || str_contains($label, 'apres-midi') || str_contains($label, 'aprem') || str_contains($label, 'après midi') || str_contains($label, 'apres midi')) {
                if (str_contains($label, 'début') || str_contains($label, 'debut') || str_contains($label, 'commence')) {
                    $heureDebutAprem = $val;
                } elseif (str_contains($label, 'fin') || str_contains($label, 'termine')) {
                    $heureFinAprem = $val;
                }
            }

            // Date de début
            if (str_contains($label, 'date de début') || str_contains($label, 'date debut') || str_contains($label, 'date de debut') || $label === 'date') {
                for ($c = 'A'; $c <= 'E'; $c++) {
                    $cell    = $configsSheet->getCell("$c$r");
                    $cellVal = $cell->getValue();
                    if (empty($cellVal)) continue;

                    if (is_string($cellVal) && (str_contains(mb_strtolower($cellVal), 'date') || str_contains(mb_strtolower($cellVal), 'début'))) {
                        continue;
                    }

                    // CAS 1 : cellule formatée comme date par Excel
                    if (\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                        try {
                            $extractedDate = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($cellVal)->format('Y-m-d');
                            break;
                        } catch (\Exception $e) {}
                    }

                    // CAS 2 : serial number Excel brut (number_format=General → isDateTime() false)
                    // Ex: 45440 = 2024-05-28. Plage 40000–60000 ≈ 2009–2064
                    if (is_int($cellVal) || (is_float($cellVal) && $cellVal == floor($cellVal))) {
                        $intVal = (int) $cellVal;
                        if ($intVal > 40000 && $intVal < 60000) {
                            try {
                                $extractedDate = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($intVal)->format('Y-m-d');
                                break;
                            } catch (\Exception $e) {}
                        }
                    }

                    // CAS 3 : string YYYY-MM-DD
                    if (is_string($cellVal) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($cellVal))) {
                        $extractedDate = trim($cellVal);
                        break;
                    }

                    // CAS 4 : string DD/MM/YYYY
                    if (is_string($cellVal) && preg_match('/^\d{2}\/\d{2}\/\d{4}$/', trim($cellVal))) {
                        $parts = explode('/', trim($cellVal));
                        $extractedDate = $parts[2] . '-' . $parts[1] . '-' . $parts[0];
                        break;
                    }
                }
            }
        }

        // Fallback pour la date de début si non trouvée via le label
        if (!$extractedDate) {
            for ($r = 1; $r <= $highestRow; $r++) {
                for ($c = 'A'; $c <= 'E'; $c++) {
                    $cell    = $configsSheet->getCell("$c$r");
                    $cellVal = $cell->getValue();
                    if (empty($cellVal)) continue;

                    // CAS 1 : cellule formatée comme date
                    if (\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                        try {
                            $extractedDate = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($cellVal)->format('Y-m-d');
                            break 2;
                        } catch (\Exception $e) {}
                    }

                    // CAS 2 : serial number Excel brut (number_format=General)
                    if (is_int($cellVal) || (is_float($cellVal) && $cellVal == floor($cellVal))) {
                        $intVal = (int) $cellVal;
                        if ($intVal > 40000 && $intVal < 60000) {
                            try {
                                $extractedDate = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($intVal)->format('Y-m-d');
                                break 2;
                            } catch (\Exception $e) {}
                        }
                    }

                    // CAS 3 : string YYYY-MM-DD
                    if (is_string($cellVal) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($cellVal))) {
                        $extractedDate = trim($cellVal);
                        break 2;
                    }

                    // CAS 4 : string DD/MM/YYYY
                    if (is_string($cellVal) && preg_match('/^\d{2}\/\d{2}\/\d{4}$/', trim($cellVal))) {
                        $parts = explode('/', trim($cellVal));
                        $extractedDate = $parts[2] . '-' . $parts[1] . '-' . $parts[0];
                        break 2;
                    }
                }
            }
        }

        // Formatage des heures extraites
        $heureDebutMatin = $this->parseExcelTime($heureDebutMatin, $SEEDER_HEURE_DEBUT_MATIN);
        $heureFinMatin   = $this->parseExcelTime($heureFinMatin, $SEEDER_HEURE_FIN_MATIN);
        $heureDebutAprem = $this->parseExcelTime($heureDebutAprem, $SEEDER_HEURE_DEBUT_APREM);
        $heureFinAprem   = $this->parseExcelTime($heureFinAprem, $SEEDER_HEURE_FIN_APREM);

        if (!$nbProfsJury) $nbProfsJury = $SEEDER_NB_PROFS;
        if (!$dureeMinutes) $dureeMinutes = $SEEDER_DUREE;
        if (!$numberOfDays) $numberOfDays = $SEEDER_NB_JOURS;

        $useSeeder = false;
        if (!$extractedDate) {
            $useSeeder     = true;
            $extractedDate = $SEEDER_DATES[0];
        }

        // Validation des configs
        $validationError = null;
        $tDebutMatin = strtotime($heureDebutMatin);
        $tFinMatin   = strtotime($heureFinMatin);
        $tDebutAprem = strtotime($heureDebutAprem);
        $tFinAprem   = strtotime($heureFinAprem);

        if ($tDebutMatin === false || $tFinMatin === false || $tDebutMatin >= $tFinMatin) {
            $validationError = "Plage horaire du matin incorrecte : $heureDebutMatin - $heureFinMatin.";
        } elseif ($tDebutAprem === false || $tFinAprem === false || $tDebutAprem >= $tFinAprem) {
            $validationError = "Plage horaire de l'après-midi incorrecte : $heureDebutAprem - $heureFinAprem.";
        } else {
            $dureeMatin = ($tFinMatin - $tDebutMatin) / 60;
            $dureeAprem = ($tFinAprem - $tDebutAprem) / 60;
            if ($dureeMatin < $dureeMinutes) {
                $validationError = "La plage horaire du matin ({$dureeMatin} minutes) est insuffisante pour une soutenance de {$dureeMinutes} minutes.";
            } elseif ($dureeAprem < $dureeMinutes) {
                $validationError = "La plage horaire de l'après-midi ({$dureeAprem} minutes) est insuffisante pour une soutenance de {$dureeMinutes} minutes.";
            }
        }

        if ($numberOfDays <= 0 || $numberOfDays > 30) {
            $validationError = "Le nombre de jours ($numberOfDays) doit être compris entre 1 et 30.";
        }

        // --- ÉTAPE 2 : PARSING DE L'ONGLET 'SALLES' ---
        $sallesSheet = null;
        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $normalized = mb_strtolower(trim($sheetName));
            if (str_contains($normalized, 'salle') || str_contains($normalized, 'room')) {
                $sallesSheet = $spreadsheet->getSheetByName($sheetName);
                break;
            }
        }
        $rooms = [];
        if ($sallesSheet) {
            $hRow = $sallesSheet->getHighestRow();
            $hCol = $sallesSheet->getHighestColumn();
            
            $nameCol = 'A';
            for ($col = 'A'; $col <= $hCol; $col++) {
                $header = mb_strtolower(trim($sallesSheet->getCell("{$col}1")->getValue() ?? ''));
                if (in_array($header, ['sa', 'salle', 'nom', 'name', 'salles'])) {
                    $nameCol = $col;
                    break;
                }
            }
            for ($row = 2; $row <= $hRow; $row++) {
                $name = trim($sallesSheet->getCell("$nameCol$row")->getValue() ?? '');
                if (!empty($name)) {
                    $rooms[] = ['nom' => $name, 'bloc' => 'A', 'capacite' => 30];
                }
            }
        }

        // --- ÉTAPE 3 : PARSING DE L'ONGLET 'PROFS' (ENCADRANTS) ---
        $profsSheet = null;
        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $normalized = mb_strtolower(trim($sheetName));
            if (str_contains($normalized, 'prof') || str_contains($normalized, 'encadrant') || str_contains($normalized, 'teacher')) {
                $profsSheet = $spreadsheet->getSheetByName($sheetName);
                break;
            }
        }
        $professors = [];
        if ($profsSheet) {
            $hRow = $profsSheet->getHighestRow();
            $hCol = $profsSheet->getHighestColumn();
            return response()->json([
                'success'     => true,
                'import_only' => true,
                'warning'     => $configError,
                'message'     => "Les données ont été importées mais le planning n'a pas pu être généré : $configError",
            ], 207);
        }

        // --- ÉTAPE 7 : GÉNÉRATION DU PLANNING ---
        $dates = $useSeeder ? $SEEDER_DATES : $this->computeDates($extractedDate, $numberOfDays);

        $service = new PlanningService();
        $result  = $service->genererPlanning($dates, $dureeMinutes);

        if (isset($result['error'])) {
            if ($anneeActiveModel) $anneeActiveModel->update(['planning_error' => $result['error']]);
            return response()->json([
                'success'     => true,
                'import_only' => true,
                'warning'     => $result['error'],
                'message'     => "Les données ont été importées mais le planning n'a pas pu être généré : " . $result['error'],
            ], 207);
        }

        if ($anneeActiveModel) $anneeActiveModel->update(['planning_error' => null]);

        $sourceMessage = $useSeeder
            ? "Les configs étaient vides : valeurs par défaut utilisées (dates : " . implode(', ', $SEEDER_DATES) . ", durée : {$SEEDER_DUREE} min)."
            : "Planning généré sur $numberOfDays jours à partir du $extractedDate.";

        return response()->json([
            'success'     => true,
            'message'     => "Import centralisé réussi ! $sourceMessage",
            'seeder_used' => $useSeeder,
            'data'        => $result
        ]);
    }

    /**
     * Importe uniquement les données sans générer le planning.
     */
    public function importOnly(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls']);
        $file = $request->file('file');
        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
        } catch (\Exception $e) {
            return response()->json(['error' => "Erreur lors de la lecture du fichier Excel : " . $e->getMessage()], 400);
        }

        // --- ÉTAPE 1 : PARSING DE L'ONGLET 'CONFIGS' ---
        $configsSheet = null;
        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            if (str_contains(mb_strtolower(trim($sheetName)), 'config')) {
                $configsSheet = $spreadsheet->getSheetByName($sheetName);
                break;
            }
        }
        if (!$configsSheet) {
            return response()->json(['error' => "L'onglet 'configs' est introuvable dans le fichier Excel."], 400);
        }

        $cfg             = $this->parseConfigsSheet($configsSheet);
        $numberOfDays    = $cfg['numberOfDays'];
        $extractedDate   = $cfg['extractedDate'];
        $dureeMinutes    = $cfg['dureeMinutes'];
        $nbProfsJury     = $cfg['nbProfsJury'];
        $heureDebutMatin = $cfg['heureDebutMatin'];
        $heureFinMatin   = $cfg['heureFinMatin'];
        $heureDebutAprem = $cfg['heureDebutAprem'];
        $heureFinAprem   = $cfg['heureFinAprem'];
        $useSeeder       = $cfg['useSeeder'];
        $toleranceJuryEquity = $cfg['toleranceJuryEquity'] ?? 2;

        // --- ÉTAPE 2 : PARSING DE L'ONGLET 'SALLES' ---
        $sallesSheet = null;
        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $normalized = mb_strtolower(trim($sheetName));
            if (str_contains($normalized, 'salle') || str_contains($normalized, 'room')) {
                $sallesSheet = $spreadsheet->getSheetByName($sheetName);
                break;
            }
        }
        $rooms = [];
        if ($sallesSheet) {
            $hRow = $sallesSheet->getHighestRow();
            $hCol = $sallesSheet->getHighestColumn();
            $nameCol = 'A';
            for ($col = 'A'; $col <= $hCol; $col++) {
                $header = mb_strtolower(trim($sallesSheet->getCell("{$col}1")->getValue() ?? ''));
                if (in_array($header, ['sa', 'salle', 'nom', 'name', 'salles'])) { $nameCol = $col; break; }
            }
            for ($row = 2; $row <= $hRow; $row++) {
                $name = trim($sallesSheet->getCell("$nameCol$row")->getValue() ?? '');
                if (!empty($name)) $rooms[] = ['nom' => $name, 'bloc' => 'A', 'capacite' => 30];
            }
        }

        // --- ÉTAPE 3 : PARSING DE L'ONGLET 'PROFS' ---
        $profsSheet = null;
        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $normalized = mb_strtolower(trim($sheetName));
            if (str_contains($normalized, 'prof') || str_contains($normalized, 'encadrant') || str_contains($normalized, 'teacher')) {
                $profsSheet = $spreadsheet->getSheetByName($sheetName);
                break;
            }
        }
        $professors = [];
        if ($profsSheet) {
            $hRow = $profsSheet->getHighestRow();
            $hCol = $profsSheet->getHighestColumn();
            $nomCol = 'A'; $prenomCol = 'B'; $specCol = 'C';
            for ($col = 'A'; $col <= $hCol; $col++) {
                $header = mb_strtolower(trim($profsSheet->getCell("{$col}1")->getValue() ?? ''));
                if (str_contains($header, 'prenom') || str_contains($header, 'prénom')) $prenomCol = $col;
                else if (str_contains($header, 'nom') || $header === 'name') $nomCol = $col;
                else if (str_contains($header, 'spécial') || str_contains($header, 'special') || str_contains($header, 'disc')) $specCol = $col;
            }
            for ($row = 2; $row <= $hRow; $row++) {
                $nom = trim($profsSheet->getCell("$nomCol$row")->getValue() ?? '');
                if (empty($nom)) continue;
                $professors[] = [
                    'nom'        => $nom,
                    'prenom'     => trim($profsSheet->getCell("$prenomCol$row")->getValue() ?? ''),
                    'discipline' => trim($profsSheet->getCell("$specCol$row")->getValue() ?? '')
                ];
            }
        }

        // --- ÉTAPE 4 : PARSING DE L'ONGLET 'ETUDIANTS' ---
        $studentsSheet = null;
        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $normalized = mb_strtolower(trim($sheetName));
            if (str_contains($normalized, 'etudiant') || str_contains($normalized, 'étudiant') || str_contains($normalized, 'student')) {
                $studentsSheet = $spreadsheet->getSheetByName($sheetName);
                break;
            }
        }
        $students = [];
        if ($studentsSheet) {
            $hRow = $studentsSheet->getHighestRow();
            $hCol = $studentsSheet->getHighestColumn();
            $nomCol = 'A'; $prenomCol = 'B'; $filiereCol = 'C'; $emailCol = null;
            for ($col = 'A'; $col <= $hCol; $col++) {
                $header = mb_strtolower(trim($studentsSheet->getCell("{$col}1")->getValue() ?? ''));
                if (str_contains($header, 'prenom') || str_contains($header, 'prénom')) $prenomCol = $col;
                else if (str_contains($header, 'nom') || $header === 'name') $nomCol = $col;
                else if (str_contains($header, 'filiere') || str_contains($header, 'filière')) $filiereCol = $col;
                else if (str_contains($header, 'email') || str_contains($header, 'mail')) $emailCol = $col;
            }
            for ($row = 2; $row <= $hRow; $row++) {
                $nom = trim($studentsSheet->getCell("$nomCol$row")->getValue() ?? '');
                if (empty($nom)) continue;
                $students[] = [
                    'nom'     => $nom,
                    'prenom'  => trim($studentsSheet->getCell("$prenomCol$row")->getValue() ?? ''),
                    'filiere' => trim($studentsSheet->getCell("$filiereCol$row")->getValue() ?? ''),
                    'email'   => $emailCol ? trim($studentsSheet->getCell("$emailCol$row")->getValue() ?? '') : ''
                ];
            }
        }

        // --- ÉTAPE 5 : TRANSACTION DE BDD ---
        $anneeActiveModel = null;
        DB::transaction(function () use ($rooms, $professors, $students, $extractedDate, $dureeMinutes, $numberOfDays, $nbProfsJury, $heureDebutMatin, $heureFinMatin, $heureDebutAprem, $heureFinAprem, $toleranceJuryEquity, &$anneeActiveModel) {
            // Calculer l'année universitaire depuis la date de début des soutenances
            // Ex: date 2024-05-28 → mois 5 < 9 → année universitaire 2023/2024
            $dateDebut    = \Carbon\Carbon::parse($extractedDate);
            $anneeDebut   = $dateDebut->month >= 9
                ? $dateDebut->year
                : $dateDebut->year - 1;
            $libelleAnnee = $anneeDebut . '/' . ($anneeDebut + 1);

            \App\Models\AnneeUniversitaire::where('libelle', '!=', $libelleAnnee)->update(['is_active' => false]);

            $anneeActive = \App\Models\AnneeUniversitaire::firstOrCreate(['libelle' => $libelleAnnee]);
            $anneeActive->update([
                'is_active'         => true,
                'start_date'        => $extractedDate,
                'duree_minutes'     => $dureeMinutes,
                'nb_jours'          => $numberOfDays,
                'nb_profs_jury'     => $nbProfsJury,
                'heure_debut_matin' => $heureDebutMatin,
                'heure_fin_matin'   => $heureFinMatin,
                'heure_debut_aprem' => $heureDebutAprem,
                'heure_fin_aprem'   => $heureFinAprem,
                'planning_error'    => null,
                'tolerance_jury_equity' => $toleranceJuryEquity,
            ]);
            $anneeId          = $anneeActive->id;
            $anneeActiveModel = $anneeActive;

            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
            Soutenance::where('annee_id', $anneeId)->delete();
            Projet::whereHas('etudiant', fn($q) => $q->where('annee_id', $anneeId))->delete();
            Etudiant::where('annee_id', $anneeId)->delete();
            Encadrant::where('annee_id', $anneeId)->delete();
            Salle::query()->delete();
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');

            foreach ($rooms as $r) {
                Salle::updateOrCreate(['nom' => $r['nom']], $r);
            }

            $insertedProfs   = [];
            $usedProfsEmails = [];
            foreach ($professors as $p) {
                $baseEmail = strtolower(preg_replace('/[^A-Za-z0-9.]/', '', $p['prenom'] . '.' . $p['nom'])) . '@ensah.ma';
                $email = $baseEmail;
                $i = 1;
                while (in_array($email, $usedProfsEmails) || Encadrant::where('email', $email)->exists()) {
                    $email = str_replace('@ensah.ma', $i . '@ensah.ma', $baseEmail);
                    $i++;
                }
                $usedProfsEmails[] = $email;
                $insertedProfs[] = Encadrant::create([
                    'nom'        => $p['nom'],
                    'prenom'     => $p['prenom'],
                    'email'      => $email,
                    'discipline' => $p['discipline'],
                    'annee_id'   => $anneeId
                ]);
            }

            $insertedStudents = [];
            $usedCnes         = [];
            foreach ($students as $s) {
                $baseCne = 'CNE_' . strtoupper(substr(md5($s['nom'] . '|' . $s['prenom'] . '|' . $s['filiere']), 0, 8));
                $cne = $baseCne;
                $idx = 1;
                while (in_array($cne, $usedCnes)) { $cne = $baseCne . '_' . $idx; $idx++; }
                $usedCnes[] = $cne;

                $groupe = null;
                // Valeur canonique de la filière : trim + recherche dans la table filieres
                $filiereRaw = trim($s['filiere'] ?? '');
                $filiereCanonique = $filiereRaw;

                if (!empty($filiereRaw)) {
                    // Recherche insensible à la casse dans la table filieres
                    $filiereModel = \App\Models\Filiere::whereRaw('LOWER(TRIM(nom)) = ?', [mb_strtolower($filiereRaw, 'UTF-8')])->first();
                    if ($filiereModel) {
                        // Utilise le nom canonique stocké en BDD (casse officielle)
                        $filiereCanonique = $filiereModel->nom;
                    } else {
                        // Nouvelle filière : on la crée dans la table filieres
                        $filiereModel = \App\Models\Filiere::create([
                            'nom'  => $filiereRaw,
                            'code' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $filiereRaw)),
                        ]);
                        $filiereCanonique = $filiereRaw;
                    }

                    $groupe = \App\Models\Groupe::firstOrCreate(
                        ['filiere' => $filiereCanonique],
                        ['nom'     => $filiereCanonique]
                    );
                }

                $student = Etudiant::create([
                    'cne'              => $cne,
                    'nom'              => $s['nom'],
                    'prenom'           => $s['prenom'],
                    'filiere_nom'      => $filiereCanonique, // Nom canonique normalisé
                    'email_personnel'  => $s['email'] ?: null,
                    'email_academique' => $s['email'] ?: (strtolower(preg_replace('/[^A-Za-z0-9.]/', '', $s['prenom'] . '.' . $s['nom'])) . '@ensah.ma'),
                    'groupe_id'        => $groupe ? $groupe->id : null,
                    'annee_id'         => $anneeId
                ]);

                $projet = Projet::create([
                    'student_id' => $student->id,
                    'titre'      => 'Projet PFE - ' . $student->nom . ' ' . $student->prenom,
                ]);

                $insertedStudents[] = ['student' => $student, 'projet' => $projet];
            }

            if (!empty($insertedProfs) && !empty($insertedStudents)) {
                $loads = array_fill_keys(array_map(fn($p) => $p->id, $insertedProfs), 0);
                foreach ($insertedStudents as $pair) {
                    asort($loads);
                    $bestProfId = key($loads);
                    $pair['projet']->update(['encadrant_id' => $bestProfId]);
                    $loads[$bestProfId]++;
                }
            }
        });

        // Validate configs and store error if found (so it appears in Audit)
        $configError = $this->validateConfigsForPlanning(
            $numberOfDays, $dureeMinutes,
            $heureDebutMatin, $heureFinMatin,
            $heureDebutAprem, $heureFinAprem
        );
        if ($configError && $anneeActiveModel) {
            $anneeActiveModel->update(['planning_error' => $configError]);
        }

        return response()->json([
            'success'      => true,
            'message'      => "Importation réussie ! Les données ont été sauvegardées en BDD sans générer de planning."
                . ($configError ? " ⚠️ Attention : $configError" : ''),
            'config_error' => $configError,
            'config' => [
                'start_date'        => $extractedDate,
                'duree_minutes'     => $dureeMinutes,
                'nb_jours'          => $numberOfDays,
                'nb_profs_jury'     => $nbProfsJury,
                'heure_debut_matin' => $heureDebutMatin,
                'heure_fin_matin'   => $heureFinMatin,
                'heure_debut_aprem' => $heureDebutAprem,
                'heure_fin_aprem'   => $heureFinAprem,
                'seeder_used'       => $useSeeder,
                'tolerance_jury_equity' => $toleranceJuryEquity
            ]
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PRIVATE HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Parses the 'configs' Excel sheet and returns all configuration values.
     * Falls back to seeder defaults for any missing/empty row value.
     *
     * Expected sheet structure (see screenshot):
     *   Section 1 – Paramètres généraux:
     *     Nombre de jours           | B  | C (jours)
     *     Nombre de profs par jury  | B  | C (profs)
     *     Date de début             | B  |
     *     Durée par soutenance      | B  | C (heure|minutes)
     *
     *   Section 2 – Créneaux horaires:
     *     Heure de début (matin)    | B (HH:MM)
     *     Heure de fin (matin)      | B (HH:MM)
     *     Heure de début (après-midi) | B (HH:MM)
     *     Heure de fin (après-midi)   | B (HH:MM)
     */
    private function parseConfigsSheet($configsSheet): array
    {
        $SEEDER_DATES    = ['2026-06-15', '2026-06-16'];
        $SEEDER_DUREE    = 60;
        $SEEDER_NB_JOURS = count($SEEDER_DATES);

        $numberOfDays    = null;
        $extractedDate   = null;
        $dureeMinutes    = null;
        $nbProfsJury     = null;
        $heureDebutMatin = null;
        $heureFinMatin   = null;
        $heureDebutAprem = null;
        $heureFinAprem   = null;
        $toleranceJuryEquity = null;

        $highestRow = $configsSheet->getHighestRow();
        for ($r = 1; $r <= $highestRow; $r++) {
            $labelRaw = $configsSheet->getCell("A$r")->getValue();
            $label    = mb_strtolower(trim($labelRaw ?? ''));
            if (empty($label)) continue;

            $valCell  = $configsSheet->getCell("B$r");
            $valRaw   = $valCell->getValue();
            $unitRaw  = mb_strtolower(trim($configsSheet->getCell("C$r")->getValue() ?? ''));
            $val      = trim($valRaw ?? '');
            $rowEmpty = ($val === '' || $valRaw === null);

            // ── Nombre de jours ──────────────────────────────────────────
            if (str_contains($label, 'jours') && !str_contains($label, 'heure')) {
                if (!$rowEmpty) {
                    $p = intval($val);
                    if ($p > 0) $numberOfDays = $p;
                }
            }

            // ── Nombre de profs par jury ──────────────────────────────────
            if ((str_contains($label, 'jury') || str_contains($label, 'profs par') || str_contains($label, 'professeurs par'))
                && !str_contains($label, 'tolerance') && !str_contains($label, 'tolérance') && !str_contains($label, 'ecart') && !str_contains($label, 'écart') && !str_contains($label, 'equit')) {
                if (!$rowEmpty) {
                    $p = intval($val);
                    if ($p >= 1) $nbProfsJury = $p;
                }
            }

            // ── Tolérance équité jury ─────────────────────────────────────
            if (str_contains($label, 'tolerance') || str_contains($label, 'tolérance') || str_contains($label, 'ecart') || str_contains($label, 'écart')) {
                if (str_contains($label, 'jury') || str_contains($label, 'equit')) {
                    if (!$rowEmpty) {
                        $p = intval($val);
                        if ($p >= 0) $toleranceJuryEquity = $p;
                    }
                }
            }

            // ── Durée par soutenance ──────────────────────────────────────
            if ((str_contains($label, 'durée') || str_contains($label, 'duree')) && str_contains($label, 'soutenance')) {
                if (!$rowEmpty) {
                    $p = floatval($val);
                    if ($p > 0) {
                        // Unit: "heure" or "h" → convert to minutes; otherwise already minutes
                        if (str_contains($unitRaw, 'heure') || $unitRaw === 'h') {
                            $dureeMinutes = intval($p * 60);
                        } else {
                            $dureeMinutes = intval($p);
                        }
                    }
                }
            }

            // ── Créneaux horaires ─────────────────────────────────────────
            $isDebut = str_contains($label, 'début') || str_contains($label, 'debut');
            $isFin   = str_contains($label, 'fin');
            $isMatin = str_contains($label, 'matin');
            $isAprem = str_contains($label, 'après') || str_contains($label, 'apres') || str_contains($label, 'midi');

            if ($isDebut && $isMatin && !$rowEmpty) {
                $heureDebutMatin = $this->parseExcelTime($valCell) ?? $val;
            }
            if ($isFin && $isMatin && !$rowEmpty) {
                $heureFinMatin = $this->parseExcelTime($valCell) ?? $val;
            }
            if ($isDebut && $isAprem && !$rowEmpty) {
                $heureDebutAprem = $this->parseExcelTime($valCell) ?? $val;
            }
            if ($isFin && $isAprem && !$rowEmpty) {
                $heureFinAprem = $this->parseExcelTime($valCell) ?? $val;
            }

            // ── Date de début (scan cols A→E for any date value) ──────────
            if ($extractedDate) continue;
            for ($c = 'A'; $c <= 'E'; $c++) {
                $cell    = $configsSheet->getCell("$c$r");
                $cellVal = $cell->getValue();
                if (empty($cellVal)) continue;

                // CAS 1 : cellule formatée comme date par Excel
                if (\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                    try {
                        // Skip pure time fractions (< 1 day since 1900-01-01)
                        if (is_numeric($cellVal) && floatval($cellVal) < 1) continue;
                        $extractedDate = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($cellVal)->format('Y-m-d');
                        break;
                    } catch (\Exception $e) {}
                }

                // CAS 2 : serial number Excel brut (number_format=General → isDateTime() false)
                // Ex: 45440 = 2024-05-28. Plage 40000–60000 ≈ 2009–2064
                if (is_int($cellVal) || (is_float($cellVal) && $cellVal == floor($cellVal))) {
                    $intVal = (int) $cellVal;
                    if ($intVal > 40000 && $intVal < 60000) {
                        try {
                            $extractedDate = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($intVal)->format('Y-m-d');
                            break;
                        } catch (\Exception $e) {}
                    }
                }

                if (is_string($cellVal)) {
                    // CAS 3 : string YYYY-MM-DD
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($cellVal))) {
                        $extractedDate = trim($cellVal); break;
                    }
                    // CAS 4 : string DD/MM/YYYY
                    if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', trim($cellVal))) {
                        $parts = explode('/', trim($cellVal));
                        $extractedDate = $parts[2] . '-' . $parts[1] . '-' . $parts[0];
                        break;
                    }
                    // CAS 5 : DD-MM-YY ou DD-MM-YYYY
                    if (preg_match('/^\d{2}-\d{2}-(\d{2}|\d{4})$/', trim($cellVal))) {
                        $parts = explode('-', trim($cellVal));
                        $year  = strlen($parts[2]) === 2 ? '20' . $parts[2] : $parts[2];
                        $extractedDate = $year . '-' . $parts[1] . '-' . $parts[0];
                        break;
                    }
                }
            }
        }

        // ── Apply seeder defaults for any missing value ────────────────────
        $useSeeder = false;
        if (!$extractedDate) {
            // Entire configs section is empty/unreadable → use seeder values
            $useSeeder       = true;
            $extractedDate   = $SEEDER_DATES[0];
            $numberOfDays    = $SEEDER_NB_JOURS;
            $dureeMinutes    = $SEEDER_DUREE;
            $nbProfsJury     = 3;
            $heureDebutMatin = '09:00';
            $heureFinMatin   = '12:00';
            $heureDebutAprem = '14:00';
            $heureFinAprem   = '18:00';
            $toleranceJuryEquity = 2;
        } else {
            // Date provided; fill in individual missing fields with defaults
            if (!$numberOfDays)    $numberOfDays    = $SEEDER_NB_JOURS;
            if (!$dureeMinutes)    $dureeMinutes    = $SEEDER_DUREE;
            if (!$nbProfsJury)     $nbProfsJury     = 3;
            if (!$heureDebutMatin) $heureDebutMatin = '09:00';
            if (!$heureFinMatin)   $heureFinMatin   = '12:00';
            if (!$heureDebutAprem) $heureDebutAprem = '14:00';
            if (!$heureFinAprem)   $heureFinAprem   = '18:00';
            if ($toleranceJuryEquity === null) $toleranceJuryEquity = 2;
        }

        return compact(
            'numberOfDays', 'extractedDate', 'dureeMinutes',
            'nbProfsJury', 'heureDebutMatin', 'heureFinMatin',
            'heureDebutAprem', 'heureFinAprem', 'useSeeder',
            'SEEDER_DATES', 'SEEDER_DUREE', 'SEEDER_NB_JOURS',
            'toleranceJuryEquity'
        );
    }

    /**
     * Converts an Excel cell value to a HH:MM time string.
     * Excel stores times as fractions of a day (e.g., 0.354166… = 08:30).
     */
    private function parseExcelTime($cell, $default = null): ?string
    {
        if ($cell instanceof \PhpOffice\PhpSpreadsheet\Cell\Cell) {
            $val = $cell->getValue();
        } else {
            $val = $cell;
        }

        if ($val === null || $val === '') return $default;

        if (is_numeric($val)) {
            $frac = floatval($val);
            if ($frac >= 0 && $frac < 1) {
                try {
                    return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($val)->format('H:i');
                } catch (\Exception $e) {}
            }
        }

        // Already a string like "08:30" or "8:30" or "09h30" or "9"
        $strVal = trim((string)$val);
        
        // Gérer '09h30' ou '9h'
        if (preg_match('/^(\d{1,2})[hH](\d{2})?$/', $strVal, $matches)) {
            $hour = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
            $minute = str_pad($matches[2] ?? '00', 2, '0', STR_PAD_LEFT);
            return "$hour:$minute";
        }

        if (preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', $strVal, $matches)) {
            $hour = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
            $minute = str_pad($matches[2], 2, '0', STR_PAD_LEFT);
            return "$hour:$minute";
        }

        if (preg_match('/^\d{1,2}$/', $strVal)) {
            return str_pad($strVal, 2, '0', STR_PAD_LEFT) . ':00';
        }

        return $default;
    }

    /**
     * Validates configuration values before generating the planning.
     * Returns an error message, or null if everything is valid.
     */
    private function validateConfigsForPlanning(
        int    $numberOfDays,
        int    $dureeMinutes,
        string $heureDebutMatin,
        string $heureFinMatin,
        string $heureDebutAprem,
        string $heureFinAprem
    ): ?string {
        if ($numberOfDays <= 0 || $numberOfDays > 30) {
            return "Le nombre de jours ($numberOfDays) doit être compris entre 1 et 30.";
        }
        if ($dureeMinutes <= 0 || $dureeMinutes > 240) {
            return "La durée par soutenance ($dureeMinutes minutes) est invalide (doit être entre 1 et 240 minutes).";
        }

        $tDebutMatin = strtotime($heureDebutMatin);
        $tFinMatin   = strtotime($heureFinMatin);
        $tDebutAprem = strtotime($heureDebutAprem);
        $tFinAprem   = strtotime($heureFinAprem);

        if ($tDebutMatin >= $tFinMatin) {
            return "Horaires du matin invalides : $heureDebutMatin ≥ $heureFinMatin.";
        }
        if ($tDebutAprem >= $tFinAprem) {
            return "Horaires de l'après-midi invalides : $heureDebutAprem ≥ $heureFinAprem.";
        }

        $slotsMatin = (int)(($tFinMatin - $tDebutMatin) / 60 / $dureeMinutes);
        $slotsAprem = (int)(($tFinAprem - $tDebutAprem) / 60 / $dureeMinutes);

        if (($slotsMatin + $slotsAprem) <= 0) {
            return "La durée par soutenance ($dureeMinutes min) est trop longue pour les plages horaires définies "
                . "(matin : $heureDebutMatin–$heureFinMatin, après-midi : $heureDebutAprem–$heureFinAprem). "
                . "Aucun créneau possible.";
        }

        return null;
    }

    /**
     * Computes working dates (skipping Sundays) starting from $startDate for $numberOfDays working days.
     */
    private function computeDates(string $startDate, int $numberOfDays): array
    {
        $dates     = [];
        $addedDays = 0;
        $offset    = 0;
        while ($addedDays < $numberOfDays) {
            $currentDate = date('Y-m-d', strtotime($startDate . " + $offset days"));
            if (date('w', strtotime($currentDate)) != 0) { // 0 = Sunday
                $dates[] = $currentDate;
                $addedDays++;
            }
            $offset++;
        }
        return $dates;
    }
}
