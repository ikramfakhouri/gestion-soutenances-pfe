<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Encadrant extends Model
{
    use HasFactory;

    protected $fillable = ['nom', 'prenom', 'email', 'telephone', 'discipline', 'binome_id', 'type_projet', 'annee_id'];

    protected static function booted(): void {
        static::addGlobalScope(new \App\Scopes\AnneeScope());
        static::creating(function (Encadrant $m) {
            if (!$m->annee_id) $m->annee_id = \App\Models\AnneeUniversitaire::active()?->id;
        });
    }

    public function encadrements(): HasMany
    {
        return $this->hasMany(Projet::class, 'encadrant_id');
    }

    public function soutenancesAsJury1(): HasMany
    {
        return $this->hasMany(Soutenance::class, 'jury1_id');
    }

    public function soutenancesAsJury2(): HasMany
    {
        return $this->hasMany(Soutenance::class, 'jury2_id');
    }
}
