<?php
namespace App\ClubUnio\Models;

class MobileModuleRelease extends CatalogModel
{
    public $timestamps = false;
    protected $dateFormat = 'Y-m-d H:i:sP';
    protected $casts = ['roles'=>'array','profile_ids'=>'array','account_ids'=>'array','revision'=>'integer',
        'starts_at'=>'immutable_datetime','ends_at'=>'immutable_datetime'];
}
