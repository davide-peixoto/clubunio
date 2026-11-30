<?php

namespace App\ClubUnio\Models;

class MemberRepresentative extends CatalogModel
{
    protected $casts = ['is_legal' => 'boolean', 'login_enabled' => 'boolean', 'revision' => 'integer',
        'right_view' => 'boolean', 'right_schedule' => 'boolean', 'right_documents' => 'boolean',
        'right_billing' => 'boolean', 'right_update' => 'boolean', 'valid_from' => 'date:Y-m-d',
        'valid_until' => 'date:Y-m-d', 'approved_at' => 'datetime'];

    public function contact() { return $this->belongsTo(CanonicalContact::class, 'contact_id'); }
    public function member() { return $this->belongsTo(Member::class); }
    public function relationType() { return $this->belongsTo(RepresentativeRelationType::class); }
}
