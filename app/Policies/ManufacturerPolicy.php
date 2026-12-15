<?php

namespace App\Policies;

class ManufacturerPolicy extends SharedListPolicy
{
    protected function columnName()
    {
        return 'manufacturers';
    }
}
