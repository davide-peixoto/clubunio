<?php

namespace App\Console\Commands;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AutomaticTeamPlanningService;
use Illuminate\Console\Command;

final class AutomaticTeamPlanningCommand extends Command
{
    protected $signature = 'clubunio:automatic-team-planning {tenant?} {teamSeason?} {--all} {--limit=100} {--without-notifications}';

    public function getDescription(): string { return trans('automatic_planning.command_description'); }

    public function handle(AutomaticTeamPlanningService $service): int
    {
        if (! $this->option('without-notifications')) return $this->runPlanning($service);
        $type = \App\ClubUnio\Services\TeamPlanningService::class;
        $wasBound = app()->bound($type);
        $previous = app($type);
        app()->instance($type, new \App\ClubUnio\Services\SilentTeamPlanningService);
        try {
            return $this->runPlanning($service);
        } finally {
            if ($wasBound) app()->instance($type, $previous);
            else app()->forgetInstance($type);
        }
    }

    private function runPlanning(AutomaticTeamPlanningService $service): int
    {
        if ($this->option('all')) {
            if ($this->argument('tenant') !== null || $this->argument('teamSeason') !== null) {
                $this->error(trans('automatic_planning.command_target')); return self::INVALID;
            }
            $data = validator(['limit' => $this->option('limit')], ['limit' => 'required|integer|min:1|max:100'])->validate();
            $result = $service->runEnabled((int) $data['limit']);
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));
            return $result['failed'] ? self::FAILURE : self::SUCCESS;
        }
        if ($this->argument('tenant') === null || $this->argument('teamSeason') === null) {
            $this->error(trans('automatic_planning.command_target')); return self::INVALID;
        }
        $data = validator(['tenant' => $this->argument('tenant'), 'team' => $this->argument('teamSeason')],
            ['tenant' => 'required|integer|min:1', 'team' => 'required|integer|min:1'])->validate();
        $this->line(json_encode($service->run(Tenant::findOrFail($data['tenant']), (int) $data['team']), JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
