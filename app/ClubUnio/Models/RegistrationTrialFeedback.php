<?php

namespace App\ClubUnio\Models;

class RegistrationTrialFeedback extends CatalogModel
{
    protected $table = 'registration_trial_feedback';
    protected $hidden = ['note_encrypted'];
    protected $casts = ['revision'=>'integer'];
}
