<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Salle extends Model
{
    protected $fillable = ['nom', 'bloc', 'capacite'];

    public function soutenances(): HasMany
    {
        return $this->hasMany(Soutenance::class);
    }
}
