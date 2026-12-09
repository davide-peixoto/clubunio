<?php

namespace App\ClubUnio\Integrations\Payments\Sandbox;

use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

final class SandboxPublicController
{
    public static function routes(): void
    {
        Route::post('/payments/sandbox/stripe/{connection}', [self::class, 'stripe'])
            ->whereNumber('connection')->middleware('throttle:120,1');
        Route::match(['GET', 'POST'], '/payments/sandbox/attempts/{attempt}/{token}/notify', [self::class, 'notify'])
            ->whereNumber('attempt')->where('token', '[a-f0-9]{64}')->middleware('throttle:60,1');
        Route::get('/payments/sandbox/attempts/{attempt}/{token}/return', [self::class, 'returned'])
            ->whereNumber('attempt')->where('token', '[a-f0-9]{64}')->middleware('throttle:30,1');
    }

    public function stripe(Request $request)
    {
        abort_unless(app(SandboxGate::class)->enabled(), 404);
        if (strlen($request->getContent()) > 65536) return response()->json(['error' => 'invalid_callback'], 400);
        try {
            $c = \App\ClubUnio\Integrations\IntegrationConnection::whereKey((int) $request->route('connection'))
                ->where('mode', 'sandbox')->where('provider', 'stripe')->where('status', 'ready')->firstOrFail();
            $scope = ['tenant_id' => (int) $c->tenant_id, 'connection_id' => (int) $c->id, 'mode' => 'sandbox'];
            $account = app(PaymentIdentityStore::class)->activeAccount($scope);
            if (!$account) return response()->json(['error' => 'invalid_callback'], 400);
            app(SandboxPaymentEventIngress::class)->stripe($scope, $account['id'], $request->getContent(),
                (string) $request->header('Stripe-Signature'), time());
            return response()->json(['accepted' => true], 202)->header('Cache-Control', 'no-store');
        } catch (\Throwable) {
            return response()->json(['error' => 'invalid_callback'], 400)->header('Cache-Control', 'no-store');
        }
    }

    public function notify(Request $request)
    {
        $row = $this->row($request);
        try {
            $this->signal($row, $request, 'notification');
            return response()->json(['accepted' => true], 202)->header('Cache-Control', 'no-store');
        } catch (\Throwable) {
            return response()->json(['error' => 'invalid_callback'], 400)->header('Cache-Control', 'no-store');
        }
    }

    public function returned(Request $request)
    {
        $row = $this->row($request);
        try { $this->signal($row, $request, 'browser_return'); }
        catch (\Throwable) { return response()->json(['error' => 'invalid_callback'], 400)->header('Cache-Control', 'no-store'); }
        $locale = in_array($request->query('lang'), ['de', 'en'], true) ? $request->query('lang') : 'de';
        $appLink = $row->invoice_id ? 'clubunio-payments://return?'.http_build_query([
            'tenant' => (int) $row->tenant_id, 'invoice' => (int) $row->invoice_id, 'attempt' => (int) $row->id]) : null;
        return response()->view('clubunio.payments.sandbox-return', ['locale' => $locale, 'appLink' => $appLink])
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Content-Type-Options', 'nosniff')->header('X-Frame-Options', 'DENY')
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
    }

    private function row(Request $request): object
    {
        abort_unless(app(SandboxGate::class)->enabled(), 404);
        $row = DB::connection('clubunio')->table(SandboxCheckoutService::TABLE)->where('id', (int) $request->route('attempt'))->first();
        abort_unless($row && hash_equals($row->callback_token_hash, hash('sha256', (string) $request->route('token')))
            && \Carbon\CarbonImmutable::parse($row->callback_expires_at)->isFuture(), 404);
        return $row;
    }

    private function signal(object $row, Request $request, string $source): void
    {
        $scope = ['tenant_id' => (int) $row->tenant_id, 'connection_id' => (int) $row->connection_id, 'mode' => 'sandbox'];
        app(SandboxPaymentEventIngress::class)->callback($scope, (int) $row->account_id, (int) $row->payment_transaction_id,
            (string) $request->route('token'), Crypt::decryptString($row->callback_token_encrypted), $request->getContent(), $source);
    }
}
