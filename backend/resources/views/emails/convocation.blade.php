<!DOCTYPE html>
<html>
<head>
    <title>Convocation Soutenance</title>
</head>
<body>
    <h1>Convocation à votre soutenance</h1>
    <p>Bonjour,</p>
    <p>Votre soutenance pour le projet <strong>{{ $soutenance->projet->titre }}</strong> est prévue le :</p>
    <ul>
        <li><strong>Date :</strong> {{ $soutenance->creneau->date }}</li>
        <li><strong>Heure :</strong> {{ $soutenance->creneau->heure_debut }}</li>
        <li><strong>Salle :</strong> {{ $soutenance->salle->nom }} (Bloc {{ $soutenance->salle->bloc }})</li>
    </ul>
    <p>Merci d'être présent 15 minutes à l'avance.</p>
    <p>Cordialement,<br>L'administration ENSAH</p>
</body>
</html>
