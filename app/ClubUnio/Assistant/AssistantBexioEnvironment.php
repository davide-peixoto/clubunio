<?php

namespace App\ClubUnio\Assistant;

use Illuminate\Support\Facades\DB;

class AssistantBexioEnvironment
{
    public function enabled(): bool
    {
        $database = match (rtrim((string) config('app.url'), '/')) {
            'https://dev.clubunio.ch' => 'clubunio_dev',
            'https://stage.clubunio.com' => 'clubunio_stage',
            default => null,
        };

        return $database !== null && DB::connection('clubunio')->getDriverName() === 'pgsql'
            && DB::connection('clubunio')->getDatabaseName() === $database;
    }

    public function authorize(): void
    {
        abort_unless($this->enabled(), 403, trans('assistant_bexio.environment'));
    }
}
