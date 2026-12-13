<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ErpNextSiteController
{
    public function open(Request $request, string $tenant, ErpNextSites $sites): RedirectResponse
    {
        abort_unless(ErpNextSites::enabled(), 404);
        $club = Tenant::where('slug', $tenant)->where('active', true)->firstOrFail();
        abort_unless($sites->role($request->user('clubunio'), $club) !== null, 403);
        AccountingProvider::require($club, AccountingProvider::ERPNEXT);
        $site = $sites->activeSite((int) $club->id);
        abort_unless($site && $site->origin === ErpNextSites::origin($site->id), 404);

        $path = '/api/method/clubunio_accounting.sso.start';
        $destination = $this->documentDestination($request, $club, $site);
        if ($destination !== null) {
            $path .= '?'.http_build_query(['destination' => $destination], '', '&', PHP_QUERY_RFC3986);
        }

        return redirect()->away($site->origin.$path)
            ->header('Cache-Control', 'no-store');
    }

    private function documentDestination(Request $request, Tenant $tenant, object $site): ?string
    {
        if (!$request->query->has('kind') && !$request->query->has('document')) {
            return null;
        }
        $kind = $request->query('kind');
        $document = $request->query('document');
        abort_unless(in_array($kind, ['invoice', 'expense'], true)
            && is_string($document) && preg_match('/\A[1-9][0-9]{0,17}\z/D', $document), 404);
        $actor = $request->user('clubunio');
        app(\App\ClubUnio\Services\ModulePermissionService::class)->authorize($actor, $tenant, $kind.'s', 'view');
        if ($kind === 'expense') {
            app(\App\ClubUnio\Services\ExpenseService::class)->visible($actor, $tenant)->findOrFail((int) $document);
        }
        $query = $kind === 'invoice' ? \App\ClubUnio\Services\ErpNextInvoiceTransferService::query($tenant)
            : \App\ClubUnio\Services\ErpNextExpenseTransferService::query($tenant);
        $remote = $query->where($kind.'_id', (int) $document)->where('origin', $site->origin)->value('remote_id');
        abort_unless(is_string($remote) && preg_match('/\A[a-zA-Z0-9_.-]{1,140}\z/D', $remote)
            && !in_array($remote, ['.', '..'], true), 404);

        return ($kind === 'invoice' ? '/desk/sales-invoice/' : '/desk/purchase-invoice/').$remote;
    }

    public function authorizeIdentity(Request $request, string $site, ErpNextSites $sites): JsonResponse
    {
        abort_unless(ErpNextSites::enabled(), 404);
        $identity = $request->validate([
            'issuer' => ['required', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
        ]);

        return response()->json($sites->authorizeIdentity(
            $site, $request->bearerToken(), $identity['issuer'], $identity['subject'],
        ))->header('Cache-Control', 'no-store');
    }
}
