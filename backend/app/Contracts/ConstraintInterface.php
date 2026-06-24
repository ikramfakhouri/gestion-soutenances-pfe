<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface ConstraintInterface
{
    /**
     * Valide une règle métier sur une collection de soutenances.
     * 
     * @param Collection $soutenances
     * @return array Résultat de la validation (status, message, severity, affected_data)
     */
    public function validate(Collection $soutenances): array;
    
    /**
     * Retourne le nom de la règle.
     */
    public function getName(): string;
}
