<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnneeUniversitaire extends Model {
    protected $table = 'annees_universitaires';
    protected $fillable = ['libelle', 'is_active', 'start_date', 'duree_minutes', 'nb_jours', 'nb_profs_jury', 'heure_debut_matin', 'heure_fin_matin', 'heure_debut_aprem', 'heure_fin_aprem', 'planning_error', 'pause_minutes', 'tolerance_jury_equity'];
    protected $casts = ['is_active' => 'boolean'];

    public static function active(): ?self {
        return static::where('is_active', true)->first();
    }

    public function etudiants(): HasMany  { return $this->hasMany(Etudiant::class,  'annee_id'); }
    public function encadrants(): HasMany { return $this->hasMany(Encadrant::class, 'annee_id'); }
    public function projets(): HasMany    { return $this->hasMany(Projet::class,    'annee_id'); }
    public function soutenances(): HasMany{ return $this->hasMany(Soutenance::class,'annee_id'); }
}
