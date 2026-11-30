<?php
namespace App\ClubUnio\Models;

class MobileModuleRelease extends CatalogModel
{
    public $timestamps = false;
    protected $casts = ['roles'=>'array','profile_ids'=>'array','account_ids'=>'array','revision'=>'integer'];
}
