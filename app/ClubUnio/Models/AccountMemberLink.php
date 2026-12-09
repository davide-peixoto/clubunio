<?php

namespace App\ClubUnio\Models;

class AccountMemberLink extends CatalogModel
{
    public function representative()
    {
        return $this->belongsTo(MemberRepresentative::class);
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function member()
    {
        return $this->belongsTo(Member::class);
    }
}
