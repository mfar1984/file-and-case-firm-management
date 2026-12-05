<?php

namespace App\Scopes;

use App\Support\ClientPortal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limits case data to the portal client's own cases (see ClientPortal).
 * $column is the model's link to a case: 'id', 'case_id' or 'case_ref'.
 */
class ClientPortalScope implements Scope
{
    public function __construct(private string $column = 'case_id')
    {
    }

    public function apply(Builder $builder, Model $model): void
    {
        if ($this->column === 'case_ref') {
            $numbers = ClientPortal::restrictedCaseNumbers();
            if ($numbers !== null) {
                $builder->whereIn($model->qualifyColumn('case_ref'), $numbers);
            }

            return;
        }

        $ids = ClientPortal::restrictedCaseIds();
        if ($ids !== null) {
            $builder->whereIn($model->qualifyColumn($this->column), $ids);
        }
    }
}
