<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Handle query scoping for full company support.
 *
 * @todo    Move this to a more Laravel 5.2 esque way
 *
 * @version v1.0
 */
final class CompanyableScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     *
     * @return void
     */
    public function apply(Builder $builder, Model $model)
    {
        $ids = request()->attributes->get('hamsCompanyIds');
        if (is_array($ids)) {
            if ($model instanceof Company) {
                $builder->whereIn($model->qualifyColumn('id'), $ids)->where('property_active', true);

                return;
            }
            if ($model instanceof User) {
                $builder->whereIn($model->qualifyColumn('id'), function ($query) use ($ids) {
                    $query->select('user_id')->from('company_user')->whereIn('company_id', $ids);
                });

                return;
            }

            $builder->whereIn($model->qualifyColumn('company_id'), $ids);

            return;
        }

        return Company::scopeCompanyables($builder);
    }

    /**
     * @todo IMPLEMENT
     * Remove the scope from the given Eloquent query builder.
     *
     * @return void
     */
    public function remove(Builder $builder) {}
}
