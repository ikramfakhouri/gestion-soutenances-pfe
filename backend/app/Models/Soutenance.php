<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Soutenance extends Model
{
    use HasFactory;

    protected $fillable = ['projet_id', 'salle_id', 'creneau_id', 'jury1_id', 'jury2_id', 'duree_minutes', 'annee_id'];

    protected static function booted(): void {
        static::addGlobalScope(new \App\Scopes\AnneeScope());
        static::creating(function (Soutenance $m) {
            if (!$m->annee_id) $m->annee_id = \App\Models\AnneeUniversitaire::active()?->id;
        });
    }

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function salle()
    {
        return $this->belongsTo(Salle::class);
    }

    public function creneau()
    {
        return $this->belongsTo(Creneau::class);
    }

    public function jury1()
    {
        return $this->belongsTo(Encadrant::class, 'jury1_id');
    }

    public function jury2()
    {
        return $this->belongsTo(Encadrant::class, 'jury2_id');
    }
}
