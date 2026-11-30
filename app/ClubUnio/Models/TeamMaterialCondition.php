<?php

namespace App\ClubUnio\Models;

class TeamMaterialCondition extends CatalogModel
{
    protected $casts = ['active' => 'boolean', 'revision' => 'integer'];
}
