<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Integrations\InvoicePaymentService;
use Illuminate\Http\Request;

final class MobileInvoicePaymentController
{
    public function __invoke(Request $request)
    {
        // Never accept amount, tenant, connection or provider from the mobile payload.
        $request->validate(['amount' => 'prohibited', 'amount_minor' => 'prohibited',
            'provider' => 'prohibited', 'connection_id' => 'prohibited', 'tenant_id' => 'prohibited',
            'purpose' => 'prohibited', 'capability' => 'prohibited', 'policy_id' => 'prohibited',
            'policy_revision' => 'prohibited', 'source_type' => 'prohibited', 'source_id' => 'prohibited',
            'request_id' => 'sometimes|uuid']);
        $invoice = app(MobileAccess::class)->invoice($request->attributes->get('mobile.actor'),
            $request->attributes->get('mobile.tenant'), (int) $request->route('invoice'));

        return response()->json(['data' => app(InvoicePaymentService::class)->checkout($invoice, $request->input('request_id'))]);
    }

    public function status(Request $request)
    {
        $invoice = app(MobileAccess::class)->invoice($request->attributes->get('mobile.actor'),
            $request->attributes->get('mobile.tenant'), (int) $request->route('invoice'));
        return response()->json(['data' => app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxCheckoutService::class)
            ->status($invoice, (int) $request->route('attempt'))])->header('Cache-Control', 'no-store');
    }
}
