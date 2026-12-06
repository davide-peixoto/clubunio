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
            'provider' => 'prohibited', 'connection_id' => 'prohibited', 'tenant_id' => 'prohibited']);
        $invoice = app(MobileAccess::class)->invoice($request->attributes->get('mobile.actor'),
            $request->attributes->get('mobile.tenant'), (int) $request->route('invoice'));

        return response()->json(['data' => app(InvoicePaymentService::class)->simulate($invoice)]);
    }
}
