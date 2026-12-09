<?php

namespace App\Console\Commands;

use App\ClubUnio\Services\RegistrationApplicantService;
use Illuminate\Console\Command;

final class DispatchRegistrationApplicantInvitations extends Command
{
    protected $signature = 'clubunio:registration-invitations {--limit=20}';
    protected $description = 'Dispatch isolated, approved applicant setup invitations';

    public function handle(RegistrationApplicantService $service): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);
        if (!$limit) return self::INVALID;
        $this->line(json_encode($service->dispatch($limit), JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
