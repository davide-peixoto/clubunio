<?php

namespace Tests\Feature;

use App\ClubUnio\Services\AzureDocumentReader;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Tests\TestCase;

class AzureDocumentReaderTest extends TestCase
{
    public function test_imported_profile_reads_are_bounded_gets_without_write_permissions(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], 'image bytes')]));
        $stack->push(\GuzzleHttp\Middleware::history($history));
        $reader = new AzureDocumentReader(new Client(['handler' => $stack]));
        $destination = ['enabled' => true, 'account' => 'fixturestore', 'key' => base64_encode('fixture-key'), 'container' => 'svs-prod-private'];
        $this->assertSame('image bytes', $reader->readLegacyAt('upload/anmeldungen/', 'photo.jpeg', $destination));
        $this->assertCount(1, $history);
        $this->assertSame('GET', $history[0]['request']->getMethod());
        parse_str($history[0]['request']->getUri()->getQuery(), $query);
        $this->assertSame('r', $query['sp']);
        foreach ([['clubunio/storage/8e48608d-1b48-4286-a957-3824947be97a/registrations/1/2/', $destination],
            ['upload/anmeldungen/', array_replace($destination, ['container' => 'other-private'])]] as [$folder, $target]) {
            try {
                $reader->readLegacyAt($folder, 'photo.jpeg', $target);
                $this->fail('Non-legacy destination accepted');
            } catch (\RuntimeException $error) {
                $this->assertSame(404, $error->getCode());
            }
        }
        $this->assertCount(1, $history);
    }

    public function test_path_mapping_and_unicode_names(): void
    {
        $reader = new AzureDocumentReader;
        $this->assertSame('clubunio/members/1/2/file.pdf', $reader->blobPath('clubunio/members/1/2/', 'file.pdf'));
        $this->assertSame('member-documents/Prüfung.pdf', $reader->blobPath('var/member-documents/', 'Prüfung.pdf'));
        $this->assertSame('upload/mitglieder/anhaenge/photo.png', $reader->blobPath('upload/mitglieder/anhaenge/', 'photo.png'));
        foreach (['../secret', '..\\secret', 'C:secret', "a\0b", '..', ''] as $invalid) {
            try {
                $reader->blobPath('var/member-documents/', $invalid);
                $this->fail('Unsafe path accepted');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        $reader->blobPath('https://outside.invalid/', 'a.pdf');
    }

    public function test_bounded_read_and_sanitized_errors(): void
    {
        config(['clubunio-integrations.azure.enabled' => true, 'clubunio-integrations.azure.account' => 'fixturestore',
            'clubunio-integrations.azure.key' => base64_encode('fixture-key')]);
        $mock = new MockHandler([new Response(200, [], 'safe bytes'), new Response(404, [], 'private provider details'),
            new Response(200, ['Content-Length' => AzureDocumentReader::MAX_BYTES + 1], 'oversize'),
            new Response(302, ['Location' => 'https://other.invalid'])]);
        $reader = new AzureDocumentReader(new Client(['handler' => HandlerStack::create($mock)]));
        $this->assertSame('safe bytes', $reader->read('var/member-documents/', 'a.pdf'));
        foreach ([404, 503, 503] as $code) {
            try {
                $reader->read('var/member-documents/', 'a.pdf');
                $this->fail('Unsafe response accepted');
            } catch (\RuntimeException $error) {
                $this->assertSame($code, $error->getCode());
                $this->assertSame('Document storage unavailable', $error->getMessage());
                $this->assertNull($error->getPrevious());
            }
        }
    }
}
