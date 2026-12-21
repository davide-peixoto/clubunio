<?php

namespace App\ClubUnio\Assistant;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioSandboxClient;
use App\ClubUnio\Services\BexioSandboxFixtureService;

/** Invoice-draft transport for one explicitly pinned PROD connection and company. */
class AssistantBexioCompanyClient extends BexioSandboxClient
{
    public function __construct(private Tenant $tenant, private array $pin) {}

    public static function profileHash(array $profile): string
    {
        $sort = function (array $value) use (&$sort): array {
            if (! array_is_list($value)) ksort($value);
            foreach ($value as &$item) if (is_array($item)) $item = $sort($item);

            return $value;
        };

        return hash('sha256', json_encode($sort($profile), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public function verify(string $token): void
    {
        abort_unless(hash_equals($this->pin['connection_hash'],
            app(BexioSandboxFixtureService::class)->connectionHash($this->tenant)), 409);
        $profiles = $this->get($token, '/2.0/company_profile');
        abort_unless(array_is_list($profiles) && count($profiles) === 1 && is_array($profiles[0])
            && trim((string) ($profiles[0]['name'] ?? '')) !== ''
            && hash_equals($this->pin['profile_sha256'], self::profileHash($profiles[0])), 409);
    }

    public function send(string $token, string $kind, array $payload = [], ?string $pdf = null,
        string $filename = 'clubora-sandbox-receipt.pdf', string $mime = 'application/pdf'): array
    {
        abort_unless($kind === 'invoice' && $pdf === null, 403);

        return parent::send($token, $kind, $payload, $pdf, $filename, $mime);
    }

    public function createTestRecipient(string $token, int $registryId, string $marker): array
    {
        abort(403);
    }

    public function sendExpenseDocument(string $token, array $bill): array
    {
        return parent::send($token, 'expense', $bill);
    }

    public function uploadExpenseReceipt(string $token, string $bytes, string $filename, string $mime): array
    {
        return parent::send($token, 'upload', [], $bytes, $filename, $mime);
    }

    public function createTestArticle(string $token, array $configuration): array
    {
        abort(403);
    }

    public function invoiceAction(string $token, string $id, string $action): array
    {
        abort(403);
    }

    public function financialAction(string $token, string $kind, string $id, string $operation,
        int $cents, int $bankId, string $date, string $reference): array
    {
        abort(403);
    }
}
