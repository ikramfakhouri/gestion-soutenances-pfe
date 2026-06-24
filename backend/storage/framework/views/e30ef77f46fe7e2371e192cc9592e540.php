<!DOCTYPE html>
<html>
<head>
    <title>Affectations des Encadrants PFE</title>
    <style>
        @page { margin: 0.5cm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #333; }
        
        .header-box { 
            border: 2px solid #000; 
            padding: 10px; 
            text-align: center; 
            width: 70%; 
            margin: 0 auto 20px auto; 
        }
        .header-box h1 { font-size: 16px; margin: 0; }
        .header-box h2 { font-size: 14px; margin: 5px 0; }
        
        .legend { text-align: center; margin-bottom: 20px; }
        .legend-item { display: inline-block; margin: 0 15px; padding: 5px 15px; border: 1px solid #000; font-size: 11px; }
        
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #000; padding: 4px; text-align: center; }
        
        .bg-blue-header { background-color: #00B0F0; font-weight: bold; }
        .sub-header { font-size: 9px; font-weight: bold; background-color: #f2f2f2; }
        .sub-header-italic { font-size: 8px; font-style: italic; background-color: #ffffff; }
        
        .encadrant-nom { font-weight: bold; text-align: left; }
        .student-nom { font-weight: bold; }
        
        .footer { position: fixed; bottom: 0; width: 100%; text-align: center; font-size: 8px; color: #999; }
    </style>
</head>
<body>
    <div class="header-box">
        <h1>Ecole Nationale des Sciences Appliquées - Al Hoceima</h1>
        <h2>Département Mathématiques et Informatique</h2>
        <div>Affectation des encadrants de Projet de Fin d'Etude</div>
        <div>Année Universitaire 2024/2025</div>
    </div>

    <div class="legend">
        <span class="legend-item" style="background-color: #<?php echo e($filiereStyles['ID']['color']); ?>">Filière ID</span>
        <span class="legend-item" style="background-color: #<?php echo e($filiereStyles['GI']['color']); ?>">Filière GI</span>
        <span class="legend-item" style="background-color: #<?php echo e($filiereStyles['TDIA']['color']); ?>">Filière TDIA</span>
    </div>

    <table>
        <thead>
            <tr>
                <th colspan="2" class="bg-blue-header">Encadrant</th>
                <th colspan="8" class="bg-blue-header">Etudiants encadrés</th>
            </tr>
            <tr class="sub-header">
                <th style="width: 10%">Nom</th>
                <th style="width: 10%">Prénom</th>
                <?php for($i = 1; $i <= 4; $i++): ?>
                    <th colspan="2" style="width: 20%">Etudiant <?php echo e($i); ?></th>
                <?php endfor; ?>
            </tr>
            <tr class="sub-header-italic">
                <th></th>
                <th></th>
                <?php for($i = 1; $i <= 4; $i++): ?>
                    <th>Nom</th>
                    <th>Prénom</th>
                <?php endfor; ?>
            </tr>
        </thead>
        <tbody>
            <?php $__currentLoopData = $encadrants; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $enc): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <tr>
                <td class="encadrant-nom"><?php echo e(strtoupper($enc->nom)); ?></td>
                <td style="text-align: left"><?php echo e($enc->prenom); ?></td>
                
                <?php $students = $enc->encadrements; ?>
                <?php for($i = 0; $i < 4; $i++): ?>
                    <?php $etd = isset($students[$i]) ? $students[$i]->etudiant : null; ?>
                    <?php if($etd): ?>
                        <?php 
                            $fName = mb_strtolower($etd->filiere_nom ?? '', 'UTF-8');
                            $color = 'ffffff';
                            if (str_contains($fName, 'digitale') || str_contains($fName, 'tdia')) $color = $filiereStyles['TDIA']['color'];
                            elseif (str_contains($fName, 'donn') || str_contains($fName, 'data') || str_contains($fName, 'id')) $color = $filiereStyles['ID']['color'];
                            elseif (str_contains($fName, 'informatique') || str_contains($fName, 'genie') || str_contains($fName, ' gi ')) $color = $filiereStyles['GI']['color'];
                        ?>
                        <td class="student-nom" style="background-color: #<?php echo e($color); ?>"><?php echo e(strtoupper($etd->nom)); ?></td>
                        <td style="background-color: #<?php echo e($color); ?>"><?php echo e($etd->prenom); ?></td>
                    <?php else: ?>
                        <td></td>
                        <td></td>
                    <?php endif; ?>
                <?php endfor; ?>
            </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </tbody>
    </table>

    <div class="footer">
        Document généré automatiquement le <?php echo e(date('d/m/Y H:i')); ?>

    </div>
</body>
</html>
<?php /**PATH C:\Users\B-Info\AppData\Local\Packages\5319275A.WhatsAppDesktop_cv1g1gvanyjgm\LocalState\sessions\5E2848698CD4A2348B69CB69555C4B6A0E8A0EC4\transfers\2026-20\integrated_pfe\integrated_pfe\backend\resources\views/pdf/affectations.blade.php ENDPATH**/ ?>