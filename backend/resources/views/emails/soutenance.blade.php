<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body { font-family: Arial, sans-serif; background: #f4f4f4; }
    .container { max-width: 600px; margin: 30px auto; background: white; border-radius: 10px; overflow: hidden; }
    .header { background: #2c3e50; color: white; padding: 30px; text-align: center; }
    .header h1 { margin: 0; font-size: 24px; }
    .body { padding: 30px; color: #333; }
    .info-box { background: #f8f9fa; border-left: 4px solid #3498db; padding: 15px; margin: 20px 0; border-radius: 5px; }
    .info-box p { margin: 8px 0; }
    .footer { background: #2c3e50; color: #aaa; text-align: center; padding: 15px; font-size: 12px; }
  </style>
</head>
<body>
  <div class="container">

    <div class="header">
      <h1>🎓 Convocation Soutenance PFE</h1>
      <p>École Nationale des Sciences Appliquées d'Al Hoceima</p>
    </div>

    <div class="body">
      <p>Bonjour <strong>{{ $etudiantNom }}</strong>,</p>
      <p>Nous vous informons que votre soutenance de PFE est planifiée comme suit :</p>

      <div class="info-box">
        <p>👤 <strong>Étudiant :</strong> {{ $etudiantNom }}</p>
        <p>👨‍🏫 <strong>Encadrant :</strong> {{ $encadrantNom }}</p>
        <p>🏛️ <strong>Salle :</strong> {{ $salle }}</p>
        <p>📅 <strong>Date :</strong> {{ $date }}</p>
        <p>🕐 <strong>Heure :</strong> {{ $heure }}</p>
      </div>

      <p>Veuillez vous présenter <strong>15 minutes avant</strong> l'heure prévue.</p>
      <p>Bonne chance ! 💪</p>
    </div>

    <div class="footer">
      <p>ENSAH — Système de Gestion des Soutenances PFE</p>
    </div>

  </div>
</body>
</html> 
