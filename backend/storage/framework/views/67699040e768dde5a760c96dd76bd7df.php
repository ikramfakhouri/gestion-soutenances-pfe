<!DOCTYPE html>
<html>
<head>
    <title>Planning des Soutenances PFE - ENSAH</title>
    <style>
        @page { margin: 0.5cm; size: landscape; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #000; margin: 0; padding: 0; }
        .header { text-align: center; margin-bottom: 15px; }
        .univ-title { font-size: 14px; font-weight: bold; margin-bottom: 5px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #000; padding: 4px 2px; text-align: center; word-wrap: break-word; vertical-align: middle; }
        th { background-color: #000; color: #fff; font-weight: bold; font-size: 10px; height: 30px; }
        .id-col { width: 25px; }
        .date-cell { background-color: #FFD966; font-weight: bold; }
        .time-cell { background-color: #C6E0B4; }
        .prof-cell { font-weight: bold; font-size: 8.5px; }
    </style>
</head>
<body>
    <?php
        $profColors = ['#FFD1DC','#B2E2F2','#C1E1C1','#FDFD96','#FFB347',
                       '#B39EB5','#FF6961','#77DD77','#AEC6CF','#F49AC2',
                       '#CB99C9','#FFD1BA'];
        $getProfColor = function($id) use ($profColors) {
            return $profColors[$id % count($profColors)];
        };

        // Palette de couleurs pour les filières (par ordre alphabétique)
        $filiereColorPalette = ['#F8CBAD','#E2EFDA','#9BC2E6','#FFE699',
                                '#D9D9D9','#FCE4D6','#DDEBF7','#EAF4E7'];

        // Lire les filières réelles depuis les étudiants (pas de codes hardcodés)
        $filiereCache = [];
        $noms = \App\Models\Etudiant::select('filiere_nom')
            ->whereNotNull('filiere_nom')
            ->where('filiere_nom', '!=', '')
            ->distinct()
            ->orderBy('filiere_nom')
            ->pluck('filiere_nom');

        foreach ($noms as $i => $nom) {
            $key = mb_strtolower(trim($nom), 'UTF-8');
            $filiereCache[$key] = [
                'label' => $nom,
                'color' => $filiereColorPalette[$i % count($filiereColorPalette)],
            ];
        }

        $getFiliereStyle = function($filiereNom) use ($filiereCache) {
            $key = mb_strtolower(trim($filiereNom ?? ''), 'UTF-8');
            return $filiereCache[$key] ?? ['label' => ($filiereNom ?: '-'), 'color' => '#FFFFFF'];
        };
    ?>

    <div class="header">
        <div class="univ-title">Année Universitaire <?php echo e(\App\Models\AnneeUniversitaire::active()?->libelle ?? 'N/A'); ?></div>
    </div>

    <table>
        <thead>
            <tr>
                <th class="id-col">ID</th>
                <th>Encadrant</th>
                <th>Membre de jury 1</th>
                <th>Membre de jury 2</th>
                <th style="width: 70px;">Date</th>
                <th style="width: 50px;">Heure</th>
                <th style="width: 50px;">Salle</th>
                <th>Nom d'étudiant</th>
                <th>Prénom d'étudiant</th>
                <th style="width: 120px;">Filière</th>
            </tr>
        </thead>
        <tbody>
            <?php $__currentLoopData = $planning; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $s): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php
                $etd = $s->projet->etudiant;
                $style = $getFiliereStyle($etd->filiere_nom ?? '');
                $enc = $s->projet->encadrant;
            ?>
            <tr>
                <td><?php echo e($index + 1); ?></td>
                <td class="prof-cell" style="background-color: <?php echo e($getProfColor($s->projet->encadrant_id ?? 0)); ?>">
                    <?php echo e(strtoupper($enc->nom ?? '-')); ?> <?php echo e($enc->prenom ?? ''); ?>

                </td>
                <td class="prof-cell" style="background-color: <?php echo e($getProfColor($s->jury1_id ?? 0)); ?>">
                    <?php echo e(strtoupper($s->jury1->nom ?? '-')); ?> <?php echo e($s->jury1->prenom ?? ''); ?>

                </td>
                <td class="prof-cell" style="background-color: <?php echo e($getProfColor($s->jury2_id ?? 0)); ?>">
                    <?php echo e(strtoupper($s->jury2->nom ?? '-')); ?> <?php echo e($s->jury2->prenom ?? ''); ?>

                </td>
                <td class="date-cell"><?php echo e($s->creneau->date ?? '-'); ?></td>
                <td class="time-cell"><?php echo e($s->creneau->heure_debut ?? '-'); ?></td>
                <td><?php echo e($s->salle->nom ?? '-'); ?></td>
                <td><?php echo e(strtoupper($etd->nom ?? '-')); ?></td>
                <td><?php echo e($etd->prenom ?? '-'); ?></td>
                <td style="background-color: <?php echo e($style['color']); ?>; font-size: 7px;">
                    <?php echo e($style['label']); ?>

                </td>
            </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </tbody>
    </table>
</body>
</html>
<?php /**PATH C:\Users\B-Info\Documents\TDIA1\S2\DW\integrated_pfe_final\backend\resources\views/pdf/planning.blade.php ENDPATH**/ ?>