<?php

namespace App\ClubUnio\Models;

class CanonicalContact extends CatalogModel
{
    protected $casts = ['revision' => 'integer'];

    public function representatives() { return $this->hasMany(MemberRepresentative::class, 'contact_id'); }
}
