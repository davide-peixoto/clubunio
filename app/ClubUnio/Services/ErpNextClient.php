<?php

namespace App\ClubUnio\Services;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ErpNextClient
{
    public static function moneyCents(mixed $amount): int
    {
        abort_unless(is_int($amount) || is_float($amount) || is_string($amount), 409, trans('erpnext.errors.amount'));
        try {
            return BigDecimal::of((string) $amount)->multipliedBy(100)->toScale(0, RoundingMode::HALF_UP)->toInt();
        } catch (MathException) {
            abort(409, trans('erpnext.errors.amount'));
        }
    }

    public static function documentState(array $remote, int $total): string
    {
        return match ((string) ($remote['docstatus'] ?? '')) {
            '0' => 'draft',
            '1' => match (true) {
                ($outstanding = self::moneyCents($remote['outstanding_amount'] ?? null)) <= 0 => 'paid',
                $outstanding < $total => 'part_paid',
                default => 'open',
            },
            '2' => 'cancelled',
            default => abort(409, trans('erpnext.errors.identity')),
        };
    }

    public function find(array $config, string $type, string $reference): ?array
    {
        $list = $this->request($config, 'GET', $type, [
            'fields' => '["name"]',
            'filters' => json_encode([['custom_clubunio_reference', '=', $reference]], JSON_THROW_ON_ERROR),
            'limit_page_length' => 2,
        ]);
        abort_unless(array_is_list($list) && count($list) <= 1, 409, trans('erpnext.errors.identity'));

        return isset($list[0]) ? $this->get($config, $type, (string) ($list[0]['name'] ?? '')) : null;
    }

    public function get(array $config, string $type, string $id): array
    {
        abort_unless($id !== '' && strlen($id) <= 140, 409, trans('erpnext.errors.identity'));

        return $this->request($config, 'GET', $type, id: $id);
    }

    public function create(array $config, string $type, array $data): array
    {
        return $this->request($config, 'POST', $type, $data);
    }

    public function update(array $config, string $type, string $id, array $data): array
    {
        abort_unless($id !== '' && strlen($id) <= 140, 409, trans('erpnext.errors.identity'));

        return $this->request($config, 'PUT', $type, $data, $id);
    }

    private function request(array $config, string $method, string $type, array $data = [], ?string $id = null): array
    {
        $path = '/api/resource/'.rawurlencode($type).($id === null ? '' : '/'.rawurlencode($id));

        return $this->send($config, $method, $path, $data, 'data');
    }

    public function invoiceAction(array $config, array $data): array
    {
        abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));

        return $this->send($config, 'POST', '/api/method/clubunio_accounting.finance.invoice_action', $data, 'message');
    }

    public function financeDashboard(array $config): array
    {
        abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));

        return $this->send($config, 'GET', '/api/method/clubunio_accounting.dashboard.summary',
            ['company' => $config['company']], 'message');
    }

    public function expenseAction(array $config, array $data): array
    {
        abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));

        return $this->send($config, 'POST', '/api/method/clubunio_accounting.finance.expense_action', $data, 'message');
    }

    public function expenseCredit(array $config, array $data): array
    {
        abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));

        return $this->send($config, 'POST', '/api/method/clubunio_accounting.expense_credit.credit_expense', $data, 'message',
            timeout: 25, validationError: 'erpnext.errors.expense_credit_state');
    }

    public function invoiceCredit(array $config, array $data): array
    {
        abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));

        return $this->send($config, 'POST', '/api/method/clubunio_accounting.finance.credit_note', $data, 'message',
            timeout: 25, validationError: 'erpnext.errors.credit_state');
    }

    public function invoiceCreditQuote(array $config, array $data): array
    {
        abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));

        return $this->send($config, 'POST', '/api/method/clubunio_accounting.finance.credit_quote', $data, 'message',
            validationError: 'erpnext.errors.credit_state');
    }

    public function invoicePdf(array $config, array $data): array
    {
        abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));

        return $this->send($config, 'POST', '/api/method/clubunio_accounting.invoice_print.invoice_pdf', $data, 'message',
            timeout: 25, validationError: 'erpnext.errors.pdf_unavailable');
    }

    public function sponsorInvoiceAction(array $config, array $data): array
    {
        abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));

        return $this->send($config, 'POST', '/api/method/clubunio_accounting.sponsor.invoice_action', $data, 'message');
    }

    public function sponsorMapping(array $config, array $data): array
    {
        abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));

        return $this->send($config, 'GET', '/api/method/clubunio_accounting.sponsor.mapping', $data, 'message');
    }

    public function expenseAttachment(array $config, array $data, array $file): array
    {
        abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));

        return $this->send($config, 'POST', '/api/method/clubunio_accounting.expense_attachments.attach', $data, 'message',
            timeout: 20, validationError: 'erpnext.errors.expense_attachments', attachment: $file);
    }

    private function send(array $config, string $method, string $path, array $data, string $responseKey, int $timeout = 10,
        string $validationError = 'erpnext.errors.action_state', ?array $attachment = null): array
    {
        $tenant = isset($config['tenant_id']) ? Tenant::findOrFail($config['tenant_id']) : null;
        $origin = app(ErpNextConfiguration::class)->origin($tenant);
        abort_unless(($config['origin'] ?? null) === $origin, 409, trans('erpnext.errors.destination'));
        $site = $tenant ? app(ErpNextSites::class)->activeSite((int) $tenant->id) : null;
        abort_unless(($config['site_id'] ?? null) === $site?->id, 409, trans('erpnext.errors.destination'));
        try {
            $request = Http::baseUrl($origin)
                ->acceptJson()
                ->withHeaders(['Authorization' => 'token '.$config['api_key'].':'.$config['api_secret']])
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout($timeout);
            if ($attachment !== null) {
                $request->attach('receipt', $attachment['bytes'], $attachment['filename'], ['Content-Type' => $attachment['mime']]);
            }
            $format = $attachment !== null ? 'multipart' : ($method === 'GET' ? 'query' : 'json');
            $response = $request->send($method, $path, [$format => $data]);
        } catch (ConnectionException) {
            abort(503, trans('erpnext.errors.unavailable'));
        }

        if ($responseKey === 'message' && $response->status() === 417) {
            abort(409, trans($validationError));
        }
        $result = $response->json($responseKey);
        abort_unless($response->successful() && is_array($result), 503, trans('erpnext.errors.unavailable'));

        return $result;
    }
}
