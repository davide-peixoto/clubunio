<?php

namespace App\Console\Commands;

use App\ClubUnio\Services\PlatformOpenAiCosts;
use Illuminate\Console\Command;

final class SyncOpenAiCosts extends Command
{
    protected $signature='clubunio:openai-costs-sync';
    public function getDescription(): string { return trans('ai_platform.costs_command_description'); }
    public function handle(PlatformOpenAiCosts $costs): int
    {
        $result=$costs->sync();
        // Machine-readable, redacted job outcome: never provider bodies, identifiers or keys.
        $this->line(json_encode($result,JSON_THROW_ON_ERROR));
        return $result['failed']>0?self::FAILURE:self::SUCCESS;
    }
}
