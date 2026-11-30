<?php

namespace App\ClubUnio\Models;

class RepresentativeRelationType extends CatalogModel
{
    protected $casts = ['active' => 'boolean', 'revision' => 'integer'];

    public function getLabelAttribute(): string
    {
        $locale = array_key_exists(app()->getLocale(), config('clubunio-languages.enabled', [])) ? app()->getLocale() : 'de';
        return $this->getAttribute('name_'.$locale) ?: $this->name_de;
    }
}
