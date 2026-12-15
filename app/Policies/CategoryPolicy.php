<?php

namespace App\Policies;

class CategoryPolicy extends SharedListPolicy
{
    protected function columnName()
    {
        return 'categories';
    }
}
