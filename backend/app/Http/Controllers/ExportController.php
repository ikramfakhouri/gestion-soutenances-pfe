<?php

namespace App\Http\Controllers;

use App\Models\Soutenance;
use App\Models\Etudiant;
use App\Models\Encadrant;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    private $profColors = ['FFD1DC', 'B2E2F2', 'C1E1C1', 'FDFD96', 'FFB347', 'B39EB5', 'FF6961', '77DD77', 'AEC6CF', 'F49AC2', 'CB99C9', 'FFD1BA'];

    /**
     * Palette de couleurs assignée par ordre alphabétique des filières présentes
     * dans students.filiere_nom. Aucune table externe n'est consultée.
     */
    private array $filiereColorPalette = [
        'F8CBAD', // orange
        'E2EFDA', // vert
        '9BC2E6', // bleu
        'FFE699', // jaune
        'D9D9D9', // gris
        'FCE4D6', // saumon
        'DDEBF7', // bleu pâle
        'EAF4E7', // vert pâle
    ];

    private function getProfColor($id) {
        return $this->profColors[$id % count($this->profColors)];
    }

    /**
     * Retourne le style (label = nom complet exact + couleur hex) associé à une filière.
     * Source unique : students.filiere_nom (valeurs réelles importées depuis Excel).
     * Jamais de codes inventés — $style['label'] contient toujours le nom complet.
     */
    private function getFiliereStyle(string $filiereNom): array
    {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            $noms = Etudiant::select('filiere_nom')
                ->whereNotNull('filiere_nom')
                ->where('filiere_nom', '!=', '')
                ->distinct()
                ->orderBy('filiere_nom')
                ->pluck('filiere_nom');

            foreach ($noms as $index => $nom) {
                $key = mb_strtolower(trim($nom), 'UTF-8');
                $cache[$key] = [
                    'label' => $nom, // nom complet exact, rien d'autre
                    'color' => $this->filiereColorPalette[$index % count($this->filiereColorPalette)],
                ];
            }
        }

        $key = mb_strtolower(trim($filiereNom ?? ''), 'UTF-8');
        return $cache[$key] ?? ['label' => $filiereNom ?: '-', 'color' => 'FFFFFF'];
    }

    private function e($text) {
        if (!$text) return '-';
        // Supprimer les caractères de contrôle non autorisés en XML (Sauf \t, \n, \r)
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        
        // Échapper < et > (Crucial pour XML)
        $clean = str_replace(['<', '>'], ['&lt;', '&gt;'], $clean);
        
        // Échapper les ampersands bare (&) sans double-échapper les entités existantes
        return preg_replace('/&(?!(?:amp|lt|gt|quot|apos|#\d+|#x[a-f\d]+);)/i', '&amp;', $clean);
    }

    public function downloadPlanningPdf()
    {
        $planning = Soutenance::with(['projet.encadrant', 'projet.etudiant', 'salle', 'creneau', 'jury1', 'jury2'])
            ->join('creneaux', 'soutenances.creneau_id', '=', 'creneaux.id')
            ->join('salles', 'soutenances.salle_id', '=', 'salles.id')
            ->orderBy('creneaux.date')
            ->orderBy('creneaux.heure_debut')
            ->orderBy('salles.nom')
            ->select('soutenances.*')
            ->get();
            
        $pdf = Pdf::loadView('pdf.planning', compact('planning'))
                  ->setPaper('a4', 'landscape');
        return $pdf->download('planning_soutenances.pdf');
    }

    public function downloadPlanningWord()
    {
        $planning = Soutenance::with(['projet.encadrant', 'projet.etudiant', 'salle', 'creneau', 'jury1', 'jury2'])
            ->join('creneaux', 'soutenances.creneau_id', '=', 'creneaux.id')
            ->join('salles', 'soutenances.salle_id', '=', 'salles.id')
            ->orderBy('creneaux.date')
            ->orderBy('creneaux.heure_debut')
            ->orderBy('salles.nom')
            ->select('soutenances.*')
            ->get();

        $anneeLibelle = \App\Models\AnneeUniversitaire::active()?->libelle ?? 'N/A';

        $phpWord = new PhpWord();
        $section = $phpWord->addSection(['orientation' => 'landscape', 'marginTop' => 400, 'marginBottom' => 400]);
        $section->addText('Année Universitaire ' . $anneeLibelle, ['bold' => true, 'size' => 14], ['alignment' => Jc::CENTER]);
        $section->addTextBreak(1);

        $table = $section->addTable(['borderSize' => 6, 'borderColor' => '000000', 'cellMargin' => 40]);
        $table->addRow(400);
        $hS = ['bold' => true, 'color' => 'FFFFFF', 'size' => 9];
        $hB = ['bgColor' => '000000', 'valign' => 'center'];
        
        $table->addCell(500, $hB)->addText('ID', $hS, ['alignment' => Jc::CENTER]);
        $table->addCell(2000, $hB)->addText('Encadrant', $hS, ['alignment' => Jc::CENTER]);
        $table->addCell(2000, $hB)->addText('Membre de jury 1', $hS, ['alignment' => Jc::CENTER]);
        $table->addCell(2000, $hB)->addText('Membre de jury 2', $hS, ['alignment' => Jc::CENTER]);
        $table->addCell(1200, $hB)->addText('Date', $hS, ['alignment' => Jc::CENTER]);
        $table->addCell(800, $hB)->addText('Heure', $hS, ['alignment' => Jc::CENTER]);
        $table->addCell(800, $hB)->addText('Salle', $hS, ['alignment' => Jc::CENTER]);
        $table->addCell(1800, $hB)->addText('Nom d\'étudiant', $hS, ['alignment' => Jc::CENTER]);
        $table->addCell(1800, $hB)->addText('Prénom d\'étudiant', $hS, ['alignment' => Jc::CENTER]);
        $table->addCell(2000, $hB)->addText('Filière', $hS, ['alignment' => Jc::CENTER]);

        foreach ($planning as $index => $s) {
            $table->addRow();
            $table->addCell(500)->addText($index + 1, [], ['alignment' => Jc::CENTER]);
            $table->addCell(2000, ['bgColor' => $this->getProfColor($s->projet->encadrant_id ?? 0)])->addText($this->e(strtoupper($s->projet->encadrant->nom ?? '') . ' ' . ($s->projet->encadrant->prenom ?? '')), ['bold' => true, 'size' => 8]);
            $table->addCell(2000, ['bgColor' => $this->getProfColor($s->jury1_id ?? 0)])->addText($this->e(strtoupper($s->jury1->nom ?? '') . ' ' . ($s->jury1->prenom ?? '')), ['bold' => true, 'size' => 8]);
            $table->addCell(2000, ['bgColor' => $this->getProfColor($s->jury2_id ?? 0)])->addText($this->e(strtoupper($s->jury2->nom ?? '') . ' ' . ($s->jury2->prenom ?? '')), ['bold' => true, 'size' => 8]);
            $table->addCell(1200, ['bgColor' => 'FFD966'])->addText($this->e($s->creneau->date ?? '-'), ['bold' => true], ['alignment' => Jc::CENTER]);
            $table->addCell(800, ['bgColor' => 'C6E0B4'])->addText($this->e($s->creneau->heure_debut ?? '-'), [], ['alignment' => Jc::CENTER]);
            $table->addCell(800)->addText($this->e($s->salle->nom ?? '-'), [], ['alignment' => Jc::CENTER]);
            $table->addCell(1800)->addText($this->e(strtoupper($s->projet->etudiant->nom ?? '-')), [], ['alignment' => Jc::CENTER]);
            $table->addCell(1800)->addText($this->e($s->projet->etudiant->prenom ?? '-'), [], ['alignment' => Jc::CENTER]);
            $style = $this->getFiliereStyle($s->projet->etudiant->filiere_nom ?? '');
            $table->addCell(2000, ['bgColor' => $style['color']])->addText($this->e($style['label']), ['size' => 7], ['alignment' => Jc::CENTER]);
        }
        return $this->saveAndDownloadWord($phpWord, 'planning_soutenances.docx');
    }
    public function downloadPVPdf($id)
    {
        $student = Etudiant::with(['projet.encadrant', 'projet.soutenance.jury1', 'projet.soutenance.jury2', 'projet.soutenance.creneau', 'groupe'])
            ->findOrFail($id);
            
        $pdf = Pdf::loadView('pdf.pv', compact('student'))
                  ->setPaper('a4', 'portrait');
        return $pdf->download('PV_' . strtoupper($student->nom) . '_' . $student->prenom . '.pdf');
    }

    public function downloadPVWord($id)
    {
        try {
            $student = Etudiant::with(['projet.encadrant', 'projet.soutenance.jury1', 'projet.soutenance.jury2', 'projet.soutenance.creneau', 'groupe'])
                ->findOrFail($id);

            $phpWord = new PhpWord();
            // Paramètres de page plus larges pour le PV
            $section = $phpWord->addSection([
                'marginTop' => 500, 
                'marginBottom' => 500, 
                'marginLeft' => 600, 
                'marginRight' => 600
            ]);

            // Header avec logos
            $header = $section->addHeader();
            $headerTable = $header->addTable([
                'borderSize'  => 0,
                'borderColor' => 'FFFFFF',
                'cellMargin'  => 0,
                'width'       => 9000,
            ]);
            $headerTable->addRow(700);

            // Logo gauche — UAE
            $cellLeft = $headerTable->addCell(1500, ['valign' => 'center']);
            $logoUAE = public_path('images/logo_uae.png');
            if (file_exists($logoUAE)) {
                $cellLeft->addImage($logoUAE, [
                    'width'     => 55,
                    'height'    => 66,
                    'alignment' => \PhpOffice\PhpWord\SimpleType\Jc::LEFT,
                ]);
            }

            // Texte central
            $cellCenter = $headerTable->addCell(6000, ['valign' => 'center']);
            $cellCenter->addText(
                'UNIVERSITE ABDELMALEK ESSAADI',
                ['bold' => true, 'size' => 11],
                ['alignment' => \PhpOffice\PhpWord\SimpleType\Jc::CENTER]
            );
            $cellCenter->addText(
                "Ecole Nationale des Sciences Appliquées d'Al-Hoceima - Maroc",
                ['bold' => true, 'size' => 10, 'color' => '1a4d8c'],
                ['alignment' => \PhpOffice\PhpWord\SimpleType\Jc::CENTER]
            );
            $cellCenter->addText(
                'Département de Mathématiques et Informatique',
                ['size' => 9],
                ['alignment' => \PhpOffice\PhpWord\SimpleType\Jc::CENTER]
            );

            // Logo droite — ENSAH
            $cellRight = $headerTable->addCell(1500, ['valign' => 'center']);
            $logoENSAH = public_path('images/logo_ensah.png');
            if (file_exists($logoENSAH)) {
                $cellRight->addImage($logoENSAH, [
                    'width'     => 55,
                    'height'    => 51,
                    'alignment' => \PhpOffice\PhpWord\SimpleType\Jc::RIGHT,
                ]);
            }

            // Styles
            $anneeLibelle = \App\Models\AnneeUniversitaire::active()?->libelle ?? 'N/A';
            $mainTitleStyle = ['bold' => true, 'size' => 18, 'underline' => 'single'];

            $section->addText('Fiche d\'évaluation du Projet de Fin d\'Étude', $mainTitleStyle, ['alignment' => Jc::CENTER]);
            $section->addText('Année Universitaire : ' . $anneeLibelle, ['size' => 11], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(1);

            // Info Section
            $fontLabel = ['bold' => true, 'size' => 11];
            $fontValue = ['size' => 11];
            
            $textRun = $section->addTextRun();
            $textRun->addText('Nom ', $fontLabel);
            $textRun->addText('&amp;', $fontLabel);
            $textRun->addText(' Prénom de l\'élève ingénieur : ', $fontLabel);
            $textRun->addText($this->e($student->nom . ' ' . $student->prenom), $fontValue);
            $section->addTextBreak(1);

            $textRun = $section->addTextRun();
            $textRun->addText('Filière : ', $fontLabel);
            $textRun->addText($this->e($student->groupe->nom ?? $student->filiere_nom ?? '....................'), $fontValue);
            $section->addTextBreak(1);

            $textRun = $section->addTextRun();
            $textRun->addText('L\'encadrant (e) interne : ', $fontLabel);
            $textRun->addText('Pr. ' . $this->e(($student->projet->encadrant->nom ?? '') . ' ' . ($student->projet->encadrant->prenom ?? '')), $fontValue);
            $section->addTextBreak(1);

            $section->addText('Membres du jury :', $fontLabel);
            $section->addText('    - Pr. ' . $this->e(($student->projet->encadrant->nom ?? '') . ' ' . ($student->projet->encadrant->prenom ?? '')) . ' (Président)', $fontValue);
            $section->addText('    - Pr. ' . $this->e(($student->projet->soutenance->jury1->nom ?? '') . ' ' . ($student->projet->soutenance->jury1->prenom ?? '')) . ' (Rapporteur)', $fontValue);
            $section->addText('    - Pr. ' . $this->e(($student->projet->soutenance->jury2->nom ?? '') . ' ' . ($student->projet->soutenance->jury2->prenom ?? '')) . ' (Rapporteur)', $fontValue);
            $section->addTextBreak(1);

            // Notation Table
            $table = $section->addTable(['borderSize' => 6, 'borderColor' => '000000', 'cellMargin' => 80]);
            $table->addRow();
            $table->addCell(6000, ['bgColor' => 'F2F2F2', 'valign' => 'center'])->addText('Composantes', ['bold' => true], ['alignment' => Jc::CENTER]);
            $table->addCell(3000, ['bgColor' => 'F2F2F2', 'valign' => 'center'])->addText('Note ( / 20)', ['bold' => true], ['alignment' => Jc::CENTER]);
            
            $table->addRow(400);
            $table->addCell(6000)->addText('Note du Contenu (C)');
            $table->addCell(3000)->addText('........ / 20', [], ['alignment' => Jc::CENTER]);
            
            $table->addRow(400);
            $table->addCell(6000)->addText('Note du Mémoire (M)');
            $table->addCell(3000)->addText('........ / 20', [], ['alignment' => Jc::CENTER]);
            
            $table->addRow(400);
            $table->addCell(6000)->addText('Note de la Soutenance (S)');
            $table->addCell(3000)->addText('........ / 20', [], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(1);

            // Formula
            $section->addText('MOYENNE GÉNÉRALE = (C * 0.5) + (M * 0.2) + (S * 0.3) = ........ / 20', ['bold' => true, 'size' => 11], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(1);

            $section->addText('Fait à Al Hoceima, le ....................', ['size' => 11], ['alignment' => Jc::RIGHT]);
            $section->addTextBreak(1);

            // Signatures
            $sigTable = $section->addTable();
            $sigTable->addRow();
            $sigTable->addCell(3000)->addText('Signature de l\'encadrant', ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER]);
            $sigTable->addCell(3000)->addText('Signature Jury 1', ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER]);
            $sigTable->addCell(3000)->addText('Signature Jury 2', ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER]);
            
            $sigTable->addRow(800); // Espace pour signatures
            $sigTable->addCell(3000);
            $sigTable->addCell(3000);
            $sigTable->addCell(3000);

            return $this->saveAndDownloadWord($phpWord, 'PV_' . strtoupper($student->nom) . '_' . $student->prenom . '.docx');
        } catch (\Exception $e) {
            return response()->json(['error' => 'Erreur lors de la génération du PV Word : ' . $e->getMessage()], 500);
        }
    }

    public function downloadAffectationsPdf()
    {
        $encadrants = Encadrant::with(['encadrements.etudiant'])
            ->whereHas('encadrements')
            ->orderBy('nom')
            ->get();

        // Légende dynamique : construit depuis students.filiere_nom (valeurs réelles)
        $filieresPresentes = Etudiant::select('filiere_nom')
            ->whereNotNull('filiere_nom')
            ->where('filiere_nom', '!=', '')
            ->distinct()
            ->orderBy('filiere_nom')
            ->pluck('filiere_nom');

        $filiereStyles = [];
        foreach ($filieresPresentes as $nom) {
            $filiereStyles[$nom] = $this->getFiliereStyle($nom);
        }

        $pdf = Pdf::loadView('pdf.affectations', compact('encadrants', 'filiereStyles'))
                  ->setPaper('a4', 'landscape');
        return $pdf->download('affectations_encadrants.pdf');
    }

    public function downloadAffectationsWord()
    {
        $encadrants = Encadrant::with(['encadrements.etudiant'])
            ->whereHas('encadrements')
            ->orderBy('nom')
            ->get();

        $anneeLibelle = \App\Models\AnneeUniversitaire::active()?->libelle ?? 'N/A';

        $phpWord = new PhpWord();
        $section = $phpWord->addSection(['orientation' => 'landscape', 'marginTop' => 400, 'marginBottom' => 400, 'marginLeft' => 400, 'marginRight' => 400]);

        // Titre Encadré
        $titleTable = $section->addTable(['alignment' => Jc::CENTER]);
        $titleTable->addRow();
        $cell = $titleTable->addCell(9000, ['borderSize' => 12, 'borderColor' => '000000']);
        $cell->addText('Ecole Nationale des Sciences Appliquées - Al Hoceima', ['bold' => true, 'size' => 12], ['alignment' => Jc::CENTER]);
        $cell->addText('Département Mathématiques et Informatique', ['bold' => true, 'size' => 11], ['alignment' => Jc::CENTER]);
        $cell->addText('Affectation des encadrants de Projet de Fin d\'Etude', ['size' => 10], ['alignment' => Jc::CENTER]);
        $cell->addText('Année Universitaire ' . $anneeLibelle, ['size' => 10], ['alignment' => Jc::CENTER]);
        $section->addTextBreak(1);

        // Légende dynamique : lue depuis students.filiere_nom (valeurs réelles importées)
        $filieresPresentes = Etudiant::select('filiere_nom')
            ->whereNotNull('filiere_nom')
            ->where('filiere_nom', '!=', '')
            ->distinct()
            ->orderBy('filiere_nom')
            ->pluck('filiere_nom');

        $legendTable = $section->addTable(['alignment' => Jc::CENTER]);
        $legendTable->addRow();
        $first = true;
        foreach ($filieresPresentes as $nom) {
            if (!$first) {
                $legendTable->addCell(300); // Séparateur visuel
            }
            $style = $this->getFiliereStyle($nom);
            $legendTable->addCell(3000, ['bgColor' => $style['color'], 'borderSize' => 6])
                        ->addText($this->e($style['label']), ['size' => 8], ['alignment' => Jc::CENTER]);
            $first = false;
        }
        $section->addTextBreak(1);

        // Table d'affectation
        $table = $section->addTable(['borderSize' => 6, 'borderColor' => '000000', 'cellMargin' => 40]);
        
        // Header 1
        $table->addRow(400);
        $hB1 = ['bgColor' => '00B0F0', 'valign' => 'center']; // Bleu clair comme image
        $hB2 = ['bgColor' => '00B0F0', 'valign' => 'center'];
        
        $table->addCell(3000, array_merge($hB1, ['gridSpan' => 2]))->addText('Encadrant', ['bold' => true, 'color' => '000000'], ['alignment' => Jc::CENTER]);
        $table->addCell(12000, array_merge($hB2, ['gridSpan' => 8]))->addText('Etudiants encadrés', ['bold' => true, 'color' => '000000'], ['alignment' => Jc::CENTER]);

        // Header 2
        $table->addRow(300);
        $hS = ['bold' => true, 'size' => 8];
        $hB = ['bgColor' => 'FFFFFF', 'valign' => 'center'];
        
        $table->addCell(1500, $hB)->addText('Nom', $hS, ['alignment' => Jc::CENTER]);
        $table->addCell(1500, $hB)->addText('Prénom', $hS, ['alignment' => Jc::CENTER]);
        for ($i = 1; $i <= 4; $i++) {
            $table->addCell(3000, array_merge($hB, ['gridSpan' => 2]))->addText("Etudiant $i", $hS, ['alignment' => Jc::CENTER]);
        }

        // Header 3 (Nom/Prénom pour chaque étudiant)
        $table->addRow(200);
        $table->addCell(1500, ['vMerge' => 'restart']); // Empty for supervisor nom
        $table->addCell(1500, ['vMerge' => 'restart']); // Empty for supervisor prénom
        for ($i = 1; $i <= 4; $i++) {
            $table->addCell(1500)->addText('Nom', ['size' => 7, 'italic' => true], ['alignment' => Jc::CENTER]);
            $table->addCell(1500)->addText('Prénom', ['size' => 7, 'italic' => true], ['alignment' => Jc::CENTER]);
        }

        foreach ($encadrants as $enc) {
            $table->addRow();
            $table->addCell(1500)->addText($this->e(strtoupper($enc->nom)), ['bold' => true, 'size' => 8]);
            $table->addCell(1500)->addText($this->e($enc->prenom), ['size' => 8]);

            $students = $enc->encadrements;
            for ($i = 0; $i < 4; $i++) {
                $etd = $students[$i]->etudiant ?? null;
                if ($etd) {
                    $style = $this->getFiliereStyle($etd->filiere_nom ?? '');
                    $table->addCell(1500, ['bgColor' => $style['color']])->addText($this->e(strtoupper($etd->nom)), ['size' => 7]);
                    $table->addCell(1500, ['bgColor' => $style['color']])->addText($this->e($etd->prenom), ['size' => 7]);
                } else {
                    $table->addCell(1500)->addText('');
                    $table->addCell(1500)->addText('');
                }
            }
        }
        
        return $this->saveAndDownloadWord($phpWord, 'affectations_encadrants.docx');
    }

    public function downloadAllPVsZip()
    {
        try {
            $encadrants = Encadrant::with([
                'encadrements.etudiant.projet.soutenance.jury1',
                'encadrements.etudiant.projet.soutenance.jury2',
                'encadrements.etudiant.projet.soutenance.creneau',
                'encadrements.etudiant.groupe',
            ])->whereHas('encadrements')->orderBy('nom')->get();

            $zipFileName = 'PVs_par_Encadrant.zip';
            $zipPath = sys_get_temp_dir() . '/' . $zipFileName;

            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                return response()->json(['error' => 'Impossible de créer le fichier ZIP.'], 500);
            }

            $anneeLibelle = \App\Models\AnneeUniversitaire::active()?->libelle ?? 'N/A';

            foreach ($encadrants as $enc) {
                // Nom du dossier = Nom Prénom de l'encadrant, caractères sûrs
                $folderName = preg_replace('/[^A-Za-z0-9\-_ ]/', '', strtoupper($enc->nom) . ' ' . $enc->prenom);
                $folderName = trim($folderName);
                if (!$folderName) $folderName = 'Encadrant_' . $enc->id;

                foreach ($enc->encadrements as $projet) {
                    $student = $projet->etudiant ?? null;
                    if (!$student) continue;

                    // Générer le Word PV en mémoire
                    $phpWord = new PhpWord();
                    $section = $phpWord->addSection([
                        'marginTop' => 500,
                        'marginBottom' => 500,
                        'marginLeft' => 600,
                        'marginRight' => 600,
                    ]);

                    $titleStyle = ['bold' => true, 'size' => 12];
                    $mainTitleStyle = ['bold' => true, 'size' => 18, 'underline' => 'single'];

                    $section->addText('Université Abdelmalek Essaadi', $titleStyle, ['alignment' => Jc::CENTER]);
                    $section->addText('École Nationale des Sciences Appliquées - Al Hoceima', ['bold' => true, 'size' => 11, 'color' => '1a4d8c'], ['alignment' => Jc::CENTER]);
                    $section->addText('Département de Mathématiques et Informatique', ['bold' => true, 'size' => 11, 'color' => '1a4d8c'], ['alignment' => Jc::CENTER]);
                    $section->addTextBreak(1);
                    $section->addText('Fiche d\'évaluation du Projet de Fin d\'Étude', $mainTitleStyle, ['alignment' => Jc::CENTER]);
                    $section->addText('Année Universitaire : ' . $anneeLibelle, ['size' => 11], ['alignment' => Jc::CENTER]);
                    $section->addTextBreak(1);

                    $fontLabel = ['bold' => true, 'size' => 11];
                    $fontValue = ['size' => 11];

                    $textRun = $section->addTextRun();
// ✅ APRÈS — utiliser &amp; comme dans downloadPVWord()
                    $textRun->addText('Nom &amp; Prénom de l\'élève ingénieur : ', $fontLabel);                    $textRun->addText($this->e($student->nom . ' ' . $student->prenom), $fontValue);
                    $section->addTextBreak(1);

                    $textRun = $section->addTextRun();
                    $textRun->addText('Filière : ', $fontLabel);
                    $textRun->addText($this->e($student->groupe->nom ?? $student->filiere_nom ?? '....................'), $fontValue);
                    $section->addTextBreak(1);

                    $textRun = $section->addTextRun();
                    $textRun->addText('L\'encadrant (e) interne : ', $fontLabel);
                    $textRun->addText('Pr. ' . $this->e(($enc->nom ?? '') . ' ' . ($enc->prenom ?? '')), $fontValue);
                    $section->addTextBreak(1);

                    $soutenance = $student->projet->soutenance ?? null;
                    $section->addText('Membres du jury :', $fontLabel);
                    $section->addText('    - Pr. ' . $this->e(($enc->nom ?? '') . ' ' . ($enc->prenom ?? '')) . ' (Président)', $fontValue);
                    $section->addText('    - Pr. ' . $this->e(($soutenance->jury1->nom ?? '') . ' ' . ($soutenance->jury1->prenom ?? '')) . ' (Rapporteur)', $fontValue);
                    $section->addText('    - Pr. ' . $this->e(($soutenance->jury2->nom ?? '') . ' ' . ($soutenance->jury2->prenom ?? '')) . ' (Rapporteur)', $fontValue);
                    $section->addTextBreak(1);

                    $table = $section->addTable(['borderSize' => 6, 'borderColor' => '000000', 'cellMargin' => 80]);
                    $table->addRow();
                    $table->addCell(6000, ['bgColor' => 'F2F2F2'])->addText('Composantes', ['bold' => true], ['alignment' => Jc::CENTER]);
                    $table->addCell(3000, ['bgColor' => 'F2F2F2'])->addText('Note ( / 20)', ['bold' => true], ['alignment' => Jc::CENTER]);
                    $table->addRow(400);
                    $table->addCell(6000)->addText('Note du Contenu (C)');
                    $table->addCell(3000)->addText('........ / 20', [], ['alignment' => Jc::CENTER]);
                    $table->addRow(400);
                    $table->addCell(6000)->addText('Note du Mémoire (M)');
                    $table->addCell(3000)->addText('........ / 20', [], ['alignment' => Jc::CENTER]);
                    $table->addRow(400);
                    $table->addCell(6000)->addText('Note de la Soutenance (S)');
                    $table->addCell(3000)->addText('........ / 20', [], ['alignment' => Jc::CENTER]);
                    $section->addTextBreak(1);

                    $section->addText('MOYENNE GÉNÉRALE = (C * 0.5) + (M * 0.2) + (S * 0.3) = ........ / 20', ['bold' => true, 'size' => 11], ['alignment' => Jc::CENTER]);
                    $section->addTextBreak(1);
                    $section->addText('Fait à Al Hoceima, le ....................', ['size' => 11], ['alignment' => Jc::RIGHT]);
                    $section->addTextBreak(1);

                    $sigTable = $section->addTable();
                    $sigTable->addRow();
                    $sigTable->addCell(3000)->addText('Signature de l\'encadrant', ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER]);
                    $sigTable->addCell(3000)->addText('Signature Jury 1', ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER]);
                    $sigTable->addCell(3000)->addText('Signature Jury 2', ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER]);
                    $sigTable->addRow(800);
                    $sigTable->addCell(3000);
                    $sigTable->addCell(3000);
                    $sigTable->addCell(3000);

                    // Sauvegarder en mémoire
                    $tmpFile = tempnam(sys_get_temp_dir(), 'pv_');
                    $writer = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007');
                    $writer->save($tmpFile);

                    $pvFileName = 'PV_' . preg_replace('/[^A-Za-z0-9\-_]/', '_', strtoupper($student->nom) . '_' . $student->prenom) . '.docx';
                    $zip->addFile($tmpFile, $folderName . '/' . $pvFileName);
                }
            }

            $zip->close();

            return response()->download($zipPath, $zipFileName, [
                'Content-Type' => 'application/zip',
                'Access-Control-Expose-Headers' => 'Content-Disposition',
            ])->deleteFileAfterSend(true);

        } catch (\Exception $e) {
            return response()->json(['error' => 'Erreur ZIP : ' . $e->getMessage()], 500);
        }
    }

    private function saveAndDownloadWord($phpWord, $filename) { return new StreamedResponse(function() use ($phpWord) { if (ob_get_level()) ob_end_clean(); $objWriter = WordIOFactory::createWriter($phpWord, 'Word2007'); $objWriter->save('php://output'); }, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Content-Disposition' => 'attachment; filename="' . $filename . '"', 'Cache-Control' => 'max-age=0', 'Access-Control-Expose-Headers' => 'Content-Disposition']); }
}
