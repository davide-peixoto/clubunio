<?php

namespace App\ClubUnio\Models;

class TeamMaterialHandover extends CatalogModel
{
    protected $casts = ['quantity' => 'integer'];

    public function receipt()
    {
        return $this->belongsTo(MaterialReceipt::class);
    }
}
