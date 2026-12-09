<?php

namespace Tests\Feature;

use App\ClubUnio\Services\BexioSandboxClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BexioTransferTransportTest extends TestCase
{
    public function test_wrong_company_never_reaches_invoice_post(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*/2.0/company_profile' => Http::response([['id' => 1, 'name' => 'Real club accounting']], 200)]);
        try {
            app(BexioSandboxClient::class)->send('synthetic-token', 'invoice', ['contact_id' => 40]);
            self::fail('Wrong company must be blocked');
        } catch (\RuntimeException $error) {
            self::assertSame(409, $error->getCode());
        }
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    public function test_timeout_sends_at_most_one_post_after_company_verification(): void
    {
        Http::preventStrayRequests();
        $posts = 0;
        Http::fake(function ($request) use (&$posts) {
            if (str_ends_with($request->url(), '/company_profile')) return Http::response([['id' => 1, 'name' => 'SVS Api Test']], 200);
            self::assertSame('https://api.bexio.com/2.0/kb_invoice', $request->url());
            self::assertSame('POST', $request->method());
            $posts++;
            throw new \Illuminate\Http\Client\ConnectionException('Synthetic timeout');
        });
        $result = app(BexioSandboxClient::class)->send('synthetic-token', 'invoice', ['contact_id' => 40, 'api_reference' => 'synthetic']);
        self::assertSame('uncertain', $result['state']);
        self::assertSame(1, $posts);
    }
}
