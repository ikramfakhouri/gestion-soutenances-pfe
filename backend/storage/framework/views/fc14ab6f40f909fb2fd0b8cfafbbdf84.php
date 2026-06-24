<!DOCTYPE html>
<html>
<head>
    <title>Convocation Soutenance</title>
</head>
<body>
    <h1>Convocation à votre soutenance</h1>
    <p>Bonjour,</p>
    <p>Votre soutenance pour le projet <strong><?php echo e($soutenance->projet->titre); ?></strong> est prévue le :</p>
    <ul>
        <li><strong>Date :</strong> <?php echo e($soutenance->creneau->date); ?></li>
        <li><strong>Heure :</strong> <?php echo e($soutenance->creneau->heure_debut); ?></li>
        <li><strong>Salle :</strong> <?php echo e($soutenance->salle->nom); ?> (Bloc <?php echo e($soutenance->salle->bloc); ?>)</li>
    </ul>
    <p>Merci d'être présent 15 minutes à l'avance.</p>
    <p>Cordialement,<br>L'administration ENSAH</p>
</body>
</html>
<?php /**PATH C:\Users\B-Info\AppData\Local\Packages\5319275A.WhatsAppDesktop_cv1g1gvanyjgm\LocalState\sessions\5E2848698CD4A2348B69CB69555C4B6A0E8A0EC4\transfers\2026-20\integrated_pfe\integrated_pfe\backend\resources\views/emails/convocation.blade.php ENDPATH**/ ?>