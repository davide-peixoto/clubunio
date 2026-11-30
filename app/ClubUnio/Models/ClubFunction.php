<?php

namespace App\ClubUnio\Models;

class ClubFunction extends CatalogModel
{
    protected $casts = ['active' => 'boolean', 'is_board' => 'boolean'];
}
