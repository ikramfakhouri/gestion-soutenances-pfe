<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Projet extends Model
{
    use HasFactory;

    protected $fillable = ['titre', 'description', 'encadrant_id', 'groupe_id', 'student_id', 'annee_id'];

    protected static function booted(): void {
        static::addGlobalScope(new \App\Scopes\AnneeScope());
        static::creating(function (Projet $m) {
            if (!$m->annee_id) $m->annee_id = \App\Models\AnneeUniversitaire::active()?->id;
        });
    }

    public function encadrant()
    {
        return $this->belongsTo(Encadrant::class, 'encadrant_id');
    }

    public function groupe()
    {
        return $this->belongsTo(Groupe::class);
    }

    public function etudiant()
    {
        return $this->belongsTo(Etudiant::class, 'student_id');
    }

    public function soutenance()
    {
        return $this->hasOne(Soutenance::class);
    }
}
