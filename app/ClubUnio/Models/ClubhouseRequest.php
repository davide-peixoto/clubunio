<?php

namespace App\ClubUnio\Models;

use App\ClubUnio\Models\Concerns\UsesClubUnioSchema;
use Illuminate\Database\Eloquent\Model;

class ClubhouseRequest extends Model
{
    use UsesClubUnioSchema;

    protected $connection = 'clubunio';

    // All mutations pass through ClubhouseRequestService and its locks/audit.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime',
            'special_opening_requested' => 'boolean', 'special_opening_approved' => 'boolean'];
    }
}
