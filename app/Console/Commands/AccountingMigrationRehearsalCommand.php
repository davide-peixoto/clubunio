<?php

namespace App\Console\Commands;

use App\ClubUnio\Services\AccountingMigrationRehearsal;
use Illuminate\Console\Command;
use InvalidArgumentException;
use JsonException;

final class AccountingMigrationRehearsalCommand extends Command
{
    protected $signature = 'clubunio:accounting-migrate:rehearsal
        {source}
        {mapping}
        {target}
        {--tenant=}
        {--company=}
        {--site=}
        {--plan : Show a proposed opening journal and open-item entries for an unused target}
        {--clearing-account= : Unmapped ERPNext account reserved for migration clearing}';

    protected $description = 'Prepare or reconcile a Bexio-to-ERPNext opening balance rehearsal offline';

    private const MAX_BYTES = 16 * 1024 * 1024;

    public function handle(AccountingMigrationRehearsal $rehearsal): int
    {
        try {
            $hashes = [];
            $data = [];
            foreach (['source', 'mapping', 'target'] as $type) {
                [$data[$type], $hashes[$type]] = $this->readManifest($type);
            }
            $tenant = filter_var($this->option('tenant'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($tenant === false) {
                throw new InvalidArgumentException('tenant_required');
            }
            $arguments = [$data['source'], $data['mapping'], $data['target'], $tenant, (string) $this->option('company'), (string) $this->option('site')];
            $report = $this->option('plan')
                ? $rehearsal->plan(...[...$arguments, (string) $this->option('clearing-account')])
                : $rehearsal->reconcile(...$arguments);
        } catch (InvalidArgumentException $e) {
            $this->line(json_encode(['matched' => false, 'invalid_input' => $e->getMessage()], JSON_THROW_ON_ERROR));
            return self::INVALID;
        }

        $this->line(json_encode($report + ['file_sha256' => $hashes], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        return $report['matched'] ? self::SUCCESS : self::FAILURE;
    }

    private function readManifest(string $type): array
    {
        $path = (string) $this->argument($type);
        if (! is_file($path)) {
            throw new InvalidArgumentException($type.'_manifest_unreadable');
        }
        $content = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if ($content === false || strlen($content) > self::MAX_BYTES) {
            throw new InvalidArgumentException($type.'_manifest_size_invalid');
        }
        try {
            $manifest = json_decode($content, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException($type.'_manifest_json_invalid');
        }
        if (! is_array($manifest) || array_is_list($manifest)) {
            throw new InvalidArgumentException($type.'_manifest_shape_invalid');
        }
        return [$manifest, hash('sha256', $content)];
    }
}
