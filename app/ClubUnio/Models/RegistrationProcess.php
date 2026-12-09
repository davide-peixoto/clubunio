<?php

namespace App\ClubUnio\Models;

class RegistrationProcess extends CatalogModel
{
    protected $table = 'registration_processes';
    protected $hidden = ['license_note_encrypted'];
    protected $casts = ['revision'=>'integer','agreed_entry_on'=>'date','follow_up_on'=>'date',
        'recommended_at'=>'datetime','accepted_at'=>'datetime','license_updated_at'=>'datetime','completed_at'=>'datetime'];

    public function registration() { return $this->belongsTo(Registration::class); }
    public function trials() { return $this->hasMany(RegistrationTrial::class,'process_id'); }
}
