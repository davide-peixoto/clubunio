<?php

namespace App\ClubUnio\Models;

class TeamMaterialEvent extends CatalogModel
{
    public $timestamps = false;

    protected $casts = ['data' => 'array', 'quantity' => 'integer'];
}
