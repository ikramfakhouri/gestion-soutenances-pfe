<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Groupe extends Model
{
    use HasFactory;

    // Ajout de 'filiere' dans fillable
    // pour que firstOrCreate() puisse l'enregistrer
    protected $fillable = ['nom', 'filiere'];

    public function etudiants(): HasMany
    {
        return $this->hasMany(Etudiant::class);
    }
}
