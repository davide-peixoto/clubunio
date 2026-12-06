<?php
namespace App\ClubUnio\Integrations;

use App\ClubUnio\Models\Concerns\UsesClubUnioSchema;
use Illuminate\Database\Eloquent\Model;

final class IntegrationConnection extends Model
{
    use UsesClubUnioSchema;
    protected $connection = 'clubunio';
    protected $table = 'integration_connections';
    protected $guarded = ['*'];
    protected $hidden = ['credentials'];
    protected $casts = ['settings' => 'array', 'credentials' => 'encrypted:array', 'revision' => 'integer'];
}
