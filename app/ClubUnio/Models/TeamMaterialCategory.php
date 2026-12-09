<?php

namespace App\ClubUnio\Models;

class TeamMaterialCategory extends CatalogModel
{
    protected $casts = ['active' => 'boolean', 'revision' => 'integer'];
}
