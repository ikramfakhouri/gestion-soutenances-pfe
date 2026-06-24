<!DOCTYPE html>
<html>
<head>
    <title>PV de Soutenance - {{ $student->nom }}</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; padding: 40px; color: #333; line-height: 1.6; }
        .logo-container { position: absolute; top: 20px; right: 20px; }
        .logo-ensah { width: 80px; }
        .univ-logo { position: absolute; top: 20px; left: 20px; width: 80px; }
        
        .header { text-align: center; margin-top: 50px; margin-bottom: 40px; }
        .univ-name { font-size: 14px; font-weight: bold; text-transform: uppercase; }
        .dept-name { font-size: 16px; font-weight: bold; color: #1a4d8c; margin: 10px 0; }
        .pv-title { font-size: 22px; font-weight: 800; text-decoration: underline; margin: 20px 0; }
        
        .info-grid { width: 100%; margin-bottom: 30px; }
        .info-row { margin-bottom: 15px; font-size: 15px; }
        .label { font-weight: bold; min-width: 200px; display: inline-block; }
        .dots { border-bottom: 1px dotted #888; display: inline-block; flex-grow: 1; min-width: 300px; padding-left: 10px; }
        
        .filiere-selection { margin: 20px 0; }
        .checkbox { display: inline-block; width: 15px; height: 15px; border: 1px solid #000; margin-right: 5px; vertical-align: middle; }
        .checkbox.checked { background-color: #000; }
        
        .notation-table { width: 100%; border-collapse: collapse; margin-top: 30px; }
        .notation-table th, .notation-table td { border: 1px solid #000; padding: 12px; text-align: center; }
        .notation-table th { background-color: #f2f2f2; }
        
        .formula-box { background-color: #e9ecef; padding: 15px; border: 1px solid #ccc; margin-top: 20px; font-weight: bold; }
        
        .footer { margin-top: 60px; width: 100%; }
        .sig-col { width: 33%; text-align: center; float: left; font-size: 13px; }
        .sig-space { height: 80px; }
    </style>
</head>
<body>
    <img src="https://www.ensah.ma/templates/ensah/images/logo.png" class="logo-ensah logo-container">
    
    <div class="header">
        <div class="univ-name">Université Abdelmalek Essaadi</div>
        <div class="dept-name">École Nationale des Sciences Appliquées - Al Hoceima<br>Département de Mathématiques et Informatique</div>
        <div class="pv-title">Fiche d'évaluation du Projet de Fin d'Étude</div>
        <div class="year">Année Universitaire : {{ \App\Models\AnneeUniversitaire::active()?->libelle ?? 'N/A' }}</div>
    </div>

    <div class="info-grid">
        <div class="info-row">
            <span class="label">Nom & Prénom de l'élève ingénieur :</span>
            <span class="dots">{{ $student->nom }} {{ $student->prenom }}</span>
        </div>
        
        <div class="filiere-selection">
            <span class="label">Filière :</span>
            @php $f = strtoupper($student->groupe->filiere ?? $student->filiere_nom ?? ''); @endphp
            <span class="checkbox {{ str_contains($f, 'DATA') || str_contains($f, 'ID') ? 'checked' : '' }}"></span> Ingénierie des Données (ID)
            &nbsp;&nbsp;
            <span class="checkbox {{ str_contains($f, 'INFO') || str_contains($f, 'GI') ? 'checked' : '' }}"></span> Génie Informatique (GI)
            &nbsp;&nbsp;
            <span class="checkbox {{ str_contains($f, 'TDIA') ? 'checked' : '' }}"></span> TDIA
        </div>

        <div class="info-row">
            <span class="label">L'encadrant (e) interne :</span>
            <span class="dots">Pr. {{ $student->projet->encadrant->nom ?? '........................' }} {{ $student->projet->encadrant->prenom ?? '' }}</span>
        </div>

        <div class="info-row">
            <span class="label">Membres du jury :</span>
            <div style="margin-left: 200px; margin-top: -20px;">
                <p>- Pr. {{ ($student->projet->encadrant->nom ?? '') . ' ' . ($student->projet->encadrant->prenom ?? '') }} (Président)</p>
                <p>- Pr. {{ ($student->projet->soutenance->jury1->nom ?? '') . ' ' . ($student->projet->soutenance->jury1->prenom ?? '') }} (Rapporteur)</p>
                <p>- Pr. {{ ($student->projet->soutenance->jury2->nom ?? '') . ' ' . ($student->projet->soutenance->jury2->prenom ?? '') }} (Rapporteur)</p>
            </div>
        </div>
    </div>

    <table class="notation-table">
        <tr>
            <th>Composantes</th>
            <th>Note ( / 20)</th>
        </tr>
        <tr>
            <td>Note du Contenu (C)</td>
            <td>........ / 20</td>
        </tr>
        <tr>
            <td>Note du Mémoire (M)</td>
            <td>........ / 20</td>
        </tr>
        <tr>
            <td>Note de la Soutenance (S)</td>
            <td>........ / 20</td>
        </tr>
    </table>

    <div class="formula-box text-center">
        MOYENNE GÉNÉRALE = (C * 0.5) + (M * 0.2) + (S * 0.3) = ........ / 20
    </div>

    <div class="footer">
        <div class="sig-col">
            <strong>Signature de l'encadrant</strong>
            <div class="sig-space"></div>
        </div>
        <div class="sig-col">
            <strong>Signature Jury 1</strong>
            <div class="sig-space"></div>
        </div>
        <div class="sig-col">
            <strong>Signature Jury 2</strong>
            <div class="sig-space"></div>
        </div>
    </div>

    <div style="clear: both; margin-top: 20px; font-size: 11px; text-align: center; color: #777;">
        Fait à Al Hoceima, le {{ $student->projet->soutenance->creneau->date ?? '___/___/___' }}
    </div>
</body>
</html>
