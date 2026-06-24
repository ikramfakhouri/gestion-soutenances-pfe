<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Etudiant extends Model
{
    use HasFactory;

    protected $table = 'students'; // On garde la table 'students' pour ne pas recréer les migrations

    protected $fillable = [
        'cne', 'nom', 'prenom', 'email_personnel', 'email_academique', 
        'telephone', 'filiere_nom', 'groupe_id', 'binome_id', 'annee_id'
    ];

    protected static function booted(): void {
        static::addGlobalScope(new \App\Scopes\AnneeScope());
        static::creating(function (Etudiant $m) {
            if (!$m->annee_id) $m->annee_id = \App\Models\AnneeUniversitaire::active()?->id;
        });
    }

    public function groupe()
    {
        return $this->belongsTo(Groupe::class);
    }

    public function binome()
    {
        return $this->belongsTo(Etudiant::class, 'binome_id');
    }

    public function projet()
    {
        return $this->hasOne(Projet::class, 'student_id');
    }
}
