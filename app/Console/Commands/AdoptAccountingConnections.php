<?php

namespace App\Console\Commands;

use App\ClubUnio\Integrations\Accounting\AccountingConnections;
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class AdoptAccountingConnections extends Command
{
    protected $signature = 'clubunio:accounting-integrations:adopt {--actor=} {--tenant=} {--all} {--reason=}';

    public function getDescription(): string
    {
        return trans('accounting_integrations.command_description');
    }

    public function handle(AccountingConnections $connections): int
    {
        $actorId = $this->option('actor');
        $tenantId = $this->option('tenant');
        $all = (bool) $this->option('all');
        $reason = $this->option('reason');
        if (!ctype_digit((string) $actorId) || (int) $actorId < 1
            || ($all === ($tenantId !== null)) || (!$all && (!ctype_digit((string) $tenantId) || (int) $tenantId < 1))
            || !is_string($reason) || mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            $this->line(json_encode(['ok' => false, 'error' => 'invalid_accounting_adoption_options'], JSON_THROW_ON_ERROR));
            return self::INVALID;
        }
        try {
            abort_unless($connections->available() && $connections->installed(), 409);
            $actor = Account::findOrFail((int) $actorId);
            app(PlatformAdministrationService::class)->authorize($actor);
            $results = DB::connection('clubunio')->transaction(function () use ($connections, $actor, $tenantId, $all, $reason) {
                $ids = $all ? Tenant::whereIn('accounting_provider', AccountingConnections::PROVIDERS)->orderBy('id')->pluck('id')->all()
                    : [(int) $tenantId];
                $result = [];
                foreach ($ids as $id) {
                    $adoption = $connections->adopt($actor, (int) $id, $reason);
                    if ($all) abort_unless($adoption['adopted'], 409);
                    $result[] = ['tenant_id' => (int) $id, 'provider' => $adoption['provider'],
                        'adopted' => $adoption['adopted'], 'changed' => $adoption['changed']];
                }
                return $result;
            });
            $this->line(json_encode(['ok' => true, 'mode' => AccountingConnections::MODE, 'tenants' => $results,
                'changed' => count(array_filter($results, fn ($row) => $row['changed']))], JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            // Deliberately omit canonical exceptions, tokens, ciphertext and configuration.
            $this->line(json_encode(['ok' => false, 'error' => 'accounting_adoption_failed'], JSON_THROW_ON_ERROR));
            return self::FAILURE;
        }
    }
}
