<?php

namespace App\Policies;

class StatuslabelPolicy extends SharedListPolicy
{
    protected function columnName()
    {
        return 'statuslabels';
    }
}
