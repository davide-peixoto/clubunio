<?php
namespace App\ClubUnio\Integrations;

final class IntegrationCatalog
{
    public const PAYMENTS = ['raisenow', 'stripe', 'payrexx', 'sumup', 'saferpay'];
    public const ACCOUNTING = ['bexio', 'erpnext'];

    public function all(): array
    {
        return [
            'raisenow' => ['name' => 'RaiseNow', 'category' => 'payments', 'capabilities' => ['payment.incoming.read']],
            'stripe' => ['name' => 'Stripe', 'category' => 'payments', 'capabilities' => ['payment.checkout.create', 'payment.read']],
            'payrexx' => ['name' => 'Payrexx', 'category' => 'payments', 'capabilities' => ['payment.checkout.create', 'payment.read']],
            'sumup' => ['name' => 'SumUp', 'category' => 'payments', 'capabilities' => ['payment.checkout.create', 'payment.read']],
            'saferpay' => ['name' => 'Worldline Saferpay', 'category' => 'payments', 'capabilities' => ['payment.checkout.create', 'payment.read']],
            'bexio' => ['name' => 'Bexio', 'category' => 'accounting', 'capabilities' => ['accounting.invoice.create_draft', 'accounting.invoice.read']],
            'erpnext' => ['name' => 'ERPNext', 'category' => 'accounting', 'capabilities' => ['accounting.invoice.create_draft', 'accounting.invoice.read']],
        ];
    }

    public function get(string $provider): array
    {
        abort_unless(isset($this->all()[$provider]), 422);
        return $this->all()[$provider];
    }
}
