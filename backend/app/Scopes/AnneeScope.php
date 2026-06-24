<?php
namespace App\Scopes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use App\Models\AnneeUniversitaire;

class AnneeScope implements Scope {
    public function apply(Builder $builder, Model $model): void {
        $annee = AnneeUniversitaire::active();
        if ($annee) {
            $builder->where($model->getTable() . '.annee_id', $annee->id);
        }
    }
}
