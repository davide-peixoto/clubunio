<?php

namespace App\ClubUnio\Models;

class RegistrationTrial extends CatalogModel
{
    protected $table = 'registration_trials';
    protected $hidden = ['notes_encrypted'];
    protected $casts = ['revision'=>'integer','starts_at'=>'datetime','ends_at'=>'datetime'];

    public function feedback() { return $this->hasMany(RegistrationTrialFeedback::class,'trial_id'); }
}
